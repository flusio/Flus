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
        'invitation_cancelled',
        'invitation_resent',
        'invitation_sent',
        'logo_changed',
        'member_added',
        'member_removed',
        'name_changed',
        'open_invitation_disabled',
        'open_invitation_generated',
        'organisation_created',
        'organisation_deleted',
        'organisation_without_admin',
    ];

    public const VALID_ACTOR_TYPES = ['user', 'support', 'system'];

    public const VALID_TARGET_TYPES = ['user', 'email'];

    /**
     * The minimal number of events in a batch of days, unless there are not
     * enough events.
     */
    public const BATCH_SIZE = 100;

    public const RETENTION = [1, 'year'];

    /**
     * How long the events of an organisation are kept once it is deleted.
     */
    public const RETENTION_AFTER_DELETION = [1, 'week'];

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

    /** @var ?value-of<self::VALID_TARGET_TYPES> */
    #[Database\Column]
    public ?string $target_type = null;

    #[Database\Column]
    public ?string $target_user_id = null;

    /**
     * A copy of the username of the target, displayed once their account is
     * deleted, or the email of an invited person.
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

    public function setTargetUser(User $target): void
    {
        $this->target_type = 'user';
        $this->target_user_id = $target->id;
        $this->target_label = $target->username;
        $this->memoizeValue('target', $target);
    }

    /**
     * Set the target to an invited person, known by their email only.
     */
    public function setTargetEmail(string $email): void
    {
        $this->target_type = 'email';
        $this->target_user_id = null;
        $this->target_label = $email;
        $this->memoizeValue('target', null);
    }

    public function setInvitation(Invitation $invitation): void
    {
        $this->invitation_id = $invitation->id;
    }

    /**
     * Return a batch of whole days of events of the given organisation, with
     * their actors and targets, from the most recent to the oldest, and the
     * date to pass as $before to get the next batch (null if there are no
     * older days).
     *
     * The events are indexed by their day (Y-m-d), in the timezone of the
     * application.
     *
     * @param ?\DateTimeImmutable $before
     *     Only return the days before this one (at midnight).
     *
     * @return array{array<string, self[]>, ?\DateTimeImmutable}
     */
    public static function listDaysByOrganisation(
        Organisation $organisation,
        ?\DateTimeImmutable $before = null,
    ): array {
        $parameters = [
            ':organisation_id' => $organisation->id,
            ':timezone' => date_default_timezone_get(),
            ':batch_size' => self::BATCH_SIZE,
        ];

        $before_clause = '';
        if ($before) {
            $before_clause = 'AND oe.created_at < :before';
            $parameters[':before'] = $before->format(Database\Column::DATETIME_FORMAT);
        }

        // "OVER ()" calculates the oldest day among all the events, not only
        // the ones of the batch.
        // "WITH TIES" completes the last day of the batch in order to load a
        // whole day.
        $sql = <<<SQL
            WITH last_days AS (
                SELECT
                    oe.*,
                    to_char(oe.created_at AT TIME ZONE :timezone, 'YYYY-MM-DD') AS day,
                    MIN(to_char(oe.created_at AT TIME ZONE :timezone, 'YYYY-MM-DD')) OVER () AS oldest_day
                FROM organisation_events oe

                WHERE oe.organisation_id = :organisation_id
                {$before_clause}

                ORDER BY day DESC
                FETCH FIRST :batch_size ROWS WITH TIES
            )

            SELECT *
            FROM last_days
            ORDER BY created_at DESC, id DESC
        SQL;

        $database = Database::get();
        $statement = $database->prepare($sql);
        $statement->execute($parameters);

        /** @var list<array<string, mixed>&array{day: string, oldest_day: string}> */
        $rows = $statement->fetchAll();

        if (!$rows) {
            return [[], null];
        }

        $last_day = $rows[count($rows) - 1]['day'];
        $has_older_days = $last_day !== $rows[0]['oldest_day'];
        $next_before = $has_older_days ? new \DateTimeImmutable($last_day) : null;

        $events = [];
        $events_by_days = [];
        foreach ($rows as $row) {
            $day = $row['day'];

            // These columns are not part of the model.
            unset($row['day'], $row['oldest_day']);

            $event = self::fromDatabaseRow($row);
            $events[] = $event;
            $events_by_days[$day][] = $event;
        }

        self::loadActorsAndTargets($events);

        return [$events_by_days, $next_before];
    }

    /**
     * @param self[] $events
     */
    private static function loadActorsAndTargets(array $events): void
    {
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

    /**
     * Schedule the erasure of the invited email in the events of the given
     * invitation, a while after the invitation ended (i.e. when it expires
     * or when it is cancelled).
     */
    public static function scheduleInvitationEmailErasure(Invitation $invitation, \DateTimeImmutable $ended_at): void
    {
        [$retention_number, $retention_unit] = self::IDENTITY_RETENTION;
        $erase_at = $ended_at->modify("+{$retention_number} {$retention_unit}");

        $sql = <<<SQL
            UPDATE organisation_events
            SET target_erase_at = :erase_at
            WHERE invitation_id = :invitation_id
            AND target_type = 'email'
        SQL;

        $database = Database::get();
        $statement = $database->prepare($sql);
        $statement->execute([
            ':erase_at' => $erase_at->format(Database\Column::DATETIME_FORMAT),
            ':invitation_id' => $invitation->id,
        ]);
    }

    /**
     * Replace the invited email by the given member in the events of the
     * invitation they accepted. The erasure of the email is cancelled, as the
     * identity of a member is kept as long as they stay in the organisation.
     */
    public static function replaceInvitationEmailByMember(Invitation $invitation, User $member): void
    {
        $sql = <<<SQL
            UPDATE organisation_events
            SET target_type = 'user',
                target_user_id = :user_id,
                target_label = :username,
                target_erase_at = NULL
            WHERE invitation_id = :invitation_id
            AND target_type = 'email'
        SQL;

        $database = Database::get();
        $statement = $database->prepare($sql);
        $statement->execute([
            ':user_id' => $member->id,
            ':username' => $member->username,
            ':invitation_id' => $invitation->id,
        ]);
    }

    /**
     * Erase the identities of the actors and of the targets whose erasure
     * is due: the reference to the account and the label are both emptied.
     */
    public static function eraseExpiredIdentities(): void
    {
        $database = Database::get();
        $parameters = [
            ':now' => \Minz\Time::now()->format(Database\Column::DATETIME_FORMAT),
        ];

        $actor_sql = <<<SQL
            UPDATE organisation_events
            SET actor_user_id = NULL,
                actor_label = NULL,
                actor_erase_at = NULL
            WHERE actor_erase_at <= :now
        SQL;

        $statement = $database->prepare($actor_sql);
        $statement->execute($parameters);

        $target_sql = <<<SQL
            UPDATE organisation_events
            SET target_user_id = NULL,
                target_label = NULL,
                target_erase_at = NULL
            WHERE target_erase_at <= :now
        SQL;

        $statement = $database->prepare($target_sql);
        $statement->execute($parameters);
    }

    /**
     * Delete the events older than the retention period.
     */
    public static function deleteExpired(): bool
    {
        [$retention_number, $retention_unit] = self::RETENTION;
        $older_than = \Minz\Time::ago($retention_number, $retention_unit);

        $sql = <<<SQL
            DELETE FROM organisation_events
            WHERE created_at < :older_than
        SQL;

        $database = Database::get();
        $statement = $database->prepare($sql);
        return $statement->execute([
            ':older_than' => $older_than->format(Database\Column::DATETIME_FORMAT),
        ]);
    }

    /**
     * Delete all the events of the organisations deleted for longer than
     * the retention period after deletion.
     */
    public static function deleteOfDeletedOrganisations(): bool
    {
        [$retention_number, $retention_unit] = self::RETENTION_AFTER_DELETION;
        $deleted_before = \Minz\Time::ago($retention_number, $retention_unit);

        $sql = <<<SQL
            DELETE FROM organisation_events
            WHERE organisation_id IN (
                SELECT oe.organisation_id
                FROM organisation_events oe
                WHERE oe.type = 'organisation_deleted'
                AND oe.created_at < :deleted_before
            )
        SQL;

        $database = Database::get();
        $statement = $database->prepare($sql);
        return $statement->execute([
            ':deleted_before' => $deleted_before->format(Database\Column::DATETIME_FORMAT),
        ]);
    }
}
