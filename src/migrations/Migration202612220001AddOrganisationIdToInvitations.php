<?php

namespace App\migrations;

class Migration202612220001AddOrganisationIdToInvitations
{
    public function migrate(): bool
    {
        $database = \Minz\Database::get();

        $database->exec(<<<'SQL'
            ALTER TABLE invitations
            ADD COLUMN organisation_id TEXT REFERENCES organisations ON DELETE CASCADE ON UPDATE CASCADE;

            ALTER TABLE invitations
            DROP CONSTRAINT invitations_resource_check;

            ALTER TABLE invitations
            ADD CONSTRAINT invitations_resource_check
            CHECK (num_nonnulls(collection_id, stream_id, organisation_id) = 1);

            CREATE INDEX idx_invitations_organisation_id
            ON invitations(organisation_id)
            WHERE organisation_id IS NOT NULL;
        SQL);

        return true;
    }

    public function rollback(): bool
    {
        $database = \Minz\Database::get();

        $database->exec(<<<'SQL'
            DROP INDEX idx_invitations_organisation_id;

            DELETE FROM invitations WHERE organisation_id IS NOT NULL;

            ALTER TABLE invitations
            DROP CONSTRAINT invitations_resource_check;

            ALTER TABLE invitations
            DROP COLUMN organisation_id;

            ALTER TABLE invitations
            ADD CONSTRAINT invitations_resource_check
            CHECK ((collection_id IS NULL) <> (stream_id IS NULL));
        SQL);

        return true;
    }
}
