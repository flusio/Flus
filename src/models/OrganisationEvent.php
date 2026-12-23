<?php

namespace App\models;

use App\utils;
use Minz\Database;

/**
 * An entry of the administration log of an organisation.
 *
 * An event has no foreign key to its organisation and keeps a copy of what
 * it needs to be read on its own, as it outlives the organisation.
 *
 * @phpstan-type Actor User|'support'|'system'
 *
 * @author  Marien Fressinaud <dev@marienfressinaud.fr>
 * @license http://www.gnu.org/licenses/agpl-3.0.en.html AGPL
 */
#[Database\Table(name: 'organisation_events')]
class OrganisationEvent
{
    use Database\Recordable;
    use utils\Memoizer;

    public const VALID_TYPES = [
        'admin_appointed',
        'logo_changed',
        'member_added',
        'member_removed',
        'name_changed',
        'organisation_created',
        'organisation_without_admin',
    ];

    public const VALID_ACTOR_TYPES = ['user', 'support', 'system'];

    public const RETENTION = [1, 'year'];

    /**
     * How long the identity of a person is kept in the events once they are
     * no longer a member of the organisation.
     */
    public const IDENTITY_RETENTION = [1, 'month'];

    #[Database\Column]
    public int $id;

    #[Database\Column]
    public \DateTimeImmutable $created_at;

    /** @var value-of<self::VALID_TYPES> */
    #[Database\Column]
    public string $type;

    #[Database\Column]
    public string $organisation_id;

    /**
     * The name of the organisation when the event was recorded.
     */
    #[Database\Column]
    public string $organisation_name;

    /** @var value-of<self::VALID_ACTOR_TYPES> */
    #[Database\Column]
    public string $actor_type;

    #[Database\Column]
    public ?string $actor_user_id = null;

    /**
     * A copy of the username of the actor, displayed once their account is
     * deleted.
     */
    #[Database\Column]
    public ?string $actor_label = null;

    #[Database\Column]
    public ?\DateTimeImmutable $actor_erase_at = null;

    #[Database\Column]
    public ?string $target_type = null;

    #[Database\Column]
    public ?string $target_user_id = null;

    /**
     * A copy of the username of the target, displayed once their account is
     * deleted.
     */
    #[Database\Column]
    public ?string $target_label = null;

    #[Database\Column]
    public ?\DateTimeImmutable $target_erase_at = null;

    #[Database\Column]
    public ?int $invitation_id = null;

    /**
     * The data specific to the type of the event. It must not contain
     * personal data (name, email, user id) as it is never erased.
     *
     * @var array<string, mixed>
     */
    #[Database\Column]
    public array $metadata = [];

    /**
     * @param value-of<self::VALID_TYPES> $type
     * @param Actor $actor
     */
    public function __construct(Organisation $organisation, string $type, User|string $actor)
    {
        $this->type = $type;
        $this->setOrganisation($organisation);
        $this->setActor($actor);
    }

    public function setOrganisation(Organisation $organisation): void
    {
        $this->organisation_id = $organisation->id;
        $this->organisation_name = $organisation->name;
    }

    /**
     * Return the user who did the action, or null if their account doesn't
     * exist anymore.
     */
    public function actor(): ?User
    {
        return $this->memoize('actor', function (): ?User {
            if ($this->actor_user_id === null) {
                return null;
            }

            return User::find($this->actor_user_id);
        });
    }

    /**
     * @param Actor $actor
     */
    public function setActor(User|string $actor): void
    {
        if ($actor instanceof User) {
            $this->actor_type = 'user';
            $this->actor_user_id = $actor->id;
            $this->actor_label = $actor->username;
            $this->memoizeValue('actor', $actor);
        } else {
            $this->actor_type = $actor;
            $this->actor_user_id = null;
            $this->actor_label = null;
            $this->memoizeValue('actor', null);
        }
    }

    /**
     * Return the user concerned by the action, or null if there is none or
     * if their account doesn't exist anymore.
     */
    public function target(): ?User
    {
        return $this->memoize('target', function (): ?User {
            if ($this->target_user_id === null) {
                return null;
            }

            return User::find($this->target_user_id);
        });
    }

    public function setTarget(User $target): void
    {
        $this->target_type = 'user';
        $this->target_user_id = $target->id;
        $this->target_label = $target->username;
        $this->memoizeValue('target', $target);
    }

    /**
     * Return the events of the given organisation recorded during the month
     * starting at the given date, with their actors and targets, from the
     * oldest to the most recent.
     *
     * @return self[]
     */
    public static function listByOrganisationAndMonth(Organisation $organisation, \DateTimeImmutable $month): array
    {
        $sql = <<<SQL
            SELECT *
            FROM organisation_events

            WHERE organisation_id = :organisation_id
            AND created_at >= :since
            AND created_at < :until

            ORDER BY created_at, id
        SQL;

        $database = Database::get();
        $statement = $database->prepare($sql);
        $statement->execute([
            ':organisation_id' => $organisation->id,
            ':since' => $month->format(Database\Column::DATETIME_FORMAT),
            ':until' => $month->modify('+1 month')->format(Database\Column::DATETIME_FORMAT),
        ]);

        $events = self::fromDatabaseRows($statement->fetchAll());

        $users_ids = array_unique(array_filter(array_merge(
            array_column($events, 'actor_user_id'),
            array_column($events, 'target_user_id'),
        )));
        $users_by_ids = [];

        if ($users_ids) {
            $users = User::listBy([
                'id' => $users_ids,
            ]);
            $users_by_ids = array_column($users, null, 'id');
        }

        foreach ($events as $event) {
            $actor = $users_by_ids[$event->actor_user_id ?? ''] ?? null;
            $event->memoizeValue('actor', $actor);
            $target = $users_by_ids[$event->target_user_id ?? ''] ?? null;
            $event->memoizeValue('target', $target);
        }

        return $events;
    }

    /**
     * Schedule the erasure of the identity of the given user in the events of
     * the organisation, where they are the actor or the target.
     *
     * It must be called when the user leaves the organisation, while the
     * events still reference their account: the references are emptied when
     * the account is deleted.
     */
    public static function scheduleIdentityErasure(Organisation $organisation, User $user): void
    {
        [$retention_number, $retention_unit] = self::IDENTITY_RETENTION;
        $erase_at = \Minz\Time::fromNow($retention_number, $retention_unit);

        self::updateIdentityErasure($organisation, $user, $erase_at);
    }

    /**
     * Cancel the erasure of the identity of the given user in the events of
     * the organisation.
     */
    public static function cancelIdentityErasure(Organisation $organisation, User $user): void
    {
        self::updateIdentityErasure($organisation, $user, erase_at: null);
    }

    private static function updateIdentityErasure(
        Organisation $organisation,
        User $user,
        ?\DateTimeImmutable $erase_at,
    ): void {
        $database = Database::get();
        $parameters = [
            ':erase_at' => $erase_at?->format(Database\Column::DATETIME_FORMAT),
            ':organisation_id' => $organisation->id,
            ':user_id' => $user->id,
        ];

        $actor_sql = <<<SQL
            UPDATE organisation_events
            SET actor_erase_at = :erase_at
            WHERE organisation_id = :organisation_id
            AND actor_user_id = :user_id
        SQL;

        $statement = $database->prepare($actor_sql);
        $statement->execute($parameters);

        $target_sql = <<<SQL
            UPDATE organisation_events
            SET target_erase_at = :erase_at
            WHERE organisation_id = :organisation_id
            AND target_user_id = :user_id
        SQL;

        $statement = $database->prepare($target_sql);
        $statement->execute($parameters);
    }
}
