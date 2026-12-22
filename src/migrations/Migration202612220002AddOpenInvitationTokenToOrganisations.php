<?php

namespace App\migrations;

class Migration202612220002AddOpenInvitationTokenToOrganisations
{
    public function migrate(): bool
    {
        $database = \Minz\Database::get();

        $database->exec(<<<'SQL'
            ALTER TABLE organisations ADD COLUMN open_invitation_token TEXT;

            CREATE UNIQUE INDEX idx_organisations_open_invitation_token
            ON organisations(open_invitation_token)
            WHERE open_invitation_token IS NOT NULL;
        SQL);

        return true;
    }

    public function rollback(): bool
    {
        $database = \Minz\Database::get();

        $database->exec(<<<'SQL'
            ALTER TABLE organisations DROP COLUMN open_invitation_token;
        SQL);

        return true;
    }
}
