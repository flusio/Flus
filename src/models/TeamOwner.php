<?php

namespace App\models;

use App\utils;
use Minz\Database;

/**
 * The owner corresponding to a team.
 *
 * @author  Marien Fressinaud <dev@marienfressinaud.fr>
 * @license http://www.gnu.org/licenses/agpl-3.0.en.html AGPL
 */
class TeamOwner extends Owner
{
    #[Database\Column]
    public string $team_id;

    public function __construct(Team $team)
    {
        $this->id = \Minz\Random::timebased();
        $this->type = 'team';
        $this->setTeam($team);
    }

    /**
     * Return the team corresponding to the owner.
     */
    public function team(): Team
    {
        return $this->memoize('team', fn(): Team => Team::require($this->team_id));
    }

    public function name(): string
    {
        return $this->team()->organisation()->name;
    }

    public function locale(): string
    {
        return utils\Locale::DEFAULT_LOCALE;
    }

    /**
     * Set the team corresponding to the owner.
     */
    public function setTeam(Team $team): void
    {
        $this->team_id = $team->id;
        $this->memoizeValue('team', $team);
    }

    /**
     * Return the owner of the given team and create it if it doesn't exist yet.
     *
     * You should never call it directly: use the `Team::owner()` method instead.
     */
    public static function findOrCreateFor(Team $team): self
    {
        $owner = self::findOrInsert(['team_id' => $team->id], new self($team));
        $owner->setTeam($team);

        return $owner;
    }

    /**
     * Return the owners of the teams the given user is a member of.
     *
     * @return self[]
     */
    public static function listByMember(User $user): array
    {
        $sql = <<<SQL
            SELECT o.*
            FROM owners o, team_memberships tm

            WHERE o.team_id = tm.team_id
            AND tm.user_id = :user_id
        SQL;

        $database = Database::get();
        $statement = $database->prepare($sql);
        $statement->execute([
            ':user_id' => $user->id,
        ]);

        return self::fromDatabaseRows($statement->fetchAll());
    }
}
