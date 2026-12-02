<?php

namespace App\migrations;

class Migration202611280001CreateInvitations
{
    public function migrate(): bool
    {
        $database = \Minz\Database::get();

        $database->exec(<<<'SQL'
            CREATE TABLE invitations (
                id BIGSERIAL PRIMARY KEY,
                created_at TIMESTAMPTZ NOT NULL,
                token TEXT NOT NULL REFERENCES tokens ON DELETE CASCADE ON UPDATE CASCADE,
                email TEXT NOT NULL,
                user_id TEXT NOT NULL REFERENCES users ON DELETE CASCADE ON UPDATE CASCADE,
                collection_id TEXT REFERENCES collections ON DELETE CASCADE ON UPDATE CASCADE,
                stream_id TEXT REFERENCES streams ON DELETE CASCADE ON UPDATE CASCADE,

                CONSTRAINT invitations_resource_check CHECK ((collection_id IS NULL) <> (stream_id IS NULL))
            );

            CREATE UNIQUE INDEX idx_invitations_token ON invitations(token);
            CREATE INDEX idx_invitations_email ON invitations(email);
            CREATE INDEX idx_invitations_user_id ON invitations(user_id);
            CREATE INDEX idx_invitations_collection_id ON invitations(collection_id) WHERE collection_id IS NOT NULL;
            CREATE INDEX idx_invitations_stream_id ON invitations(stream_id) WHERE stream_id IS NOT NULL;
        SQL);

        return true;
    }

    public function rollback(): bool
    {
        $database = \Minz\Database::get();

        $database->exec(<<<'SQL'
            DROP TABLE invitations;
        SQL);

        return true;
    }
}
