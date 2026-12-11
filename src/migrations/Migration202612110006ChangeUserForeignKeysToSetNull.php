<?php

namespace App\migrations;

class Migration202612110006ChangeUserForeignKeysToSetNull
{
    public function migrate(): bool
    {
        $database = \Minz\Database::get();

        $this->replaceUserForeignKey('links', from: 'CASCADE', to: 'SET NULL');
        $this->replaceUserForeignKey('collections', from: 'CASCADE', to: 'SET NULL');
        $this->replaceUserForeignKey('streams', from: 'CASCADE', to: 'SET NULL');
        $this->replaceUserForeignKey('followed_collections', from: 'CASCADE', to: 'SET NULL');
        $this->replaceUserForeignKey('notes', from: 'CASCADE', to: 'SET NULL');
        $this->replaceUserForeignKey('views', from: 'CASCADE', to: 'SET NULL');

        // The views are kept when their user deletes their account: they
        // belong to the stream.
        $database->exec('ALTER TABLE views ALTER COLUMN user_id DROP NOT NULL');

        return true;
    }

    public function rollback(): bool
    {
        $this->replaceUserForeignKey('views', from: 'SET NULL', to: 'CASCADE');
        $this->replaceUserForeignKey('notes', from: 'SET NULL', to: 'CASCADE');
        $this->replaceUserForeignKey('followed_collections', from: 'SET NULL', to: 'CASCADE');
        $this->replaceUserForeignKey('streams', from: 'SET NULL', to: 'CASCADE');
        $this->replaceUserForeignKey('collections', from: 'SET NULL', to: 'CASCADE');
        $this->replaceUserForeignKey('links', from: 'SET NULL', to: 'CASCADE');

        // views.user_id stays nullable, as it would require to delete the
        // views without user.

        return true;
    }

    /**
     * Replace the foreign key on the user_id column of the given table, if
     * its ON DELETE action is still the "from" one.
     *
     * @param 'CASCADE'|'SET NULL' $from
     * @param 'CASCADE'|'SET NULL' $to
     */
    private function replaceUserForeignKey(string $table, string $from, string $to): void
    {
        $database = \Minz\Database::get();

        $name = "{$table}_user_id_fkey";

        // See the confdeltype column in https://www.postgresql.org/docs/current/catalog-pg-constraint.html
        $from_delete_type = $from === 'CASCADE' ? 'c' : 'n';

        $statement = $database->prepare(<<<'SQL'
            SELECT 1
            FROM pg_constraint
            WHERE conrelid = CAST(:table AS regclass)
            AND conname = :name
            AND confdeltype = :delete_type
        SQL);
        $statement->execute([
            ':table' => $table,
            ':name' => $name,
            ':delete_type' => $from_delete_type,
        ]);

        if ($statement->fetchColumn() === false) {
            return;
        }

        $database->exec(<<<SQL
            ALTER TABLE {$table}
                DROP CONSTRAINT {$name},
                ADD CONSTRAINT {$name}
                    FOREIGN KEY (user_id) REFERENCES users ON DELETE {$to} ON UPDATE CASCADE;
        SQL);
    }
}
