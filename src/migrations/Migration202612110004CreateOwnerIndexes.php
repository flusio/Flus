<?php

namespace App\migrations;

class Migration202612110004CreateOwnerIndexes
{
    public function migrate(): bool
    {
        $database = \Minz\Database::get();

        $database->exec(<<<'SQL'
            CREATE UNIQUE INDEX IF NOT EXISTS idx_links_owner_id_url_hash
            ON links(owner_id, url_hash) WHERE owner_id <> 'system';

            CREATE UNIQUE INDEX IF NOT EXISTS idx_followed_collections_owner_id_collection_id
            ON followed_collections(owner_id, collection_id);

            CREATE INDEX IF NOT EXISTS idx_links_user_id
            ON links(user_id) WHERE user_id IS NOT NULL;

            CREATE INDEX IF NOT EXISTS idx_collections_owner_id
            ON collections(owner_id);

            CREATE INDEX IF NOT EXISTS idx_streams_owner_id
            ON streams(owner_id);

            CREATE INDEX IF NOT EXISTS idx_followed_collections_user_id
            ON followed_collections(user_id);

            CREATE INDEX IF NOT EXISTS idx_notes_user_id
            ON notes(user_id) WHERE user_id IS NOT NULL;
        SQL);

        return true;
    }

    public function rollback(): bool
    {
        $database = \Minz\Database::get();

        $database->exec(<<<'SQL'
            DROP INDEX IF EXISTS idx_notes_user_id;
            DROP INDEX IF EXISTS idx_followed_collections_user_id;
            DROP INDEX IF EXISTS idx_streams_owner_id;
            DROP INDEX IF EXISTS idx_collections_owner_id;
            DROP INDEX IF EXISTS idx_links_user_id;
            DROP INDEX IF EXISTS idx_followed_collections_owner_id_collection_id;
            DROP INDEX IF EXISTS idx_links_owner_id_url_hash;
        SQL);

        return true;
    }
}
