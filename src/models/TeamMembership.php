<?php

namespace App\models;

use App\utils;
use Minz\Database;

/**
 * @author  Marien Fressinaud <dev@marienfressinaud.fr>
 * @license http://www.gnu.org/licenses/agpl-3.0.en.html AGPL
 */
#[Database\Table(name: 'team_memberships')]
class TeamMembership
{
    use Database\Recordable;
    use utils\Memoizer;

    public const VALID_ROLES = ['admin', 'member'];

    #[Database\Column]
    public int $id;

    #[Database\Column]
    public \DateTimeImmutable $created_at;

    /** @var value-of<self::VALID_ROLES> */
    #[Database\Column]
    public string $role;

    #[Database\Column]
    public string $user_id;

    #[Database\Column]
    public string $team_id;

    /**
     * @param value-of<self::VALID_ROLES> $role
     */
    public function __construct(Team $team, User $user, string $role)
    {
        $this->setTeam($team);
        $this->setUser($user);
        $this->role = $role;
    }

    public function team(): Team
    {
        return $this->memoize('team', fn(): Team => Team::require($this->team_id));
    }

    public function setTeam(Team $team): void
    {
        $this->team_id = $team->id;
        $this->memoizeValue('team', $team);
    }

    public function organisation(): Organisation
    {
        return $this->team()->organisation();
    }

    public function user(): User
    {
        return $this->memoize('user', fn(): User => User::require($this->user_id));
    }

    public function setUser(User $user): void
    {
        $this->user_id = $user->id;
        $this->memoizeValue('user', $user);
    }

    /**
     * Return whether the member is an admin of the team.
     */
    public function isAdmin(): bool
    {
        return $this->role === 'admin';
    }

    /**
     * Make the member an admin of the team.
     */
    public function promoteToAdmin(): void
    {
        $this->role = 'admin';
        $this->save();
    }
}
