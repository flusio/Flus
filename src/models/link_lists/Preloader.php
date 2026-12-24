<?php

namespace App\models\link_lists;

use App\auth;
use App\models\Collection;
use App\models\CollectionShare;
use App\models\Feed;
use App\models\Link;
use App\models\Organisation;
use App\models\Owner;
use App\models\Source;
use App\models\StreamToFollow;
use App\models\Team;
use App\models\TeamOwner;
use App\models\User;
use App\models\UserOwner;
use App\utils\Sorter;

/**
 * Load in batch the data that a list of collections would otherwise load one
 * by one.
 *
 * The loaded values are pushed in the memoizer cache of the collections, so
 * that the corresponding methods return them without querying the database
 * again. A list of collections can then be rendered with a constant number of
 * queries.
 *
 *     Preloader::for($sources)
 *         ->publishers()
 *         ->countLinksFor($user)
 *         ->countStreamsFor($user);
 *
 * The methods taking a user accept a null one, so that they can be chained
 * without condition when the current user is optional.
 *
 * @author  Marien Fressinaud <dev@marienfressinaud.fr>
 * @license http://www.gnu.org/licenses/agpl-3.0.en.html AGPL
 */
class Preloader
{
    /**
     * @param Source[] $sources
     */
    private function __construct(
        private array $sources,
    ) {
    }

    /**
     * @param Source[] $sources
     */
    public static function for(array $sources): self
    {
        return new self($sources);
    }

    /**
     * Preload the owners and the publishers of the collections, that is their
     * owner followed by the personal owners of the users having a write
     * access to them.
     *
     * The users of the personal owners are preloaded, as well as the teams
     * and the organisations of the team owners.
     */
    public function publishers(): self
    {
        $collections = [];

        foreach ($this->sources as $source) {
            if ($source instanceof Collection) {
                $collections[] = $source;
            }
        }

        if (!$collections) {
            return $this;
        }

        // Load all the Owners of the collections from the database.
        $owner_ids = array_column($collections, 'owner_id');
        $owners = Owner::listBy(['id' => array_values(array_unique($owner_ids))]);
        $owners_by_ids = array_column($owners, null, 'id');

        // Also load Owners for the users having write access to the collections.
        $writer_owners_by_collections = UserOwner::listWritersByCollections($collections);

        // Load all the users associated to the UserOwners
        $user_owners = array_merge($owners, ...array_values($writer_owners_by_collections));
        $user_owners = array_filter($user_owners, fn (Owner $owner): bool => $owner instanceof UserOwner);
        $user_ids = array_column($user_owners, 'user_id');
        $users = $user_ids ? User::listBy(['id' => $user_ids]) : [];
        $users_by_ids = array_column($users, null, 'id');

        foreach ($user_owners as $user_owner) {
            // And preload the User of the UserOwners.
            $user_owner->setUser($users_by_ids[$user_owner->user_id]);
        }

        // Load all the teams associated to the TeamOwners.
        $team_owners = array_filter($owners, fn (Owner $owner): bool => $owner instanceof TeamOwner);
        $team_ids = array_column($team_owners, 'team_id');
        $teams = $team_ids ? Team::listBy(['id' => $team_ids]) : [];
        $teams_by_ids = array_column($teams, null, 'id');

        // Also load the organisations associated to the teams.
        $organisation_ids = array_column($teams, 'organisation_id');
        $organisations = $organisation_ids ? Organisation::listBy(['id' => $organisation_ids]) : [];
        $organisations_by_ids = array_column($organisations, null, 'id');

        foreach ($teams as $team) {
            // Preload the teams' organisations…
            $team->setOrganisation($organisations_by_ids[$team->organisation_id]);
        }

        foreach ($team_owners as $team_owner) {
            // … and the owners' teams.
            $team_owner->setTeam($teams_by_ids[$team_owner->team_id]);
        }

        // Finally, preload the owners and the publishers of the collections.
        foreach ($collections as $collection) {
            $owner = $owners_by_ids[$collection->owner_id];

            $writer_owners = Sorter::localeSort(
                $writer_owners_by_collections[$collection->id] ?? [],
                fn (UserOwner $writer_owner): string => $writer_owner->name(),
            );

            $collection->setOwner($owner);
            $collection->preloadPublishers([$owner, ...$writer_owners]);
        }

        return $this;
    }

    /**
     * Preload the shares of the collections, sorted by the username of the
     * users they are shared with, as well as these users.
     */
    public function shares(): self
    {
        $collections = [];

        foreach ($this->sources as $source) {
            if ($source instanceof Collection) {
                $collections[] = $source;
            }
        }

        if (!$collections) {
            return $this;
        }

        $shares = CollectionShare::listBy([
            'collection_id' => array_column($collections, 'id'),
        ]);

        $user_ids = array_column($shares, 'user_id');
        $user_ids = array_unique($user_ids);
        $user_ids = array_values($user_ids);

        $users_by_ids = [];

        if ($user_ids) {
            $users = User::listBy(['id' => $user_ids]);
            $users_by_ids = array_column($users, null, 'id');
        }

        $shares_by_collection_ids = [];

        foreach ($shares as $share) {
            $share->preloadUser($users_by_ids[$share->user_id]);
            $shares_by_collection_ids[$share->collection_id][] = $share;
        }

        foreach ($collections as $collection) {
            $collection_shares = $shares_by_collection_ids[$collection->id] ?? [];

            $collection_shares = Sorter::localeSort(
                $collection_shares,
                fn (CollectionShare $share): string => $share->user()->username,
            );

            $collection->preloadShares($collection_shares);
        }

        return $this;
    }

    /**
     * Preload the number of links of the sources that the given user can view.
     *
     * The hidden links are counted only in the sources whose hidden links can
     * be viewed by the user. This avoids to join the links table for sources
     * which never have hidden links (i.e. feeds) or which user has access to.
     */
    public function countLinksFor(?User $user): self
    {
        if (!$this->sources) {
            return $this;
        }

        // The access to the hidden links depends on the shares of the
        // collections, so we preload them (except for visitors).
        if ($user) {
            $this->shares();
        }

        $sources_with_hidden_links = [];
        $sources_without_hidden_links = [];

        foreach ($this->sources as $source) {
            if ($source instanceof Feed || auth\Access::can($user, 'viewHiddenLinks', $source)) {
                $sources_with_hidden_links[] = $source;
            } else {
                $sources_without_hidden_links[] = $source;
            }
        }

        $counts = Link::countByLists($sources_with_hidden_links, ['hidden' => true]);
        $counts += Link::countByLists($sources_without_hidden_links, ['hidden' => false]);

        foreach ($this->sources as $source) {
            $source_count = $counts[$source->id] ?? 0;
            $source->preloadCountLinksByUser($user, $source_count);
        }

        return $this;
    }

    /**
     * Preload the number of streams of the given user in which the collections
     * are sources.
     */
    public function countStreamsFor(?User $user): self
    {
        if (!$user) {
            return $this;
        }

        $counts = StreamToFollow::countByUserAndSources($user, $this->sources);

        foreach ($this->sources as $source) {
            $source->preloadCountStreamsByUser($user, $counts[$source->id] ?? 0);
        }

        return $this;
    }
}
