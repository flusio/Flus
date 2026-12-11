<?php

namespace App\migrations;

class Migration202612110007MergeDuplicatedJournals
{
    public function migrate(): bool
    {
        $database = \Minz\Database::get();

        // List the journals to merge, with the id of the oldest journal of
        // their owner, which is kept.
        $duplicated_journals_clause = <<<'SQL'
            SELECT journals.id, kept_journals.id AS kept_id
            FROM collections AS journals
            JOIN (
                SELECT DISTINCT ON (owner_id) owner_id, id
                FROM collections
                WHERE type = 'journal'
                ORDER BY owner_id, created_at, id
            ) AS kept_journals
            ON kept_journals.owner_id = journals.owner_id
            WHERE journals.type = 'journal'
            AND journals.id <> kept_journals.id
        SQL;

        // Move the links to the kept journals. For a same link, the oldest
        // date is kept.
        $database->exec(<<<SQL
            INSERT INTO links_to_collections (created_at, link_id, collection_id, user_id)

            SELECT MIN(lc.created_at), lc.link_id, duplicated_journals.kept_id, MIN(lc.user_id)
            FROM links_to_collections AS lc

            JOIN ({$duplicated_journals_clause}) AS duplicated_journals
            ON duplicated_journals.id = lc.collection_id

            GROUP BY lc.link_id, duplicated_journals.kept_id

            ON CONFLICT (link_id, collection_id) DO UPDATE
            SET created_at = LEAST(links_to_collections.created_at, EXCLUDED.created_at);
        SQL);

        $database->exec(<<<SQL
            DELETE FROM collections
            WHERE id IN (
                SELECT id FROM ({$duplicated_journals_clause}) AS duplicated_journals
            );
        SQL);

        $database->exec(<<<'SQL'
            CREATE UNIQUE INDEX idx_collections_owner_id_journal
            ON collections(owner_id) WHERE type = 'journal';
        SQL);

        return true;
    }

    public function rollback(): bool
    {
        $database = \Minz\Database::get();

        $database->exec(<<<'SQL'
            DROP INDEX idx_collections_owner_id_journal;
        SQL);

        return true;
    }
}
