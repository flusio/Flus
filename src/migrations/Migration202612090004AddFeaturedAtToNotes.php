<?php

namespace App\migrations;

class Migration202612090004AddFeaturedAtToNotes
{
    public function migrate(): bool
    {
        $database = \Minz\Database::get();

        // The first note of each link is featured by default.
        $database->exec(<<<'SQL'
            ALTER TABLE notes ADD COLUMN featured_at TIMESTAMPTZ;

            UPDATE notes
            SET featured_at = notes.created_at
            FROM (
                SELECT DISTINCT ON (link_id) id
                FROM notes
                ORDER BY link_id, created_at, id
            ) AS first_notes
            WHERE notes.id = first_notes.id;
        SQL);

        return true;
    }

    public function rollback(): bool
    {
        $database = \Minz\Database::get();

        $database->exec(<<<'SQL'
            ALTER TABLE notes DROP COLUMN featured_at;
        SQL);

        return true;
    }
}
