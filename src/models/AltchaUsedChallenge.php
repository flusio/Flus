<?php

namespace App\models;

use Minz\Database;

/**
 * Keep track of the Altcha challenges that have been used, so a solution
 * cannot be submitted twice.
 *
 * @author  Marien Fressinaud <dev@marienfressinaud.fr>
 * @license http://www.gnu.org/licenses/agpl-3.0.en.html AGPL
 */
#[Database\Table(name: 'altcha_used_challenges', primary_key: 'signature')]
class AltchaUsedChallenge
{
    use Database\Recordable;

    #[Database\Column]
    public string $signature;

    #[Database\Column]
    public \DateTimeImmutable $created_at;

    #[Database\Column]
    public \DateTimeImmutable $expired_at;

    /**
     * Mark the challenge with the given signature as used.
     *
     * Return false if the challenge has already been used. The insertion is
     * atomic, so only one of two concurrent requests can use the challenge.
     */
    public static function markAsUsed(string $signature, \DateTimeImmutable $expired_at): bool
    {
        $sql = <<<SQL
            INSERT INTO altcha_used_challenges (signature, created_at, expired_at)
            VALUES (:signature, :created_at, :expired_at)
            ON CONFLICT DO NOTHING
        SQL;

        $database = Database::get();
        $statement = $database->prepare($sql);
        $statement->execute([
            ':signature' => $signature,
            ':created_at' => \Minz\Time::now()->format(Database\Column::DATETIME_FORMAT),
            ':expired_at' => $expired_at->format(Database\Column::DATETIME_FORMAT),
        ]);

        return $statement->rowCount() === 1;
    }

    /**
     * Delete the used challenges that have expired.
     */
    public static function deleteExpired(): bool
    {
        $sql = <<<SQL
            DELETE FROM altcha_used_challenges
            WHERE expired_at <= :now
        SQL;

        $database = Database::get();
        $statement = $database->prepare($sql);
        return $statement->execute([
            ':now' => \Minz\Time::now()->format(Database\Column::DATETIME_FORMAT),
        ]);
    }
}
