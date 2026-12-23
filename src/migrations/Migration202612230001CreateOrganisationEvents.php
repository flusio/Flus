<?php

namespace App\migrations;

class Migration202612230001CreateOrganisationEvents
{
    public function migrate(): bool
    {
        $database = \Minz\Database::get();

        $database->exec(<<<'SQL'
            CREATE TABLE organisation_events (
                id BIGSERIAL PRIMARY KEY,
                created_at TIMESTAMPTZ NOT NULL,
                type TEXT NOT NULL,

                organisation_id TEXT NOT NULL,
                organisation_name TEXT NOT NULL,

                actor_type TEXT NOT NULL,
                actor_user_id TEXT REFERENCES users ON DELETE SET NULL ON UPDATE CASCADE,
                actor_label TEXT,
                actor_erase_at TIMESTAMPTZ,

                target_type TEXT,
                target_user_id TEXT REFERENCES users ON DELETE SET NULL ON UPDATE CASCADE,
                target_label TEXT,
                target_erase_at TIMESTAMPTZ,

                invitation_id BIGINT,
                metadata JSONB NOT NULL DEFAULT '{}'
            );

            CREATE INDEX idx_organisation_events_organisation_id_created_at
            ON organisation_events(organisation_id, created_at);

            CREATE INDEX idx_organisation_events_created_at
            ON organisation_events(created_at);

            CREATE INDEX idx_organisation_events_actor_user_id
            ON organisation_events(actor_user_id)
            WHERE actor_user_id IS NOT NULL;

            CREATE INDEX idx_organisation_events_target_user_id
            ON organisation_events(target_user_id)
            WHERE target_user_id IS NOT NULL;

            CREATE INDEX idx_organisation_events_invitation_id
            ON organisation_events(invitation_id)
            WHERE invitation_id IS NOT NULL;

            CREATE INDEX idx_organisation_events_actor_erase_at
            ON organisation_events(actor_erase_at)
            WHERE actor_erase_at IS NOT NULL;

            CREATE INDEX idx_organisation_events_target_erase_at
            ON organisation_events(target_erase_at)
            WHERE target_erase_at IS NOT NULL;

            CREATE INDEX idx_organisation_events_organisation_deleted
            ON organisation_events(created_at)
            WHERE type = 'organisation_deleted';
        SQL);

        return true;
    }

    public function rollback(): bool
    {
        $database = \Minz\Database::get();

        $database->exec(<<<'SQL'
            DROP TABLE organisation_events;
        SQL);

        return true;
    }
}
