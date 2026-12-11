<?php

namespace App\migrations;

class Migration202612110005AddOwnerConstraints
{
    public function migrate(): bool
    {
        $database = \Minz\Database::get();

        // Check only one constraint: if it exists, it means the command
        // `migrations owners` was run. We consider it was run until its end,
        // then that all the other constraints exist.
        $statement = $database->query(<<<'SQL'
            SELECT 1
            FROM pg_constraint
            WHERE conname = 'followed_collections_owner_id_system_check'
        SQL);

        if ($statement->fetchColumn() !== false) {
            return true;
        }

        $database->exec(<<<'SQL'
            ALTER TABLE links
                ALTER COLUMN owner_id SET NOT NULL,
                ADD CONSTRAINT links_owner_id_fkey
                    FOREIGN KEY (owner_id) REFERENCES owners ON DELETE CASCADE ON UPDATE CASCADE,
                ADD CONSTRAINT links_owner_id_system_check
                    CHECK (owner_id <> 'system' OR user_id IS NULL);

            ALTER TABLE collections
                ALTER COLUMN owner_id SET NOT NULL,
                ADD CONSTRAINT collections_owner_id_fkey
                    FOREIGN KEY (owner_id) REFERENCES owners ON DELETE CASCADE ON UPDATE CASCADE,
                ADD CONSTRAINT collections_owner_id_system_check
                    CHECK (owner_id <> 'system' OR user_id IS NULL);

            ALTER TABLE streams
                ALTER COLUMN owner_id SET NOT NULL,
                ADD CONSTRAINT streams_owner_id_fkey
                    FOREIGN KEY (owner_id) REFERENCES owners ON DELETE CASCADE ON UPDATE CASCADE,
                ADD CONSTRAINT streams_owner_id_system_check
                    CHECK (owner_id <> 'system');

            ALTER TABLE followed_collections
                ALTER COLUMN owner_id SET NOT NULL,
                ADD CONSTRAINT followed_collections_owner_id_fkey
                    FOREIGN KEY (owner_id) REFERENCES owners ON DELETE CASCADE ON UPDATE CASCADE,
                ADD CONSTRAINT followed_collections_owner_id_system_check
                    CHECK (owner_id <> 'system');
        SQL);

        return true;
    }

    public function rollback(): bool
    {
        $database = \Minz\Database::get();

        $database->exec(<<<'SQL'
            ALTER TABLE followed_collections
                DROP CONSTRAINT followed_collections_owner_id_system_check,
                DROP CONSTRAINT followed_collections_owner_id_fkey,
                ALTER COLUMN owner_id DROP NOT NULL;

            ALTER TABLE streams
                DROP CONSTRAINT streams_owner_id_system_check,
                DROP CONSTRAINT streams_owner_id_fkey,
                ALTER COLUMN owner_id DROP NOT NULL;

            ALTER TABLE collections
                DROP CONSTRAINT collections_owner_id_system_check,
                DROP CONSTRAINT collections_owner_id_fkey,
                ALTER COLUMN owner_id DROP NOT NULL;

            ALTER TABLE links
                DROP CONSTRAINT links_owner_id_system_check,
                DROP CONSTRAINT links_owner_id_fkey,
                ALTER COLUMN owner_id DROP NOT NULL;
        SQL);

        return true;
    }
}
