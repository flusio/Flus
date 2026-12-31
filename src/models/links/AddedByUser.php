<?php

namespace App\models\links;

use App\models\Owner;
use App\models\TeamOwner;
use App\models\User;
use App\utils\Belt;
use Minz\Database;

/**
 * Add the relation between a link and the user who added it.
 *
 * A link can have no user: it is then a link that the server knows about, but
 * that nobody added to their own links.
 *
 * This trait requires utils\Memoizer.
 *
 * @author  Marien Fressinaud <dev@marienfressinaud.fr>
 * @license http://www.gnu.org/licenses/agpl-3.0.en.html AGPL
 */
trait AddedByUser
{
    #[Database\Column]
    public ?string $user_id = null;

    /**
     * Return a link with the given URL belonging to the owner. Any matching
     * link that already exists in the database is returned. Otherwise, the
     * link is built as added by the given user, if any.
     *
     * The URL is sanitized before being searched, so you don't have to do it
     * yourself.
     */
    public static function findOrBuildByUrl(string $url, Owner $owner, ?User $by): self
    {
        $url = \SpiderBits\Url::sanitize($url);

        $link = self::findBy([
            'owner_id' => $owner->id,
            'url_hash' => Belt::hashUrl($url),
        ]);

        if (!$link) {
            $link = new self($url, $owner, $by);
        }

        return $link;
    }

    /**
     * Copy a Link to the given owner. The copy is added by the given user.
     *
     * The URL is kept as it is (i.e. it is not sanitized again) so the copy
     * has the same url_hash as the original link, even if the URL has been
     * sanitized with older rules.
     */
    public static function copy(self $link, Owner $owner, User $by): self
    {
        $link_copied = new self($link->url, $owner, $by);

        $link_copied->url = $link->url;
        $link_copied->url_hash = $link->url_hash;

        $link_copied->title = $link->title;
        $link_copied->url_feeds = $link->url_feeds;
        $link_copied->url_replies = $link->url_replies;
        $link_copied->image_filename = $link->image_filename;
        $link_copied->reading_time = $link->reading_time;
        $link_copied->fetched_at = $link->fetched_at;
        $link_copied->fetched_code = $link->fetched_code;
        $link_copied->fetched_count = $link->fetched_count;
        $link_copied->fetched_retry_at = $link->fetched_retry_at;

        return $link_copied;
    }

    /**
     * Return the link of the given owner with the same URL as the given link.
     *
     * If the owner doesn't have this link yet, it is copied as added by the
     * given user. The copy is not saved in database.
     */
    public static function findOrCopy(self $link, Owner $owner, User $by): self
    {
        if ($link->owner_id === $owner->id) {
            return $link;
        }

        $owned_link = self::findBy([
            'owner_id' => $owner->id,
            'url_hash' => $link->url_hash,
        ]);

        return $owned_link ?? self::copy($link, $owner, $by);
    }

    /**
     * Return the user who added the link, if any.
     */
    public function user(): ?User
    {
        return $this->memoize('user', function (): ?User {
            if (!$this->user_id) {
                return null;
            }

            return User::find($this->user_id);
        });
    }

    /**
     * Return whether the user who added the link is no longer in the team
     * owning it.
     */
    public function isAddedByFormerTeamMember(): bool
    {
        $owner = $this->owner();

        if (!($owner instanceof TeamOwner)) {
            return false;
        }

        $user = $this->user();
        return !$user || !$owner->team()->hasMember($user);
    }

    /**
     * Set the user who added the link.
     *
     * The user is memoized so it doesn't have to be loaded from the database
     * by user().
     */
    public function setUser(?User $user): void
    {
        $this->user_id = $user?->id;
        $this->memoizeValue('user', $user);
    }

    /**
     * Return links of the given user.
     *
     * The links are sorted by published_at.
     *
     * If unshared links are included, published_at is set to the creation
     * date of the links instead of the date of publication in collections.
     *
     * If unshared links are excluded, links are returned on the base of
     * their relation with collections. It means that published_at will be set
     * to the date of attachment of the related collection. If a link is
     * attached to multiple collections, it could potentially return the same
     * link several times with different published_at. However, the method
     * takes care of it and will return the link only once by taking the most
     * recent attachment.
     *
     * @param array{
     *     'unshared'?: bool,
     *     'tag'?: string,
     *     'offset'?: int,
     *     'limit'?: int|'ALL',
     * } $options
     *
     * Description of the options:
     *
     * - unshared (default to true), indicates if unshared links must be
     *   included. Shared links are visible and are included in one public
     *   collection at least.
     * - tag, to filter links by the given tag.
     * - offset (default to 0), the offset for pagination
     * - limit (default to 'ALL') the limit for pagination
     *
     * @return self[]
     */
    public static function listByUser(User $user, array $options = []): array
    {
        $default_options = [
            'unshared' => true,
            'tag' => '',
            'offset' => 0,
            'limit' => 'ALL',
        ];
        $options = array_merge($default_options, $options);

        $parameters = [
            ':owner_id' => $user->owner()->id,
            ':offset' => $options['offset'],
        ];

        $published_at_clause = 'l.created_at AS published_at';

        $visibility_clause = '';
        $join_clause = '';
        $group_by_clause = '';
        if (!$options['unshared']) {
            $visibility_clause = 'AND l.is_hidden = false';
            $join_clause = <<<SQL
                INNER JOIN links_to_collections lc
                ON lc.link_id = l.id

                INNER JOIN collections c
                ON lc.collection_id = c.id
                AND c.is_public = true
                AND c.owner_id = :owner_id
            SQL;

            $published_at_clause = 'MAX(lc.created_at) AS published_at';
            $group_by_clause = 'GROUP BY l.id';
        }

        $tag_clause = '';
        if ($options['tag']) {
            $tag_clause = 'AND l.tags ?? :tag';
            $parameters[':tag'] = mb_strtolower($options['tag']);
        }

        $limit_clause = '';
        if ($options['limit'] !== 'ALL') {
            $limit_clause = 'LIMIT :limit';
            $parameters[':limit'] = $options['limit'];
        }

        $sql = <<<SQL
            SELECT l.*, {$published_at_clause}
            FROM links l

            {$join_clause}

            WHERE l.owner_id = :owner_id

            {$visibility_clause}
            {$tag_clause}

            {$group_by_clause}
            ORDER BY published_at DESC, l.id
            OFFSET :offset
            {$limit_clause}
        SQL;

        $database = Database::get();
        $statement = $database->prepare($sql);
        $statement->execute($parameters);

        return self::fromDatabaseRows($statement->fetchAll());
    }

    /**
     * Count links of the given user.
     *
     * @param array{
     *     'unshared'?: bool,
     *     'tag'?: string,
     * } $options
     *
     * Description of the options:
     *
     * - unshared (default to true), indicates if unshared links must be
     *   included. Shared links are visible and are included in one public
     *   collection at least.
     * - tag, to filter links by the given tag.
     */
    public static function countByUser(
        User $user,
        array $options = [],
    ): int {
        $default_options = [
            'unshared' => true,
            'tag' => '',
        ];
        $options = array_merge($default_options, $options);

        $parameters = [
            ':owner_id' => $user->owner()->id,
        ];

        $visibility_clause = '';
        $join_clause = '';
        if (!$options['unshared']) {
            $visibility_clause = 'AND l.is_hidden = false';
            $join_clause = <<<SQL
                INNER JOIN links_to_collections lc
                ON lc.link_id = l.id

                INNER JOIN collections c
                ON lc.collection_id = c.id
                AND c.is_public = true
                AND c.owner_id = :owner_id
            SQL;
        }

        $tag_clause = '';
        if ($options['tag']) {
            $tag_clause = 'AND l.tags ?? :tag';
            $parameters[':tag'] = mb_strtolower($options['tag']);
        }

        $sql = <<<SQL
            SELECT COUNT(distinct l.id)
            FROM links l

            {$join_clause}

            WHERE l.owner_id = :owner_id

            {$visibility_clause}
            {$tag_clause}
        SQL;

        $database = Database::get();
        $statement = $database->prepare($sql);
        $statement->execute($parameters);

        return intval($statement->fetchColumn());
    }

    /**
     * Return a list of suggested links for the user.
     *
     * Suggested links have the same URL as the given one, but are from
     * other users if they added notes to them.
     *
     * @return self[]
     */
    public static function listSuggestedFor(User $user, self $link): array
    {
        $sql = <<<SQL
            SELECT l.* FROM links l

            -- Select the links with the same URL but not owned by the current
            -- user, and not the current link.
            WHERE l.url_hash = :url_hash
            AND l.owner_id != :owner_id
            AND l.id != :link_id

            AND EXISTS (
                -- Only if it's present in a collection...
                SELECT 1 FROM links_to_collections lc

                WHERE lc.link_id = l.id
                AND lc.collection_id IN (
                    -- ... owned by the user...
                    SELECT c.id FROM collections c WHERE c.owner_id = :owner_id
                    UNION
                    -- ... or shared with the user.
                    SELECT cs.collection_id FROM collection_shares cs WHERE cs.user_id = :user_id
                )
            )

            -- And only if there are notes attached to the links.
            AND EXISTS (
                SELECT 1 FROM notes n
                WHERE n.link_id = l.id
            )
        SQL;

        $database = Database::get();
        $statement = $database->prepare($sql);
        $statement->execute([
            ':url_hash' => $link->url_hash,
            ':link_id' => $link->id,
            ':owner_id' => $user->owner()->id,
            ':user_id' => $user->id,
        ]);

        return self::fromDatabaseRows($statement->fetchAll());
    }

    /**
     * Return the number of collections containing the link, among those of the
     * user and of their teams.
     */
    public function numberCollectionsForUser(User $user): int
    {
        return $this->memoize(['number_collections', $user], function () use ($user): int {
            $numbers = self::countCollectionsByOwners([$this], $user->owners());
            return array_sum($numbers[$this->url_hash] ?? []);
        });
    }

    /**
     * Set the number of collections of a user without querying the database.
     *
     * @see Preloader
     */
    public function preloadNumberCollectionsForUser(User $user, int $number): void
    {
        $this->memoizeValue(['number_collections', $user], $number);
    }

    /**
     * Return the numbers of collections containing the given links, for each of
     * the given owners.
     *
     * They are indexed by the URL hashes of the links, then by the ids of the
     * owners.
     *
     * The links and the owners without any collection are absent from the
     * returned array.
     *
     * @param self[] $links
     * @param Owner[] $owners
     * @param positive-int $chunk_size
     *
     * @return array<string, array<string, int>>
     */
    public static function countCollectionsByOwners(
        array $links,
        array $owners,
        int $chunk_size = 1000,
    ): array {
        $url_hashes = array_column($links, 'url_hash');
        $url_hashes = array_unique($url_hashes);
        $url_hashes = array_values($url_hashes);

        $owner_ids = array_column($owners, 'id');
        $owner_ids_as_question_marks = array_fill(0, count($owner_ids), '?');
        $owner_ids_where_statement = implode(', ', $owner_ids_as_question_marks);

        $numbers = [];

        foreach (array_chunk($url_hashes, $chunk_size) as $chunk_url_hashes) {
            $hashes_as_question_marks = array_fill(0, count($chunk_url_hashes), '?');
            $hashes_where_statement = implode(', ', $hashes_as_question_marks);

            $sql = <<<SQL
                SELECT l.url_hash, l.owner_id, COUNT(*) AS number_collections
                FROM collections c, links_to_collections lc, links l

                WHERE l.url_hash IN ({$hashes_where_statement})
                AND l.owner_id IN ({$owner_ids_where_statement})

                AND lc.link_id = l.id
                AND lc.collection_id = c.id

                AND c.type = 'collection'

                GROUP BY l.url_hash, l.owner_id
            SQL;

            $database = Database::get();
            $statement = $database->prepare($sql);
            $statement->execute(array_merge($chunk_url_hashes, $owner_ids));

            foreach ($statement->fetchAll() as $row) {
                $url_hash = strval($row['url_hash']);
                $owner_id = strval($row['owner_id']);
                $numbers[$url_hash][$owner_id] = intval($row['number_collections']);
            }
        }

        return $numbers;
    }

    /**
     * Return links of the given user which have at least one note.
     *
     * @return self[]
     */
    public static function listByUserWithNotes(User $user): array
    {
        $sql = <<<SQL
            SELECT l.*
            FROM links l, notes n

            WHERE l.id = n.link_id
            AND l.owner_id = :owner_id

            ORDER BY l.created_at DESC, l.id
        SQL;

        $database = Database::get();
        $statement = $database->prepare($sql);
        $statement->execute([
            ':owner_id' => $user->owner()->id,
        ]);

        return self::fromDatabaseRows($statement->fetchAll());
    }

    /**
     * Return the links of the given user matching the given URLs, indexed by
     * their URL hashes.
     *
     * @param string[] $urls
     * @param positive-int $chunk_size
     *
     * @return array<string, self>
     */
    public static function listByUserAndUrls(User $user, array $urls, int $chunk_size = 1000): array
    {
        $url_hashes = array_map(Belt::hashUrl(...), $urls);
        $url_hashes = array_values(array_unique($url_hashes));

        $links_by_url_hashes = [];

        foreach (array_chunk($url_hashes, $chunk_size) as $chunk_url_hashes) {
            $links = self::listBy([
                'owner_id' => $user->owner()->id,
                'url_hash' => $chunk_url_hashes,
            ]);

            foreach ($links as $link) {
                $links_by_url_hashes[$link->url_hash] = $link;
            }
        }

        return $links_by_url_hashes;
    }
}
