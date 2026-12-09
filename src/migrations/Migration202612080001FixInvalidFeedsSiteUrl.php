<?php

namespace App\migrations;

class Migration202612080001FixInvalidFeedsSiteUrl
{
    public function migrate(): bool
    {
        $database = \Minz\Database::get();

        $database->exec(<<<'SQL'
            UPDATE collections
            SET feed_site_url = feed_url
            WHERE type = 'feed'
            AND feed_site_url IS NOT NULL
            AND feed_site_url NOT ILIKE 'http://%'
            AND feed_site_url NOT ILIKE 'https://%';
        SQL);

        return true;
    }

    public function rollback(): bool
    {
        // Do nothing on purpose
        return true;
    }
}
