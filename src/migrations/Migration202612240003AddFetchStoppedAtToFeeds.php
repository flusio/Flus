<?php

namespace App\migrations;

class Migration202612240003AddFetchStoppedAtToFeeds
{
    public function migrate(): bool
    {
        $database = \Minz\Database::get();

        $database->exec(<<<'SQL'
            ALTER TABLE collections ADD COLUMN feed_fetched_stopped_at TIMESTAMPTZ;

            DROP INDEX idx_collections_feed_fetched_next_at;
            CREATE INDEX idx_collections_feed_fetched_next_at ON collections(feed_fetched_next_at)
            WHERE feed_fetched_stopped_at IS NULL;
        SQL);

        return true;
    }

    public function rollback(): bool
    {
        $database = \Minz\Database::get();

        $database->exec(<<<'SQL'
            DROP INDEX idx_collections_feed_fetched_next_at;
            CREATE INDEX idx_collections_feed_fetched_next_at ON collections(feed_fetched_next_at);

            ALTER TABLE collections DROP COLUMN feed_fetched_stopped_at;
        SQL);

        return true;
    }
}
