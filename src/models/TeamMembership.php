<?php

namespace App\models;

use Minz\Database;

/**
 * @author  Marien Fressinaud <dev@marienfressinaud.fr>
 * @license http://www.gnu.org/licenses/agpl-3.0.en.html AGPL
 */
#[Database\Table(name: 'team_memberships')]
class TeamMembership
{
    use Database\Recordable;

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
        $this->team_id = $team->id;
        $this->user_id = $user->id;
        $this->role = $role;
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
