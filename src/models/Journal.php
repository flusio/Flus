<?php

namespace App\models;

use App\models\database\FindOrInsert;
use Minz\Database;

/**
 * The journal of a user: a system list filled with the links published in the
 * sources that the user follows.
 *
 * @author  Marien Fressinaud <dev@marienfressinaud.fr>
 * @license http://www.gnu.org/licenses/agpl-3.0.en.html AGPL
 */
class Journal extends LinkList
{
    use FindOrInsert;
    use link_lists\CreatedByUser;

    public function __construct(User $user)
    {
        parent::__construct();

        $this->name = _('Journal');
        $this->type = 'journal';
        $this->setUser($user);
        $this->setOwner($user->owner());
    }

    /**
     * Return the user of the journal.
     */
    public function user(): User
    {
        return $this->memoize('user', fn(): User => User::require((string) $this->user_id));
    }

    /**
     * Return the localized name of the journal.
     */
    public function name(): string
    {
        return _('Journal');
    }

    /**
     * Return whether there are candidates newer than the journal’s latest link.
     *
     * @see Link::listCandidatesForJournal
     */
    public function hasCandidates(): bool
    {
        return Link::anyCandidateForJournal($this);
    }

    /**
     * Fill the journal with the candidate links and return the number of
     * links in the journal.
     *
     * @see Link::listCandidatesForJournal
     */
    public function fill(int $max): int
    {
        $links = $this->links();
        if (count($links) > 0) {
            return count($links);
        }

        $user = $this->user();
        $links = Link::listCandidatesForJournal($this, $max);

        foreach ($links as $followed_link) {
            $link = $user->obtainLink($followed_link);
            $link->setSourceId($followed_link->source_id);

            // If the link has already an origin info, we want to keep it.
            // Otherwise, we use the initial source URL.
            if (!$link->origin) {
                $collection_url = \Minz\Url::absoluteFor('source', [
                    'id' => $link->source_id,
                ]);
                $link->setOrigin($collection_url);
            }

            // Make sure to reset this value: it will be set to true later with
            // Link::groupLinksBySources
            $link->group_by_source = false;

            $link->save();

            // And don't forget to add the link to the journal!
            $this->addLinks([$link], by: $user, at: $followed_link->published_at);
        }

        Link::groupLinksBySources($this);

        return count($links);
    }

    /**
     * Replace the journal with up to $max candidates when newer links exist.
     * Old entries are detached without changing their reading statuses.
     */
    public function refresh(int $max): int
    {
        $database = Database::get();
        $database->beginTransaction();

        try {
            // Serialize refreshes so a second request sees the refreshed journal.
            $statement = $database->prepare('SELECT id FROM collections WHERE id = ? FOR UPDATE');
            $statement->execute([$this->id]);

            if ($this->hasCandidates()) {
                LinkToList::deleteBy(['collection_id' => $this->id]);
            }

            $count = $this->fill($max);
            $database->commit();
        } catch (\Throwable $error) {
            $database->rollBack();
            throw $error;
        }

        return $count;
    }

    /**
     * Remove the links having the same URLs as the given ones from the
     * journal.
     *
     * The given links don't have to be attached to the journal themselves
     * (e.g. they may be owned by another user): any link of the journal
     * sharing the same url_hash is detached.
     *
     * @param Link[] $links
     * @param positive-int $chunk_size
     */
    public function removeLinks(array $links, int $chunk_size = 500): void
    {
        $url_hashes = array_unique(array_column($links, 'url_hash'));

        foreach (array_chunk($url_hashes, $chunk_size) as $chunk_url_hashes) {
            $values_as_question_marks = array_fill(0, count($chunk_url_hashes), '?');
            $values_placeholder = implode(', ', $values_as_question_marks);

            $sql = <<<SQL
                DELETE FROM links_to_collections lc
                USING links l
                WHERE lc.link_id = l.id
                AND lc.collection_id = ?
                AND l.url_hash IN ({$values_placeholder})
            SQL;

            $database = Database::get();
            $statement = $database->prepare($sql);
            $statement->execute([$this->id, ...$chunk_url_hashes]);
        }
    }

    /**
     * Return the journal of the given user and create it if it doesn't exist
     * yet.
     *
     * You should never call it directly: use the `User::journal()` method instead.
     */
    public static function findOrCreateFor(User $user): self
    {
        return self::findOrInsert(
            ['owner_id' => $user->owner()->id],
            new self($user),
        );
    }
}
