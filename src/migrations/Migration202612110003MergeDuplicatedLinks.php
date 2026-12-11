<?php

namespace App\migrations;

use App\models;

class Migration202612110003MergeDuplicatedLinks
{
    public function migrate(): bool
    {
        $database = \Minz\Database::get();

        // This index can only be created once the owner_id columns are filled
        // and the links deduplicated: by this migration, or by the
        // `migrations owners` command of Flus 3.0.x.
        $statement = $database->query(<<<'SQL'
            SELECT 1 WHERE to_regclass('idx_links_owner_id_url_hash') IS NOT NULL
        SQL);

        if ($statement->fetchColumn() !== false) {
            return true;
        }

        $duplicates_ids_clause = <<<'SQL'
            SELECT id FROM links
            WHERE owner_id = :owner_id
            AND url_hash = :url_hash
            AND id <> :kept_id
        SQL;

        // Move the duplicates to the collections of the kept link. In a same
        // collection, the oldest date is kept. The duplicates have the same
        // owner, so their rows have the same user_id.
        $move_collections_statement = $database->prepare(<<<SQL
            INSERT INTO links_to_collections (created_at, link_id, collection_id, user_id)
            SELECT MIN(created_at), :kept_id, collection_id, MIN(user_id)
            FROM links_to_collections
            WHERE link_id IN ({$duplicates_ids_clause})
            GROUP BY collection_id
            ON CONFLICT (link_id, collection_id) DO UPDATE
            SET created_at = LEAST(links_to_collections.created_at, EXCLUDED.created_at)
        SQL);

        $move_notes_statement = $database->prepare(<<<SQL
            UPDATE notes
            SET link_id = :kept_id
            WHERE link_id IN ({$duplicates_ids_clause})
        SQL);

        $move_mastodon_statuses_statement = $database->prepare(<<<SQL
            UPDATE mastodon_statuses
            SET link_id = :kept_id
            WHERE link_id IN ({$duplicates_ids_clause})
        SQL);

        // Don't expose a link that the user marked once as hidden.
        $hide_kept_link_statement = $database->prepare(<<<SQL
            UPDATE links
            SET is_hidden = true
            WHERE id = :kept_id
            AND EXISTS (
                SELECT 1 FROM links
                WHERE id IN ({$duplicates_ids_clause})
                AND is_hidden
            )
        SQL);

        $delete_duplicates_statement = $database->prepare(<<<SQL
            DELETE FROM links
            WHERE id IN ({$duplicates_ids_clause})
        SQL);

        // List the groups of duplicates, with the id of the oldest link of
        // each group.
        $statement = $database->query(<<<'SQL'
            SELECT owner_id, url_hash, (ARRAY_AGG(id ORDER BY created_at, id))[1] AS kept_id
            FROM links
            WHERE owner_id <> 'system'
            GROUP BY owner_id, url_hash
            HAVING COUNT(*) > 1
        SQL);

        /** @var list<array{owner_id: string, url_hash: string, kept_id: string}> $duplicate_groups */
        $duplicate_groups = $statement->fetchAll();

        foreach ($duplicate_groups as $duplicate_group) {
            $parameters = [
                ':owner_id' => $duplicate_group['owner_id'],
                ':url_hash' => $duplicate_group['url_hash'],
                ':kept_id' => $duplicate_group['kept_id'],
            ];

            $move_collections_statement->execute($parameters);
            $move_notes_statement->execute($parameters);
            $move_mastodon_statuses_statement->execute($parameters);
            $hide_kept_link_statement->execute($parameters);
            $delete_duplicates_statement->execute($parameters);

            // The tags of the kept link are computed from its notes.
            models\Link::require($duplicate_group['kept_id'])->refreshTags();
        }

        return true;
    }

    public function rollback(): bool
    {
        // Do nothing on purpose.
        return true;
    }
}
