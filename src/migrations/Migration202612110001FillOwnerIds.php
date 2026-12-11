<?php

namespace App\migrations;

class Migration202612110001FillOwnerIds
{
    public function migrate(): bool
    {
        $database = \Minz\Database::get();

        // This index can only be created once the owner_id columns are filled
        // and the links deduplicated: by the next migrations, or by the
        // `migrations owners` command of Flus 3.0.x.
        $statement = $database->query(<<<'SQL'
            SELECT 1 WHERE to_regclass('idx_links_owner_id_url_hash') IS NOT NULL
        SQL);

        if ($statement->fetchColumn() !== false) {
            return true;
        }

        $now = \Minz\Time::now()->format(\Minz\Database\Column::DATETIME_FORMAT);

        $statement = $database->prepare(<<<'SQL'
            INSERT INTO owners (id, created_at, type, user_id)
            VALUES ('system', :created_at, 'system', NULL)
            ON CONFLICT DO NOTHING
        SQL);
        $statement->execute([
            ':created_at' => $now,
        ]);

        $statement = $database->query(<<<'SQL'
            SELECT id FROM users
            WHERE NOT EXISTS (
                SELECT 1 FROM owners WHERE owners.user_id = users.id
            )
        SQL);
        $user_ids = $statement->fetchAll(\PDO::FETCH_COLUMN);

        $statement = $database->prepare(<<<'SQL'
            INSERT INTO owners (id, created_at, type, user_id)
            VALUES (:id, :created_at, 'user', :user_id)
            ON CONFLICT DO NOTHING
        SQL);

        foreach ($user_ids as $user_id) {
            $statement->execute([
                ':id' => \Minz\Random::timebased(),
                ':created_at' => $now,
                ':user_id' => $user_id,
            ]);
        }

        // The contents having a user and still owned by the system owner get
        // the owner of their user.
        $database->exec(<<<'SQL'
            UPDATE links
            SET owner_id = owners.id
            FROM owners
            WHERE owners.user_id = links.user_id
            AND links.owner_id = 'system';

            UPDATE collections
            SET owner_id = owners.id
            FROM owners
            WHERE owners.user_id = collections.user_id
            AND collections.owner_id = 'system';

            UPDATE streams
            SET owner_id = owners.id
            FROM owners
            WHERE owners.user_id = streams.user_id
            AND streams.owner_id = 'system';

            UPDATE followed_collections
            SET owner_id = owners.id
            FROM owners
            WHERE owners.user_id = followed_collections.user_id
            AND followed_collections.owner_id = 'system';
        SQL);

        // A large number of rows changed: refresh the stats so the planner
        // chooses good plans for the next migrations.
        $database->exec('ANALYZE links, collections, streams, followed_collections');

        return true;
    }

    public function rollback(): bool
    {
        // Do nothing on purpose.
        return true;
    }
}
