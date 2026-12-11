<?php

namespace App\models\database;

use Minz\Database;

/**
 * @phpstan-import-type DatabaseCriteria from Database\Recordable
 *
 * @author Marien Fressinaud <dev@marienfressinaud.fr>
 * @license http://www.gnu.org/licenses/agpl-3.0.en.html AGPL
 */
trait FindOrInsert
{
    /**
     * Return the model matching the criteria, or insert the given one if
     * it doesn't exist yet.
     *
     * The model is inserted with "ON CONFLICT DO NOTHING", so concurrent
     * requests cannot insert it twice. The criteria must correspond to a
     * unique index of the table.
     *
     * @param DatabaseCriteria $criteria
     */
    protected static function findOrInsert(array $criteria, self $new_model): static
    {
        $model = static::findBy($criteria);

        if ($model) {
            return $model;
        }

        // The model is not inserted with save(), so we must set created_at
        // ourselves.
        $new_model->created_at = \Minz\Time::now();

        $values = $new_model->toDbValues();
        $columns = array_keys($values);

        $table_name = static::tableName();
        $columns_clause = implode(', ', $columns);
        $values_placeholders = array_map(fn(string $column): string => ":{$column}", $columns);
        $values_clause = implode(', ', $values_placeholders);

        $sql = <<<SQL
            INSERT INTO {$table_name} ({$columns_clause})
            VALUES ({$values_clause})
            ON CONFLICT DO NOTHING
            RETURNING *
        SQL;

        $database = \Minz\Database::get();
        $statement = $database->prepare($sql);
        $statement->execute($values);

        $row = $statement->fetch();

        if (is_array($row)) {
            return static::fromDatabaseRow($row);
        }

        // A concurrent request inserted the model in the meantime.
        return static::requireBy($criteria);
    }
}
