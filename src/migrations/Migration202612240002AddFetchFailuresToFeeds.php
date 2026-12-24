<?php

namespace App\migrations;

class Migration202612240002AddFetchFailuresToFeeds
{
    public function migrate(): bool
    {
        $database = \Minz\Database::get();

        $database->exec(<<<'SQL'
            ALTER TABLE collections
            ADD COLUMN feed_fetched_failures_count INTEGER NOT NULL DEFAULT 0,
            ADD COLUMN feed_fetched_failing_since TIMESTAMPTZ;
        SQL);

        return true;
    }

    public function rollback(): bool
    {
        $database = \Minz\Database::get();

        $database->exec(<<<'SQL'
            ALTER TABLE collections
            DROP COLUMN feed_fetched_failures_count,
            DROP COLUMN feed_fetched_failing_since;
        SQL);

        return true;
    }
}
