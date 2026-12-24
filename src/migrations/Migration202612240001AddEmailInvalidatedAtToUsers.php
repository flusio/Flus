<?php

namespace App\migrations;

class Migration202612240001AddEmailInvalidatedAtToUsers
{
    public function migrate(): bool
    {
        $database = \Minz\Database::get();

        $database->exec(<<<'SQL'
            ALTER TABLE users ADD COLUMN email_invalidated_at TIMESTAMPTZ;
        SQL);

        return true;
    }

    public function rollback(): bool
    {
        $database = \Minz\Database::get();

        $database->exec(<<<'SQL'
            ALTER TABLE users DROP COLUMN email_invalidated_at;
        SQL);

        return true;
    }
}
