<?php

namespace App\models;

use App\auth;
use App\utils;
use Minz\Database;

/**
 * A list of links curated by a user.
 *
 * @author  Marien Fressinaud <dev@marienfressinaud.fr>
 * @license http://www.gnu.org/licenses/agpl-3.0.en.html AGPL
 */
class Collection extends Source
{
    use invitations\HasOpenInvitation;
    use link_lists\CreatedByUser;
    use link_lists\Discoverable;
    use link_lists\Shareable;

    #[Database\Column]
    public ?string $group_id = null;

    public static function init(
        User $user,
        string $name = '',
        string $description = '',
        bool $is_public = false,
    ): self {
        $collection = new self();

        $collection->type = 'collection';
        $collection->name = trim($name);
        $collection->description = trim($description);
        $collection->is_public = $is_public;
        $collection->setUser($user);
        $collection->setOwner($user->owner());

        return $collection;
    }

    /**
     * Return the URL of the feed to subscribe to the collection.
     *
     * It corresponds to the "source feed" route. $direct indicates if the
     * links of the generated feed should point directly to the external
     * websites.
     */
    public function feedUrl(bool $direct = false): string
    {
        $parameters = ['id' => $this->id];

        if ($direct) {
            $parameters['direct'] = 'true';
        }

        return \Minz\Url::absoluteFor('source feed', $parameters);
    }

    /**
     * Return the description as HTML (from Markdown).
     */
    public function descriptionAsHtml(): string
    {
        // The tags link to the profile of the context user only if the
        // collection is owned by a user (a team doesn't have profile page yet).
        $context_user = $this->owner() instanceof UserOwner ? $this->user() : null;

        $markdown = new utils\MiniMarkdown($context_user);
        return $markdown->text($this->description);
    }

    /**
     * Return the group if any.
     */
    public function group(): ?Group
    {
        if (!$this->group_id) {
            return null;
        }

        return Group::require($this->group_id);
    }

    /**
     * @return array<string, mixed>
     */
    public function toJson(User $context_user): array
    {
        $group = $context_user->isOwningCollection($this, 'user') ? $this->group() : null;

        return [
            'id' => $this->id,
            'name' => $this->nameByUser($context_user),
            'description' => $this->description,
            'group' => $group?->name,
            'is_public' => $this->is_public,
            'is_followed' => $context_user->isFollowing($this),
            'publication_frequency_per_year' => $this->publication_frequency_per_year,
        ];
    }

    /**
     * Return a link from this collection with the given URL and not owned by
     * the given user.
     */
    public function linkNotOwnedByUrl(User $user, string $url_hash): ?Link
    {
        return Link::findNotOwnedByCollectionAndUrl(
            $user,
            $this,
            $url_hash,
        );
    }

    /**
     * Return the list of collections attached to the given link.
     *
     * @see self::listByLinks
     *
     * @param array{
     *     context_user?: ?User,
     * } $options
     *
     * @return self[]
     */
    public static function listByLink(Link $link, array $options = []): array
    {
        return self::listByLinks([$link], $options)[$link->id] ?? [];
    }

    /**
     * Return the list of collections attached to the given links, indexed by
     * the link ids.
     *
     * The links without any collection are absent from the returned array. A
     * collection attached to several links is represented by a single object,
     * shared by these links.
     *
     * If the context_user option is given, only the collections that the
     * context user can view are returned, or only the public ones if the
     * context user is null. Otherwise, all the collections are returned.
     *
     * @param Link[] $links
     * @param array{
     *     context_user?: ?User,
     * } $options
     * @param positive-int $chunk_size
     *
     * @return array<string, self[]>
     */
    public static function listByLinks(array $links, array $options = [], int $chunk_size = 1000): array
    {
        $link_ids = array_column($links, 'id');
        $link_ids = array_unique($link_ids);
        $link_ids = array_values($link_ids);

        $visibility_clause = '';
        $visibility_parameters = [];
        if (array_key_exists('context_user', $options)) {
            [$visibility_clause, $visibility_parameters] = auth\LinkListsAccess::viewQuery(
                $options['context_user'],
                alias: 'c',
            );
            $visibility_clause = "AND {$visibility_clause}";
        }

        $collections_by_ids = [];
        $collections_by_link_ids = [];

        foreach (array_chunk($link_ids, $chunk_size) as $chunk_link_ids) {
            $parameters = $visibility_parameters;
            $ids_placeholders = [];

            foreach ($chunk_link_ids as $index => $link_id) {
                $placeholder = ":link_id_{$index}";
                $ids_placeholders[] = $placeholder;
                $parameters[$placeholder] = $link_id;
            }

            $ids_where_statement = implode(', ', $ids_placeholders);

            $sql = <<<SQL
                SELECT lc.link_id, c.*
                FROM collections c, links_to_collections lc

                WHERE lc.collection_id = c.id
                AND lc.link_id IN ({$ids_where_statement})
                AND c.type = 'collection'
                {$visibility_clause}
            SQL;

            $database = Database::get();
            $statement = $database->prepare($sql);
            $statement->execute($parameters);

            foreach ($statement->fetchAll() as $row) {
                // link_id is not a column of Collection: it must be removed
                // from the row before the model is built from it.
                $link_id = strval($row['link_id']);
                unset($row['link_id']);

                $collection_id = strval($row['id']);
                $collection = $collections_by_ids[$collection_id] ?? self::fromDatabaseRow($row);
                $collections_by_ids[$collection_id] = $collection;

                $collections_by_link_ids[$link_id][] = $collection;
            }
        }

        return $collections_by_link_ids;
    }

    /**
     * Return the collections of the given user.
     *
     * @param array{
     *     'private'?: bool,
     *     'with_visible_links'?: bool,
     * } $options
     *
     * Description of the options:
     *
     * - private (default to true), indicates if private collections must be
     *   included.
     * - with_visible_links (default to false), indicates if only the
     *   collections containing at least one visible (i.e. not hidden) link
     *   must be returned.
     *
     * @return self[]
     */
    public static function listByUser(User $user, array $options = []): array
    {
        $default_options = [
            'private' => true,
            'with_visible_links' => false,
        ];
        $options = array_merge($default_options, $options);

        $private_clause = '';
        if (!$options['private']) {
            $private_clause = 'AND c.is_public = true';
        }

        $with_visible_links_clause = '';
        if ($options['with_visible_links']) {
            $with_visible_links_clause = <<<SQL
                AND EXISTS (
                    SELECT 1
                    FROM links_to_collections lc, links l

                    WHERE lc.collection_id = c.id
                    AND lc.link_id = l.id
                    AND l.is_hidden = false
                )
            SQL;
        }

        $sql = <<<SQL
            SELECT c.*
            FROM collections c

            WHERE c.owner_id = :owner_id
            AND c.type = 'collection'

            {$private_clause}

            {$with_visible_links_clause}
        SQL;

        $owner = $user->owner();

        $database = Database::get();
        $statement = $database->prepare($sql);
        $statement->execute([
            ':owner_id' => $owner->id,
        ]);

        $collections = self::fromDatabaseRows($statement->fetchAll());

        foreach ($collections as $collection) {
            $collection->setOwner($owner);
        }

        return $collections;
    }

    /**
     * Return whether the link is in a collection owned by the given user or not.
     */
    public static function existsForUserAndLink(User $user, Link $link): bool
    {
        $sql = <<<'SQL'
            SELECT EXISTS (
                SELECT 1
                FROM collections c, links_to_collections lc

                WHERE c.id = lc.collection_id
                AND c.owner_id = :owner_id
                AND lc.link_id = :link_id
                AND c.type = 'collection'
            )
        SQL;

        $database = Database::get();
        $statement = $database->prepare($sql);
        $statement->execute([
            ':owner_id' => $user->owner()->id,
            ':link_id' => $link->id,
        ]);
        return (bool) $statement->fetchColumn();
    }

    /**
     * Return the number of public collections.
     */
    public static function countPublic(): int
    {
        return self::countBy([
            'is_public' => true,
        ]);
    }
}
