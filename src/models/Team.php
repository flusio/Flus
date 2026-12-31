<?php

namespace App\models;

use App\utils;
use Minz\Database;

/**
 * A group of members of an organisation.
 *
 * Each organisation has a "default" team, created with it, which gathers all
 * its members.
 *
 * @author  Marien Fressinaud <dev@marienfressinaud.fr>
 * @license http://www.gnu.org/licenses/agpl-3.0.en.html AGPL
 */
#[Database\Table(name: 'teams')]
class Team
{
    use Database\Recordable;
    use Database\Resource;
    use utils\Memoizer;

    public const VALID_TYPES = ['default'];

    #[Database\Column]
    public string $id;

    #[Database\Column]
    public \DateTimeImmutable $created_at;

    /** @var value-of<self::VALID_TYPES> */
    #[Database\Column]
    public string $type;

    #[Database\Column]
    public string $organisation_id;

    public function __construct(Organisation $organisation)
    {
        $this->id = \Minz\Random::timebased();
        $this->type = 'default';
        $this->setOrganisation($organisation);
    }

    public function organisation(): Organisation
    {
        return $this->memoize('organisation', fn(): Organisation => (
            Organisation::require($this->organisation_id)
        ));
    }

    public function setOrganisation(Organisation $organisation): void
    {
        $this->organisation_id = $organisation->id;
        $this->memoizeValue('organisation', $organisation);
    }

    /**
     * Return the owner of the team and create it if it doesn't exist yet.
     */
    public function owner(): TeamOwner
    {
        return $this->memoize('owner', fn(): TeamOwner => TeamOwner::findOrCreateFor($this));
    }

    /**
     * Initialize a collection owned by the team and created by the given user.
     */
    public function initCollection(User $by): Collection
    {
        return new Collection($this->owner(), $by);
    }

    /**
     * Return the collections owned by the team.
     *
     * @return Collection[]
     */
    public function collections(): array
    {
        return Collection::listBy([
            'owner_id' => $this->owner()->id,
        ]);
    }

    /**
     * Return a link with the given URL owned by the team. Any matching link
     * that already exists in the database is returned. Otherwise, the link is
     * built as added by the given user.
     */
    public function findOrBuildLink(string $url, User $by): Link
    {
        return Link::findOrBuildByUrl($url, $this->owner(), $by);
    }

    /**
     * Make the given user a member of the team.
     *
     * @param value-of<TeamMembership::VALID_ROLES> $role
     */
    public function addMember(User $user, string $role): void
    {
        $membership = new TeamMembership($this, $user, $role);
        $membership->save();
        $this->unmemoize('memberships');
    }

    /**
     * Return the membership of the given user, if they are a member of the team.
     */
    public function membership(User $user): ?TeamMembership
    {
        return $this->memberships()[$user->id] ?? null;
    }

    /**
     * Return the memberships of the team, indexed by the ids of their users.
     *
     * @return array<string, TeamMembership>
     */
    public function memberships(): array
    {
        return $this->memoize('memberships', function (): array {
            $memberships = TeamMembership::listBy([
                'team_id' => $this->id,
            ]);

            return array_column($memberships, null, 'user_id');
        });
    }

    /**
     * Return whether the given user is a member of the team.
     */
    public function hasMember(User $user): bool
    {
        return $this->membership($user) !== null;
    }

    /**
     * Return the teams the given user is a member of.
     *
     * @return self[]
     */
    public static function listByMember(User $user): array
    {
        $sql = <<<SQL
            SELECT t.*
            FROM teams t, team_memberships tm

            WHERE tm.team_id = t.id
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
