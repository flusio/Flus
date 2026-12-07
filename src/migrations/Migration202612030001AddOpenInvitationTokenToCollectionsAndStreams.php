<?php

namespace App\migrations;

class Migration202612030001AddOpenInvitationTokenToCollectionsAndStreams
{
    public function migrate(): bool
    {
        $database = \Minz\Database::get();

        $database->exec(<<<'SQL'
            ALTER TABLE collections ADD COLUMN open_invitation_token TEXT;
            ALTER TABLE streams ADD COLUMN open_invitation_token TEXT;

            CREATE UNIQUE INDEX idx_collections_open_invitation_token
            ON collections(open_invitation_token)
            WHERE open_invitation_token IS NOT NULL;

            CREATE UNIQUE INDEX idx_streams_open_invitation_token
            ON streams(open_invitation_token)
            WHERE open_invitation_token IS NOT NULL;
        SQL);

        return true;
    }

    public function rollback(): bool
    {
        $database = \Minz\Database::get();

        $database->exec(<<<'SQL'
            ALTER TABLE collections DROP COLUMN open_invitation_token;
            ALTER TABLE streams DROP COLUMN open_invitation_token;
        SQL);

        return true;
    }
}
