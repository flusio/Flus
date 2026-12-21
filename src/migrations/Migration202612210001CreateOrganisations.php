<?php

namespace App\migrations;

class Migration202612210001CreateOrganisations
{
    public function migrate(): bool
    {
        $database = \Minz\Database::get();

        $database->exec(<<<'SQL'
            CREATE TABLE organisations (
                id TEXT PRIMARY KEY,
                created_at TIMESTAMPTZ NOT NULL,
                name TEXT NOT NULL,
                image_filename TEXT
            );

            CREATE TABLE teams (
                id TEXT PRIMARY KEY,
                created_at TIMESTAMPTZ NOT NULL,
                type TEXT NOT NULL,
                organisation_id TEXT NOT NULL REFERENCES organisations ON DELETE CASCADE ON UPDATE CASCADE
            );

            CREATE UNIQUE INDEX idx_teams_default ON teams(organisation_id) WHERE type = 'default';

            CREATE TABLE team_memberships (
                id BIGSERIAL PRIMARY KEY,
                created_at TIMESTAMPTZ NOT NULL,
                role TEXT NOT NULL,
                user_id TEXT NOT NULL REFERENCES users ON DELETE CASCADE ON UPDATE CASCADE,
                team_id TEXT NOT NULL REFERENCES teams ON DELETE CASCADE ON UPDATE CASCADE
            );

            CREATE UNIQUE INDEX idx_team_memberships ON team_memberships(user_id, team_id);
            CREATE INDEX idx_team_memberships_team_id ON team_memberships(team_id);

            ALTER TABLE owners
                ADD COLUMN team_id TEXT REFERENCES teams ON DELETE CASCADE ON UPDATE CASCADE,
                DROP CONSTRAINT owners_check,
                ADD CONSTRAINT owners_check CHECK (
                    (type = 'user' AND user_id IS NOT NULL AND team_id IS NULL)
                    OR (type = 'team' AND team_id IS NOT NULL AND user_id IS NULL)
                    OR (type = 'system' AND user_id IS NULL AND team_id IS NULL)
                );

            CREATE UNIQUE INDEX idx_owners_team_id ON owners(team_id);
        SQL);

        return true;
    }

    public function rollback(): bool
    {
        $database = \Minz\Database::get();

        $database->exec(<<<'SQL'
            DELETE FROM owners WHERE type = 'team';

            ALTER TABLE owners
                DROP CONSTRAINT owners_check,
                DROP COLUMN team_id,
                ADD CONSTRAINT owners_check CHECK (
                    (type = 'user' AND user_id IS NOT NULL)
                    OR (type = 'system' AND user_id IS NULL)
                );

            DROP TABLE team_memberships;
            DROP TABLE teams;
            DROP TABLE organisations;
        SQL);

        return true;
    }
}
