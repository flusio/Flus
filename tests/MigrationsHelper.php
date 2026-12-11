<?php

namespace tests;

/**
 * Allow to test a migration.
 *
 * @author  Marien Fressinaud <dev@marienfressinaud.fr>
 * @license http://www.gnu.org/licenses/agpl-3.0.en.html AGPL
 */
trait MigrationsHelper
{
    #[\PHPUnit\Framework\Attributes\AfterClass]
    public static function recreateDatabase(): void
    {
        \Minz\Database::reset();
        $schema = @file_get_contents(\App\Configuration::$schema_path);
        assert($schema !== false);
        $database = \Minz\Database::get();
        $database->exec($schema);
    }

    /**
     * Reset the database, then apply the migrations which precede the given one.
     *
     * @param class-string $migration_class
     */
    protected function migrateUntil(string $migration_class): void
    {
        \Minz\Database::reset();

        $migrations_path = \App\Configuration::$app_path . '/src/migrations';
        $all_migrations_migrator = new \Minz\Migration\Migrator($migrations_path);
        $migrator = new \Minz\Migration\Migrator();
        $last_version = new \ReflectionClass($migration_class)->getShortName();

        foreach ($all_migrations_migrator->migrations() as $version => $callbacks) {
            if ($version === $last_version) {
                break;
            }

            $migrator->addMigration($version, $callbacks['migration'], $callbacks['rollback']);
        }

        $results = $migrator->migrate();

        foreach ($results as $version => $result) {
            if (is_string($result)) {
                $this->fail("{$version} failed: {$result}");
            } else {
                $this->assertTrue($result, "{$version} failed.");
            }
        }
    }
}
