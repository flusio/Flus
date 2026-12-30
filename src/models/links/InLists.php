<?php

namespace App\models\links;

use App\models\Collection;
use App\models\CollectionShare;
use App\models\Feed;
use App\models\LinkList;
use App\models\LinkToList;
use App\models\Source;
use App\models\SystemOwner;
use App\models\User;
use App\utils\ArrayHelper;
use App\utils\Belt;
use Minz\Database;

/**
 * Add the relation between a link and the lists (collections, feeds and
 * journals) that contain it.
 *
 * This trait requires utils\Memoizer.
 *
 * @author  Marien Fressinaud <dev@marienfressinaud.fr>
 * @license http://www.gnu.org/licenses/agpl-3.0.en.html AGPL
 */
trait InLists
{
    /**
     * Return the collections attached to the current link that the given user
     * can view, or only the public ones if the user is null.
     *
     * @return Collection[]
     */
    public function collectionsFor(?User $user): array
    {
        return $this->memoize(['collections', $user], fn(): array => Collection::listByLink($this, [
            'context_user' => $user,
        ]));
    }

    /**
     * Set the link's collections.
     *
     * The given user is the person who adds the link to the collections.
     *
     * @param Collection[] $collections
     *
     * @throws \DomainException
     *     If the link cannot be put in one of the collections.
     */
    public function setCollections(
        array $collections,
        User $by,
        ?\DateTimeImmutable $at = null,
        bool $sync_publication_frequency = true,
    ): void {
        LinkToList::requireCompatibleOwners([$this], $collections);

        $previous_collections = Collection::listByLink($this);

        [$attached_collections, $detached_collections] = LinkToList::set(
            $this,
            $collections,
            $previous_collections,
            [
                'created_at' => $at,
                'user_id' => $by->id,
            ],
        );

        $this->unmemoizeCollections();

        if ($sync_publication_frequency) {
            $collections_to_sync = array_merge($attached_collections, $detached_collections);
            foreach ($collections_to_sync as $collection) {
                $collection->syncPublicationFrequencyPerYear();
                $collection->save();
            }
        }
    }

    /**
     * Add the link to the collections.
     *
     * The given user is the person who adds the link to the collections.
     *
     * @param Collection[] $collections
     *
     * @throws \DomainException
     *     If the link cannot be put in one of the collections.
     */
    public function addCollections(
        array $collections,
        User $by,
        ?\DateTimeImmutable $at = null,
        bool $sync_publication_frequency = true,
    ): void {
        LinkToList::requireCompatibleOwners([$this], $collections);

        LinkToList::attach([$this], $collections, [
            'created_at' => $at,
            'user_id' => $by->id,
        ]);

        $this->unmemoizeCollections();

        if ($sync_publication_frequency) {
            foreach ($collections as $collection) {
                $collection->syncPublicationFrequencyPerYear();
                $collection->save();
            }
        }
    }

    /**
     * Add the link to a collection.
     *
     * The given user is the person who adds the link to the collection.
     */
    public function addCollection(
        Collection $collection,
        User $by,
        ?\DateTimeImmutable $at = null,
        bool $sync_publication_frequency = true,
    ): void {
        $this->addCollections([$collection], $by, $at, $sync_publication_frequency);
    }

    /**
     * Remove the link from the collections.
     *
     * @param Collection[] $collections
     */
    public function removeCollections(
        array $collections,
        bool $sync_publication_frequency = true,
    ): void {
        LinkToList::detach([$this], $collections);

        $this->unmemoizeCollections();

        if ($sync_publication_frequency) {
            foreach ($collections as $collection) {
                $collection->syncPublicationFrequencyPerYear();
                $collection->save();
            }
        }
    }

    /**
     * Remove the link from a collection.
     */
    public function removeCollection(
        Collection $collection,
        bool $sync_publication_frequency = true,
    ): void {
        $this->removeCollections([$collection], $sync_publication_frequency);
    }

    /**
     * Forget the memoized values that depend on the collections of the link.
     */
    private function unmemoizeCollections(): void
    {
        $this->unmemoizePrefixed('collections_');
        $this->unmemoizePrefixed('number_collections_');
        $this->unmemoizePrefixed('shared_with_');
        $this->unmemoize('in_public_collection');
    }

    /**
     * Return whether anyone can view the link.
     *
     * The links of the feeds are always public. The other ones are public
     * only if they are visible and published in a public collection.
     */
    public function isPublic(): bool
    {
        if ($this->is_hidden) {
            return false;
        }

        $is_feed_link = $this->owner_id === SystemOwner::ID;
        return $is_feed_link || $this->isInPublicCollection();
    }

    /**
     * Return whether the link is in at least one public collection.
     */
    public function isInPublicCollection(): bool
    {
        return $this->memoize('in_public_collection', function (): bool {
            $ids = self::listIdsInPublicCollections([$this]);
            return in_array($this->id, $ids);
        });
    }

    /**
     * Set whether the link is in a public collection.
     */
    public function setInPublicCollection(bool $is_in_public_collection): void
    {
        $this->memoizeValue('in_public_collection', $is_in_public_collection);
    }

    /**
     * Return the ids of the given links that are in at least one public
     * collection.
     *
     * @param self[] $links
     *
     * @return string[]
     */
    public static function listIdsInPublicCollections(array $links): array
    {
        if (!$links) {
            return [];
        }

        $link_ids = array_column($links, 'id');
        $ids_as_question_marks = array_fill(0, count($link_ids), '?');
        $ids_as_question_marks = implode(', ', $ids_as_question_marks);

        $sql = <<<SQL
            SELECT DISTINCT lc.link_id
            FROM links_to_collections lc, collections c

            WHERE lc.link_id IN ({$ids_as_question_marks})
            AND lc.collection_id = c.id
            AND c.type = 'collection'
            AND c.is_public = true
        SQL;

        $database = Database::get();
        $statement = $database->prepare($sql);
        $statement->execute($link_ids);

        return array_map(strval(...), $statement->fetchAll(\PDO::FETCH_COLUMN));
    }

    /**
     * Return the source of the link.
     */
    public function source(): ?Source
    {
        return $this->memoize('source', function (): ?Source {
            if (!$this->source_id) {
                return null;
            }
            return Source::find($this->source_id);
        });
    }

    /**
     * Set the source of the link.
     *
     * The source is memoized so it doesn't have to be loaded from the database
     * by source().
     */
    public function setSource(?Source $source): void
    {
        $this->setSourceId($source?->id);
        $this->memoizeValue('source', $source);
    }

    /**
     * Set the source of the link, by its id.
     *
     * Prefer setSource() if you already have the source at hand.
     */
    public function setSourceId(?string $source_id): void
    {
        $this->source_id = $source_id;
        $this->unmemoize('source');
    }

    /**
     * Set the source of the link without querying the database.
     *
     * @see Preloader
     */
    public function preloadSource(?Source $source): void
    {
        $this->memoizeValue('source', $source);
    }

    /**
     * Set the collections of the link that the given user can view (or the
     * public ones if the user is null), without querying the database.
     *
     * @see Preloader
     *
     * @param Collection[] $collections
     */
    public function preloadCollectionsFor(?User $user, array $collections): void
    {
        $this->memoizeValue(['collections', $user], $collections);
    }

    /**
     * Return whether the link is shared with the given user or not (i.e. it is
     * attached to a shared collection or to an owned collection).
     *
     * If $access_type is 'any' or 'read', the method returns true just if a
     * collection_share exists for this collection and user.
     *
     * If $access_type is 'write', the method will check that the collection
     * share has a 'write' type.
     *
     * $access_type has no effect if a link is in an owned collection (i.e. it
     * implies the user has write effect over it).
     *
     * @param 'any'|'read'|'write' $access_type
     */
    public function sharedWith(User $user, string $access_type = 'any'): bool
    {
        return $this->memoize(
            ['shared_with', $user, $access_type],
            fn(): bool => (
                Collection::existsForUserAndLink($user, $this) ||
                CollectionShare::existsForUserAndLink($user, $this, $access_type)
            )
        );
    }

    /**
     * Set whether the link is shared with the given user, whatever the type
     * of access.
     */
    public function setSharedWith(User $user, bool $is_shared): void
    {
        $this->memoizeValue(['shared_with', $user, 'any'], $is_shared);
    }

    /**
     * Return the ids of the given links that are shared with the user (i.e.
     * they are attached to a shared collection or to an owned collection).
     *
     * It must be kept in sync with sharedWith().
     *
     * @param self[] $links
     *
     * @return string[]
     */
    public static function listIdsSharedWith(User $user, array $links): array
    {
        if (!$links) {
            return [];
        }

        $link_ids = array_column($links, 'id');
        $ids_as_question_marks = array_fill(0, count($link_ids), '?');
        $ids_as_question_marks = implode(', ', $ids_as_question_marks);

        $sql = <<<SQL
            SELECT DISTINCT lc.link_id
            FROM links_to_collections lc, collections c

            WHERE lc.link_id IN ({$ids_as_question_marks})
            AND lc.collection_id = c.id
            AND c.type = 'collection'

            AND (
                c.owner_id = ?
                OR EXISTS (
                    SELECT 1
                    FROM collection_shares cs

                    WHERE cs.collection_id = c.id
                    AND cs.user_id = ?
                )
            )
        SQL;

        $database = Database::get();
        $statement = $database->prepare($sql);
        $statement->execute(array_merge($link_ids, [
            $user->owner()->id,
            $user->id,
        ]));

        return array_map(strval(...), $statement->fetchAll(\PDO::FETCH_COLUMN));
    }

    /**
     * Return links of the given list.
     *
     * The published_at property of the links is set to the date of their
     * attachment to the list, and the links are sorted by this date.
     *
     * @param array{
     *     'published_date'?: ?\DateTimeImmutable,
     *     'source'?: ?string,
     *     'hidden'?: bool,
     *     'offset'?: int,
     *     'limit'?: int|'ALL',
     * } $options
     *
     * Description of the options:
     *
     * - published_date (default to null), limits the selection to the given publication date
     * - source (default to null), limits the selection to the given source
     * - hidden (default to true), indicates if hidden links must be included
     * - offset (default to 0), the offset for pagination
     * - limit (default to 'ALL') the limit for pagination
     *
     * @return self[]
     */
    public static function listByList(LinkList $link_list, array $options = []): array
    {
        $default_options = [
            'published_date' => null,
            'source' => null,
            'hidden' => true,
            'offset' => 0,
            'limit' => 'ALL',
        ];
        $options = array_merge($default_options, $options);

        $parameters = [
            ':collection_id' => $link_list->id,
            ':offset' => $options['offset'],
        ];

        $date_clause = '';
        if ($options['published_date'] !== null) {
            $date_clause = "AND lc.created_at >= :published_start AND lc.created_at <= :published_end";

            $start = $options['published_date']->modify('00:00:00');
            $end = $start->modify('23:59:59');

            $parameters[':published_start'] = $start->format(Database\Column::DATETIME_FORMAT);
            $parameters[':published_end'] = $end->format(Database\Column::DATETIME_FORMAT);
        }

        $source = $options['source'];
        $source_clause = '';
        if ($source) {
            $source_clause = 'AND source_id = :source';
            $parameters[':source'] = $source;
        }

        $visibility_clause = '';
        if (!$options['hidden']) {
            $visibility_clause = 'AND l.is_hidden = false';
        }

        $limit_clause = '';
        if ($options['limit'] !== 'ALL') {
            $limit_clause = 'LIMIT :limit';
            $parameters[':limit'] = $options['limit'];
        }

        $sql = <<<SQL
            SELECT l.*, lc.created_at AS published_at
            FROM links l, links_to_collections lc

            WHERE l.id = lc.link_id
            AND lc.collection_id = :collection_id
            {$date_clause}
            {$source_clause}
            {$visibility_clause}

            ORDER BY lc.created_at DESC, l.id
            OFFSET :offset
            {$limit_clause}
        SQL;

        $database = Database::get();
        $statement = $database->prepare($sql);
        $statement->execute($parameters);

        return self::fromDatabaseRows($statement->fetchAll());
    }

    /**
     * Return the number of links of the given lists, indexed by the ids of the
     * lists.
     *
     * The lists without links are absent from the returned array.
     *
     * @param LinkList[] $link_lists
     * @param array{
     *     'hidden'?: bool,
     *     'since'?: ?\DateTimeImmutable,
     * } $options
     *
     * Description of the options:
     *
     * - hidden (default to true), indicates if hidden links must be counted
     * - since (default to null), counts links that have been added since the
     *   given date only
     *
     * @return array<string, int>
     */
    public static function countByLists(array $link_lists, array $options = []): array
    {
        if (!$link_lists) {
            return [];
        }

        $default_options = [
            'hidden' => true,
            'since' => null,
        ];
        $options = array_merge($default_options, $options);

        $parameters = [];
        $ids_placeholders = [];

        foreach (array_values($link_lists) as $index => $link_list) {
            $placeholder = ":collection_id_{$index}";
            $ids_placeholders[] = $placeholder;
            $parameters[$placeholder] = $link_list->id;
        }

        /** @var literal-string */
        $ids_statement = implode(', ', $ids_placeholders);

        // The links of the feeds are never hidden, so no need to check their
        // visibility if all the lists are feeds, allowing to avoid joining the
        // links table.
        $has_not_feeds = array_any(
            $link_lists,
            fn (LinkList $link_list): bool => !($link_list instanceof Feed),
        );

        $visibility_join_clause = '';
        $visibility_clause = '';
        if (!$options['hidden'] && $has_not_feeds) {
            $visibility_join_clause = 'INNER JOIN links l ON l.id = lc.link_id';
            $visibility_clause = 'AND l.is_hidden = false';
        }

        $since_clause = '';
        if ($options['since']) {
            $since_clause = 'AND lc.created_at >= :since';
            $parameters[':since'] = $options['since']->format(Database\Column::DATETIME_FORMAT);
        }

        $sql = <<<SQL
            SELECT lc.collection_id, COUNT(*) AS count
            FROM links_to_collections lc

            {$visibility_join_clause}

            WHERE lc.collection_id IN ({$ids_statement})

            {$since_clause}

            {$visibility_clause}

            GROUP BY lc.collection_id
        SQL;

        $database = Database::get();
        $statement = $database->prepare($sql);
        $statement->execute($parameters);

        return array_map(intval(...), $statement->fetchAll(\PDO::FETCH_KEY_PAIR));
    }

    /**
     * Count links of the given list.
     *
     * @see self::countByLists
     *
     * @param array{
     *     'hidden'?: bool,
     *     'since'?: ?\DateTimeImmutable,
     * } $options
     */
    public static function countByList(LinkList $link_list, array $options = []): int
    {
        $counts = self::countByLists([$link_list], $options);
        return $counts[$link_list->id] ?? 0;
    }

    /**
     * Find a link by its URL and collection but not owned by the given user.
     */
    public static function findNotOwnedByCollectionAndUrl(
        User $user,
        Collection $collection,
        string $url_hash,
    ): ?self {
        $sql = <<<SQL
            SELECT l.*
            FROM links l, links_to_collections lc

            WHERE lc.link_id = l.id
            AND lc.collection_id = :collection_id

            AND l.url_hash = :url_hash
            AND l.owner_id != :owner_id
        SQL;

        $database = Database::get();
        $statement = $database->prepare($sql);
        $statement->execute([
            ':owner_id' => $user->owner()->id,
            ':collection_id' => $collection->id,
            ':url_hash' => $url_hash,
        ]);

        $result = $statement->fetch();
        if (is_array($result)) {
            return self::fromDatabaseRow($result);
        } else {
            return null;
        }
    }

    /**
     * Return the oldest publication date in the source since the given date.
     */
    public static function getOldestPublicationDateSince(
        Source $source,
        \DateTimeImmutable $since
    ): ?\DateTimeImmutable {
        $sql = <<<SQL
            SELECT created_at
            FROM links_to_collections

            WHERE collection_id = :collection_id
            AND created_at >= :since

            ORDER BY created_at ASC
            LIMIT 1
        SQL;

        $database = Database::get();
        $statement = $database->prepare($sql);
        $statement->execute([
            ':collection_id' => $source->id,
            ':since' => $since->format(Database\Column::DATETIME_FORMAT),
        ]);

        $published_at = $statement->fetchColumn();

        if (!is_string($published_at)) {
            return null;
        }

        $published_at = \DateTimeImmutable::createFromFormat(
            Database\Column::DATETIME_FORMAT,
            $published_at,
        );

        if ($published_at === false) {
            return null;
        }

        return $published_at;
    }

    /**
     * Return the list of link ids indexed by url hashes for the given source.
     *
     * Only the links matching the given URLs are returned. The URLs must be
     * sanitized.
     *
     * @param string[] $urls
     * @param positive-int $chunk_size
     *
     * @return array<string, string>
     */
    public static function listUrlHashesToIdsBySource(
        Source $source,
        array $urls,
        int $chunk_size = 500,
    ): array {
        $url_hashes = array_unique(array_map(Belt::hashUrl(...), $urls));
        $link_ids_by_url_hashes = [];

        foreach (array_chunk($url_hashes, $chunk_size) as $chunk_url_hashes) {
            $values_as_question_marks = array_fill(0, count($chunk_url_hashes), '?');
            $values_placeholder = implode(', ', $values_as_question_marks);

            $sql = <<<SQL
                SELECT l.url_hash, l.id FROM links l, links_to_collections lc
                WHERE lc.link_id = l.id
                AND lc.collection_id = ?
                AND l.url_hash IN ({$values_placeholder})
            SQL;

            $database = Database::get();
            $statement = $database->prepare($sql);
            $statement->execute([$source->id, ...$chunk_url_hashes]);

            $link_ids_by_url_hashes += $statement->fetchAll(\PDO::FETCH_KEY_PAIR);
        }

        return $link_ids_by_url_hashes;
    }

    /**
     * Return the list of urls indexed by entry ids for the given feed.
     *
     * Only the links matching the given entry ids are returned.
     *
     * @param string[] $feed_entry_ids
     * @param positive-int $chunk_size
     *
     * @return array<string, array{
     *     'id': string,
     *     'url': string,
     * }>
     */
    public static function listEntryIdsToUrlsByFeed(
        Feed $feed,
        array $feed_entry_ids,
        int $chunk_size = 500,
    ): array {
        $feed_entry_ids = array_unique($feed_entry_ids);
        $link_urls_by_entry_ids = [];

        foreach (array_chunk($feed_entry_ids, $chunk_size) as $chunk_feed_entry_ids) {
            $values_as_question_marks = array_fill(0, count($chunk_feed_entry_ids), '?');
            $values_placeholder = implode(', ', $values_as_question_marks);

            $sql = <<<SQL
                SELECT l.feed_entry_id, l.id, l.url
                FROM links l, links_to_collections lc

                WHERE l.id = lc.link_id
                AND lc.collection_id = ?
                AND l.feed_entry_id IN ({$values_placeholder})

                ORDER BY lc.created_at DESC, l.id
            SQL;

            $database = Database::get();
            $statement = $database->prepare($sql);
            $statement->execute([$feed->id, ...$chunk_feed_entry_ids]);

            $link_urls_by_entry_ids += $statement->fetchAll(\PDO::FETCH_UNIQUE);
        }

        return $link_urls_by_entry_ids;
    }
}
