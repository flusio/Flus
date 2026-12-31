<?php

namespace App\models\links;

use App\models\Collection;
use App\models\Link;
use App\models\Note;
use App\models\notes;
use App\models\Owner;
use App\models\Source;
use App\models\SystemOwner;
use App\models\UrlStatus;
use App\models\User;
use App\utils\OriginFormatter;

/**
 * Load in batch the data that a list of links would otherwise load one by one.
 *
 * The loaded values are pushed in the memoizer cache of the links, so that the
 * corresponding methods return them without querying the database again. A
 * list of links can then be rendered with a constant number of queries.
 *
 *     Preloader::for($links)
 *         ->sources()
 *         ->numberCollectionsFor($user);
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
     * @param Link[] $links
     */
    private function __construct(
        private array $links,
    ) {
    }

    /**
     * @param Link[] $links
     */
    public static function for(array $links): self
    {
        return new self($links);
    }

    /**
     * Preload the sources of the links.
     */
    public function sources(): self
    {
        $sources_by_ids = Source::listFromLinks($this->links);

        foreach ($this->links as $link) {
            $source = null;
            if ($link->source_id) {
                $source = $sources_by_ids[$link->source_id] ?? null;
            }

            $link->preloadSource($source);
        }

        return $this;
    }

    /**
     * Preload the collections containing the links that the given user can
     * view, or only the public ones if the user is null.
     */
    public function collectionsFor(?User $user): self
    {
        $collections_by_link_ids = Collection::listByLinks($this->links, [
            'context_user' => $user,
        ]);

        foreach ($this->links as $link) {
            $link->preloadCollectionsFor($user, $collections_by_link_ids[$link->id] ?? []);
        }

        return $this;
    }

    /**
     * Preload the notes attached to the links.
     */
    public function notes(): self
    {
        $notes_by_link_ids = Note::listByLinks($this->links);

        $notes = [];
        foreach ($notes_by_link_ids as $link_notes) {
            $notes = array_merge($notes, $link_notes);
        }
        notes\Preloader::for($notes)->authors();

        foreach ($this->links as $link) {
            $link->preloadNotes($notes_by_link_ids[$link->id] ?? []);
        }

        return $this;
    }

    /**
     * Preload the featured notes of the links.
     */
    public function featuredNotes(): self
    {
        $featured_notes_by_link_ids = Note::listFeaturedByLinks($this->links);

        foreach ($this->links as $link) {
            $link->preloadFeaturedNote($featured_notes_by_link_ids[$link->id] ?? null);
        }

        return $this;
    }

    /**
     * Preload the number of notes attached to the links.
     */
    public function numberNotes(): self
    {
        $numbers_by_link_ids = Note::countByLinks($this->links);

        foreach ($this->links as $link) {
            $link->preloadNumberNotes($numbers_by_link_ids[$link->id] ?? 0);
        }

        return $this;
    }

    /**
     * Preload the owners of the links.
     */
    public function owners(): self
    {
        $owner_ids = array_column($this->links, 'owner_id');
        $owner_ids = array_unique($owner_ids);

        $owners_by_ids = [];

        // The system owner is created if it doesn't exist yet: it is loaded
        // apart from the other owners.
        if (in_array(SystemOwner::ID, $owner_ids)) {
            $owners_by_ids[SystemOwner::ID] = SystemOwner::get();
        }

        $other_owner_ids = array_diff($owner_ids, [SystemOwner::ID]);
        if ($other_owner_ids) {
            $owners = Owner::listBy(['id' => array_values($other_owner_ids)]);
            $owners_by_ids += array_column($owners, null, 'id');
        }

        foreach ($this->links as $link) {
            $link->setOwner($owners_by_ids[$link->owner_id]);
        }

        return $this;
    }

    /**
     * Preload what tells if the given user can view the links that they
     * don't own: whether the links are in a public collection, or in a
     * collection shared with the user otherwise.
     */
    public function visibilityFor(?User $user): self
    {
        // Some links accessibility can be checked without additional information:
        // filter them first to avoid unnecessary database calls.
        $links = array_filter($this->links, function (Link $link) use ($user): bool {
            $is_feed_link = $link->owner_id === SystemOwner::ID;
            if ($is_feed_link) {
                return false;
            }

            // The ownership is checked last as it loads the owners of the user.
            $is_owned = $user && $user->isOwningLink($link);
            return !$is_owned;
        });

        if (!$links) {
            return $this;
        }

        // A hidden link is never public, whatever its collections.
        $visible_links = array_filter($links, fn(Link $link): bool => !$link->is_hidden);
        $ids_in_public_collections = Link::listIdsInPublicCollections($visible_links);

        foreach ($visible_links as $link) {
            $link->setInPublicCollection(in_array($link->id, $ids_in_public_collections));
        }

        if (!$user) {
            return $this;
        }

        // The access to the remaining links depends on their sharing.
        $private_links = array_filter($links, fn(Link $link): bool => (
            $link->is_hidden || !$link->isInPublicCollection()
        ));
        $ids_shared = Link::listIdsSharedWith($user, $private_links);

        foreach ($private_links as $link) {
            $link->setSharedWith($user, in_array($link->id, $ids_shared));
        }

        return $this;
    }

    /**
     * Preload the models designated by the origins of the links, as the given
     * user can view them.
     *
     * Contrary to the other values, the origins are memoized by the shared
     * OriginFormatter, which the views and Link::toJson() go through.
     */
    public function originsFor(?User $user): self
    {
        OriginFormatter::instance($user)->preloadOrigins($this->links);

        return $this;
    }

    /**
     * Preload the read, read later and dismissed statuses of the links for the
     * given user.
     */
    public function urlStatusesFor(?User $user): self
    {
        if (!$user) {
            return $this;
        }

        $url_statuses = UrlStatus::listOrBuildByLinks($user, $this->links);
        $user->preloadUrlStatuses($url_statuses);

        return $this;
    }

    /**
     * Preload the number of collections of the given user and of their teams
     * containing the links.
     */
    public function numberCollectionsFor(?User $user): self
    {
        if (!$user) {
            return $this;
        }

        $numbers_by_url_hashes = Link::countCollectionsByOwners($this->links, $user->owners());

        foreach ($this->links as $link) {
            $number = array_sum($numbers_by_url_hashes[$link->url_hash] ?? []);
            $link->preloadNumberCollectionsForUser($user, $number);
        }

        return $this;
    }
}
