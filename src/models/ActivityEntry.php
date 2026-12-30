<?php

namespace App\models;

use Minz\Database;

/**
 * An entry of the activity of a team, i.e. one or several consecutive
 * additions made by the same person, on the same day and on the same target.
 *
 * The entries are not stored: they are calculated from the data of the team.
 *
 * @phpstan-type EntryType 'link_added'|'note_added'|'collection_created'|'member_joined'
 *
 * @phpstan-type Addition array{
 *     type: EntryType,
 *     created_at: string,
 *     day: string,
 *     author_id: ?string,
 *     target_id: string,
 *     content_id: string,
 *     oldest_day: string,
 * }
 *
 * @phpstan-type AdditionsGroup non-empty-list<Addition>
 *
 * @author  Marien Fressinaud <dev@marienfressinaud.fr>
 * @license http://www.gnu.org/licenses/agpl-3.0.en.html AGPL
 */
class ActivityEntry
{
    /**
     * The minimal number of additions in a batch of days, unless there are
     * not enough additions.
     */
    public const BATCH_SIZE = 100;

    public const MAX_CONTENTS = 10;

    /**
     * @param EntryType $type
     * @param \DateTimeImmutable $created_at
     *     The date of the most recent addition.
     * @param string $day
     *     The day of the additions (Y-m-d), in the timezone of the application.
     * @param ?User $author
     *     The author of the additions, null if they are a former member.
     * @param Collection|Link|User $target
     *     The collection for an added link or a created collection, the link
     *     for a note, and the member for a new member.
     * @param array<Link|Note> $contents
     *     The first links or notes added, in chronological order.
     * @param int $count_additions
     *     The number of additions grouped in the entry.
     */
    private function __construct(
        public readonly string $type,
        public readonly \DateTimeImmutable $created_at,
        public readonly string $day,
        public readonly ?User $author,
        public readonly Collection|Link|User $target,
        public readonly array $contents,
        public readonly int $count_additions,
    ) {
    }

    /**
     * Return the number of links or notes that are not part of the contents.
     */
    public function countOtherContents(): int
    {
        return $this->count_additions - count($this->contents);
    }

    /**
     * Return the most recent entries of the given team.
     *
     * @return self[]
     */
    public static function listByTeam(Team $team, int $limit): array
    {
        $additions = self::listAdditions($team, before: null);
        $grouped_additions = self::groupAdditions($additions);
        $grouped_additions = array_slice($grouped_additions, 0, $limit);

        return self::buildEntries($grouped_additions);
    }

    /**
     * Return a batch of whole days of activity of the given team, from the
     * most recent to the oldest, and the date to pass as $before to get the
     * next batch (null if there are no older days).
     *
     * The entries are indexed by their day (Y-m-d).
     *
     * @param ?\DateTimeImmutable $before
     *     Only return the days before this one (at midnight).
     *
     * @return array{array<string, self[]>, ?\DateTimeImmutable}
     */
    public static function listDaysByTeam(Team $team, ?\DateTimeImmutable $before = null): array
    {
        $additions = self::listAdditions($team, $before);

        if (!$additions) {
            return [[], null];
        }

        $grouped_additions = self::groupAdditions($additions);

        $entries_by_days = [];
        foreach (self::buildEntries($grouped_additions) as $entry) {
            $entries_by_days[$entry->day][] = $entry;
        }

        $last_addition = $additions[count($additions) - 1];
        $last_day = $last_addition['day'];
        $has_older_days = $last_day !== $last_addition['oldest_day'];
        $next_before = $has_older_days ? new \DateTimeImmutable($last_day) : null;

        return [$entries_by_days, $next_before];
    }

    /**
     * Return the additions of the most recent days of the given team, from the
     * most recent to the oldest.
     *
     * The author is null if they are no longer a member of the team.
     *
     * @return list<Addition>
     */
    private static function listAdditions(Team $team, ?\DateTimeImmutable $before): array
    {
        $parameters = [
            ':owner_id' => $team->owner()->id,
            ':team_id' => $team->id,
            ':timezone' => date_default_timezone_get(),
            ':batch_size' => self::BATCH_SIZE,
        ];

        $before_clause = '';
        if ($before) {
            $before_clause = 'WHERE a.created_at < :before';
            $parameters[':before'] = $before->format(Database\Column::DATETIME_FORMAT);
        }

        // "OVER ()" calculates the oldest day among all the additions, not only
        // the ones of the batch.
        // "WITH TIES" completes the last day of the batch in order to load a
        // whole day.
        // We join on "team_memberships" in order to keep the author_id only if
        // the user is still a member of the team. It's done on the batch only, as
        // joining on all the additions is slow.
        $sql = <<<SQL
            WITH additions AS (
                SELECT
                    'link_added' AS type,
                    lc.created_at,
                    lc.user_id,
                    lc.collection_id AS target_id,
                    lc.link_id AS content_id
                FROM links_to_collections lc, collections c
                WHERE lc.collection_id = c.id
                AND c.owner_id = :owner_id
                AND c.type = 'collection'

                UNION ALL

                SELECT 'note_added', n.created_at, n.user_id, n.link_id, n.id
                FROM notes n, links l
                WHERE n.link_id = l.id
                AND l.owner_id = :owner_id

                UNION ALL

                SELECT 'collection_created', c.created_at, c.user_id, c.id, c.id
                FROM collections c
                WHERE c.owner_id = :owner_id
                AND c.type = 'collection'

                UNION ALL

                SELECT 'member_joined', tm.created_at, tm.user_id, tm.user_id, tm.user_id
                FROM team_memberships tm
                WHERE tm.team_id = :team_id
            ),

            last_days AS (
                SELECT
                    a.type,
                    a.created_at,
                    a.user_id,
                    a.target_id,
                    a.content_id,
                    to_char(a.created_at AT TIME ZONE :timezone, 'YYYY-MM-DD') AS day,
                    MIN(to_char(a.created_at AT TIME ZONE :timezone, 'YYYY-MM-DD')) OVER () AS oldest_day
                FROM additions a

                {$before_clause}

                ORDER BY day DESC
                FETCH FIRST :batch_size ROWS WITH TIES
            )

            SELECT
                ld.type,
                ld.created_at,
                ld.target_id,
                ld.content_id,
                author.user_id AS author_id,
                ld.day,
                ld.oldest_day
            FROM last_days ld

            LEFT JOIN team_memberships author
            ON author.team_id = :team_id
            AND author.user_id = ld.user_id

            ORDER BY ld.created_at DESC, ld.type, ld.target_id, ld.content_id DESC
        SQL;

        $database = Database::get();
        $statement = $database->prepare($sql);
        $statement->execute($parameters);

        /** @var list<Addition> */
        $additions = $statement->fetchAll();
        return $additions;
    }

    /**
     * Group the consecutive additions made by the same person, on the same day
     * and on the same target.
     *
     * @param list<Addition> $additions
     *
     * @return list<AdditionsGroup>
     */
    private static function groupAdditions(array $additions): array
    {
        $groups = [];
        $current_group = [];

        foreach ($additions as $addition) {
            $previous = $current_group[0] ?? null;

            $is_same_group = (
                $previous &&
                $previous['day'] === $addition['day'] &&
                $previous['type'] === $addition['type'] &&
                $previous['author_id'] === $addition['author_id'] &&
                $previous['target_id'] === $addition['target_id']
            );

            if ($current_group && !$is_same_group) {
                $groups[] = $current_group;
                $current_group = [];
            }

            $current_group[] = $addition;
        }

        if ($current_group) {
            $groups[] = $current_group;
        }

        return $groups;
    }

    /**
     * Build the entries corresponding to the groups of additions, and load
     * their authors, targets and contents.
     *
     * @param list<AdditionsGroup> $groups
     *
     * @return self[]
     */
    private static function buildEntries(array $groups): array
    {
        $user_ids = [];
        $collection_ids = [];
        $link_ids = [];
        $note_ids = [];
        $content_ids_by_groups = [];

        foreach ($groups as $index => $group) {
            $type = $group[0]['type'];
            $author_id = $group[0]['author_id'];
            $target_id = $group[0]['target_id'];

            // The additions are sorted from the most recent to the oldest.
            $content_ids = array_reverse(array_column($group, 'content_id'));
            $content_ids = array_slice($content_ids, 0, self::MAX_CONTENTS);
            $content_ids_by_groups[$index] = $content_ids;

            if ($author_id) {
                $user_ids[] = $author_id;
            }

            if ($type === 'link_added') {
                $collection_ids[] = $target_id;
                $link_ids = array_merge($link_ids, $content_ids);
            } elseif ($type === 'note_added') {
                $link_ids[] = $target_id;
                $note_ids = array_merge($note_ids, $content_ids);
            } elseif ($type === 'collection_created') {
                $collection_ids[] = $target_id;
            }
        }

        $user_ids = array_values(array_unique($user_ids));
        $collection_ids = array_values(array_unique($collection_ids));
        $link_ids = array_values(array_unique($link_ids));

        $users = $user_ids ? User::listBy(['id' => $user_ids]) : [];
        $collections = $collection_ids ? Collection::listBy(['id' => $collection_ids]) : [];
        $links = $link_ids ? Link::listBy(['id' => $link_ids]) : [];
        $notes = $note_ids ? Note::listBy(['id' => $note_ids]) : [];

        $users = array_column($users, null, 'id');
        $collections = array_column($collections, null, 'id');
        $links = array_column($links, null, 'id');
        $notes = array_column($notes, null, 'id');

        $entries = [];

        foreach ($groups as $index => $group) {
            $last_addition = $group[0];
            $type = $last_addition['type'];
            $target_id = $last_addition['target_id'];
            $author = $users[$last_addition['author_id'] ?? ''] ?? null;
            $loaded_contents = [];

            if ($type === 'link_added') {
                $target = $collections[$target_id] ?? null;
                $loaded_contents = $links;
            } elseif ($type === 'note_added') {
                $target = $links[$target_id] ?? null;
                $loaded_contents = $notes;
            } elseif ($type === 'collection_created') {
                $target = $collections[$target_id] ?? null;
            } else {
                $target = $author;
            }

            if (!$target) {
                // It has been deleted since the additions were listed.
                continue;
            }

            $contents = [];
            foreach ($content_ids_by_groups[$index] as $content_id) {
                if (isset($loaded_contents[$content_id])) {
                    $contents[] = $loaded_contents[$content_id];
                }
            }

            $entries[] = new self(
                type: $type,
                created_at: new \DateTimeImmutable($last_addition['created_at']),
                day: $last_addition['day'],
                author: $author,
                target: $target,
                contents: $contents,
                count_additions: count($group),
            );
        }

        return $entries;
    }
}
