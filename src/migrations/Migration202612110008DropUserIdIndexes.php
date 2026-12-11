<?php

namespace App\migrations;

class Migration202612110008DropUserIdIndexes
{
    public function migrate(): bool
    {
        $database = \Minz\Database::get();

        $database->exec(<<<'SQL'
            DROP INDEX IF EXISTS idx_links_user_id_url_hash;
            DROP INDEX IF EXISTS idx_followed_collections;
        SQL);

        return true;
    }

    public function rollback(): bool
    {
        $database = \Minz\Database::get();

        $database->exec(<<<'SQL'
            CREATE UNIQUE INDEX IF NOT EXISTS idx_followed_collections
            ON followed_collections(user_id, collection_id);

            CREATE INDEX IF NOT EXISTS idx_links_user_id_url_hash
            ON links USING btree(user_id, url_hash);
        SQL);

        return true;
    }
}
