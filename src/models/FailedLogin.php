<?php

namespace App\models;

use Minz\Database;

/**
 * Keep track of the logins failed because of a wrong password, in order to
 * limit how many passwords can be tried on an account over a period.
 *
 * @author  Marien Fressinaud <dev@marienfressinaud.fr>
 * @license http://www.gnu.org/licenses/agpl-3.0.en.html AGPL
 */
#[Database\Table(name: 'failed_logins')]
class FailedLogin
{
    use Database\Recordable;

    public const MAX_PER_PERIOD = 10;

    public const PERIOD_IN_MINUTES = 15;

    #[Database\Column]
    public int $id;

    #[Database\Column]
    public \DateTimeImmutable $created_at;

    #[Database\Column]
    public string $user_id;

    public function __construct(User $user)
    {
        $this->user_id = $user->id;
    }

    /**
     * Return whether too many logins of the user failed recently.
     */
    public static function isLimitReached(User $user): bool
    {
        $sql = <<<SQL
            SELECT COUNT(*)
            FROM failed_logins

            WHERE user_id = :user_id
            AND created_at >= :since
        SQL;

        $since = \Minz\Time::ago(self::PERIOD_IN_MINUTES, 'minutes');

        $database = Database::get();
        $statement = $database->prepare($sql);
        $statement->execute([
            ':user_id' => $user->id,
            ':since' => $since->format(Database\Column::DATETIME_FORMAT),
        ]);

        return intval($statement->fetchColumn()) >= self::MAX_PER_PERIOD;
    }

    /**
     * Delete the failed logins created before the given date.
     */
    public static function deleteOlderThan(\DateTimeImmutable $date): bool
    {
        $sql = <<<SQL
            DELETE FROM failed_logins
            WHERE created_at < :date
        SQL;

        $database = Database::get();
        $statement = $database->prepare($sql);
        return $statement->execute([
            ':date' => $date->format(Database\Column::DATETIME_FORMAT),
        ]);
    }
}
