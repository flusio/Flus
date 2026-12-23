<?php

namespace App\models;

use App\utils;
use Minz\Database;
use Minz\Translatable;
use Minz\Validable;

/**
 * @author  Marien Fressinaud <dev@marienfressinaud.fr>
 * @license http://www.gnu.org/licenses/agpl-3.0.en.html AGPL
 */
#[Database\Table(name: 'organisations')]
class Organisation
{
    use Database\Recordable;
    use Database\Resource;
    use Validable;
    use invitations\HasOpenInvitation;
    use media\HasImage;
    use utils\Memoizer;

    public const NAME_MAX_LENGTH = 100;

    #[Database\Column]
    public string $id;

    #[Database\Column]
    public \DateTimeImmutable $created_at;

    #[Database\Column]
    #[Validable\Presence(
        message: new Translatable('The name is required.'),
    )]
    #[Validable\Length(
        max: self::NAME_MAX_LENGTH,
        message: new Translatable('The name must be less than {max} characters.'),
    )]
    public string $name;

    public function __construct(string $name)
    {
        $this->id = \Minz\Random::timebased();
        $this->setName($name);
    }

    public function setName(string $name): void
    {
        $this->name = trim($name);
    }

    /**
     * Return the first letter of the name, displayed when the organisation
     * has no logo.
     */
    public function nameInitial(): string
    {
        return mb_strtoupper(mb_substr($this->name, 0, 1));
    }

    /**
     * Save the organisation with its default team, and make the given user
     * its admin.
     */
    public function saveWithAdmin(User $admin): void
    {
        $database = Database::get();
        $database->beginTransaction();

        try {
            $this->save();

            $default_team = new Team($this);
            $default_team->save();
            $default_team->addMember($admin, 'admin');

            $database->commit();
        } catch (\Throwable $exception) {
            $database->rollBack();
            throw $exception;
        }
    }

    /**
     * Save the name of the organisation and record the change in its
     * administration log.
     */
    public function saveName(User $actor): void
    {
        $old_name = self::require($this->id)->name;

        if ($this->name === $old_name) {
            return;
        }

        $database = Database::get();
        $database->beginTransaction();

        try {
            $this->save();

            $event = new OrganisationEvent($this, 'name_changed', $actor);
            $event->organisation_name = $old_name;
            $event->metadata = ['new_name' => $this->name];
            $event->save();

            $database->commit();
        } catch (\Throwable $exception) {
            $database->rollBack();
            throw $exception;
        }
    }

    /**
     * Change the logo of the organisation and record the change in its
     * administration log.
     */
    public function changeLogo(string $image_filename, User $actor): void
    {
        if ($image_filename === $this->image_filename) {
            return;
        }

        $this->image_filename = $image_filename;

        $database = Database::get();
        $database->beginTransaction();

        try {
            $this->save();

            $event = new OrganisationEvent($this, 'logo_changed', $actor);
            $event->save();

            $database->commit();
        } catch (\Throwable $exception) {
            $database->rollBack();
            throw $exception;
        }
    }

    /**
     * Return the team gathering all the members of the organisation.
     */
    public function defaultTeam(): Team
    {
        return $this->memoize('default_team', fn(): Team => Team::requireBy([
            'organisation_id' => $this->id,
            'type' => 'default',
        ]));
    }

    /**
     * Make the given user a member of the organisation.
     *
     * @param value-of<TeamMembership::VALID_ROLES> $role
     */
    public function addMember(User $user, string $role): void
    {
        $this->defaultTeam()->addMember($user, $role);
    }

    /**
     * Remove the given user from all the teams of the organisation.
     */
    public function removeMember(User $user): void
    {
        $sql = <<<SQL
            DELETE FROM team_memberships
            WHERE user_id = :user_id
            AND team_id IN (
                SELECT t.id
                FROM teams t
                WHERE t.organisation_id = :organisation_id
            )
        SQL;

        $database = Database::get();
        $statement = $database->prepare($sql);
        $statement->execute([
            ':user_id' => $user->id,
            ':organisation_id' => $this->id,
        ]);

        $this->unmemoize('default_team');
        $this->unmemoize('memberships');
    }

    /**
     * Return whether the given user is a member of the organisation.
     */
    public function hasMember(User $user): bool
    {
        return $this->defaultTeam()->membership($user) !== null;
    }

    /**
     * Return whether the given user is an admin of the organisation.
     */
    public function hasAdmin(User $user): bool
    {
        $membership = $this->defaultTeam()->membership($user);
        return $membership && $membership->isAdmin();
    }

    /**
     * Return the memberships of the organisation with their users, sorted by
     * the username of the users.
     *
     * @return TeamMembership[]
     */
    public function memberships(): array
    {
        return $this->memoize('memberships', function (): array {
            $memberships = TeamMembership::listBy([
                'team_id' => $this->defaultTeam()->id,
            ]);

            $users = User::listBy([
                'id' => array_column($memberships, 'user_id'),
            ]);
            $users_by_ids = array_column($users, null, 'id');

            foreach ($memberships as $membership) {
                $membership->setUser($users_by_ids[$membership->user_id]);
            }

            return utils\Sorter::localeSort(
                $memberships,
                fn (TeamMembership $membership): string => $membership->user()->username,
            );
        });
    }

    /**
     * Return the valid invitations to join the organisation, sorted by email.
     *
     * @return Invitation[]
     */
    public function invitations(): array
    {
        return $this->memoize('invitations', function (): array {
            $invitations = Invitation::listPendingByResource($this);

            invitations\Preloader::for($invitations)->tokens();

            return $invitations;
        });
    }

    /**
     * Return whether the organisation has no admin.
     */
    public function isWithoutAdmin(): bool
    {
        return !TeamMembership::existsBy([
            'team_id' => $this->defaultTeam()->id,
            'role' => 'admin',
        ]);
    }

    /**
     * Return the number of members of the organisation.
     */
    public function countMembers(): int
    {
        return TeamMembership::countBy([
            'team_id' => $this->defaultTeam()->id,
        ]);
    }

    /**
     * Return the number of collections owned by the organisation.
     */
    public function countCollections(): int
    {
        $sql = <<<SQL
            SELECT COUNT(*)
            FROM collections c, owners o, teams t

            WHERE c.owner_id = o.id
            AND c.type = 'collection'
            AND o.team_id = t.id
            AND t.organisation_id = :organisation_id
        SQL;

        $database = Database::get();
        $statement = $database->prepare($sql);
        $statement->execute([
            ':organisation_id' => $this->id,
        ]);

        return intval($statement->fetchColumn());
    }

    /**
     * Return the number of links owned by the organisation.
     */
    public function countLinks(): int
    {
        $sql = <<<SQL
            SELECT COUNT(*)
            FROM links l, owners o, teams t

            WHERE l.owner_id = o.id
            AND o.team_id = t.id
            AND t.organisation_id = :organisation_id
        SQL;

        $database = Database::get();
        $statement = $database->prepare($sql);
        $statement->execute([
            ':organisation_id' => $this->id,
        ]);

        return intval($statement->fetchColumn());
    }

    /**
     * Return the organisations the given user is a member of.
     *
     * @return self[]
     */
    public static function listByMember(User $user): array
    {
        $sql = <<<SQL
            SELECT o.*
            FROM organisations o, teams t, team_memberships tm

            WHERE t.organisation_id = o.id
            AND t.type = 'default'
            AND tm.team_id = t.id
            AND tm.user_id = :user_id
        SQL;

        $database = Database::get();
        $statement = $database->prepare($sql);
        $statement->execute([
            ':user_id' => $user->id,
        ]);

        return self::fromDatabaseRows($statement->fetchAll());
    }

    /**
     * Return the organisations depending on the given user, i.e. those of
     * which they are the only admin or the only member.
     *
     * @return self[]
     */
    public static function listDependingOn(User $user): array
    {
        $sql = <<<SQL
            SELECT o.*
            FROM organisations o, teams t, team_memberships tm

            WHERE t.organisation_id = o.id
            AND t.type = 'default'
            AND tm.team_id = t.id
            AND tm.user_id = :user_id

            -- No other member can take over: another admin if the user is an
            -- admin, any other member otherwise.
            AND NOT EXISTS (
                SELECT 1
                FROM team_memberships other_tm

                WHERE other_tm.team_id = t.id
                AND other_tm.user_id <> tm.user_id
                AND (other_tm.role = 'admin' OR tm.role <> 'admin')
            )
        SQL;

        $database = Database::get();
        $statement = $database->prepare($sql);
        $statement->execute([
            ':user_id' => $user->id,
        ]);

        return self::fromDatabaseRows($statement->fetchAll());
    }

    /**
     * Delete the organisations which have no members anymore.
     */
    public static function deleteWithoutMember(): bool
    {
        $sql = <<<SQL
            DELETE FROM organisations o
            WHERE NOT EXISTS (
                SELECT 1
                FROM teams t, team_memberships tm

                WHERE t.organisation_id = o.id
                AND t.type = 'default'
                AND tm.team_id = t.id
            )
        SQL;

        $database = Database::get();
        $statement = $database->prepare($sql);
        return $statement->execute();
    }
}
