<?php

namespace App\models;

use Minz\Database;

/**
 * Keep track of the emails sent on demand of a user, in order to limit how many
 * emails a user can trigger over a period.
 *
 * @phpstan-type SentEmailType value-of<self::VALID_TYPES>
 *
 * @author  Marien Fressinaud <dev@marienfressinaud.fr>
 * @license http://www.gnu.org/licenses/agpl-3.0.en.html AGPL
 */
#[Database\Table(name: 'sent_emails')]
class SentEmail
{
    use Database\Recordable;

    public const VALID_TYPES = ['invitation', 'reset_password'];

    #[Database\Column]
    public int $id;

    #[Database\Column]
    public \DateTimeImmutable $created_at;

    /** @var SentEmailType */
    #[Database\Column]
    public string $type;

    #[Database\Column]
    public string $user_id;

    /**
     * @param SentEmailType $type
     */
    public function __construct(User $user, string $type)
    {
        $this->user_id = $user->id;
        $this->type = $type;
    }

    /**
     * Return the number of emails of the given type sent on demand of the
     * user since the given date.
     *
     * Type is ignored if sets to "any" (default).
     *
     * @param SentEmailType|'any' $type
     */
    public static function countByUserSince(User $user, \DateTimeImmutable $since, string $type = 'any'): int
    {
        $parameters = [
            ':user_id' => $user->id,
            ':since' => $since->format(Database\Column::DATETIME_FORMAT),
        ];

        $type_clause = '';
        if ($type !== 'any') {
            $type_clause = 'AND type = :type';
            $parameters[':type'] = $type;
        }

        $sql = <<<SQL
            SELECT COUNT(*)
            FROM sent_emails

            WHERE user_id = :user_id
            AND created_at >= :since
            {$type_clause}
        SQL;

        $database = Database::get();
        $statement = $database->prepare($sql);
        $statement->execute($parameters);

        return intval($statement->fetchColumn());
    }

    /**
     * Delete the sent emails created before the given date.
     */
    public static function deleteOlderThan(\DateTimeImmutable $date): bool
    {
        $sql = <<<SQL
            DELETE FROM sent_emails
            WHERE created_at < :date
        SQL;

        $database = Database::get();
        $statement = $database->prepare($sql);
        return $statement->execute([
            ':date' => $date->format(Database\Column::DATETIME_FORMAT),
        ]);
    }
}
