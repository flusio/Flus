<?php

namespace App\models;

use App\utils;
use Minz\Database;
use Minz\Translatable;
use Minz\Validable;

/**
 * @phpstan-import-type Actor from OrganisationEvent
 *
 * @author  Marien Fressinaud <dev@marienfressinaud.fr>
 * @license http://www.gnu.org/licenses/agpl-3.0.en.html AGPL
 */
#[Database\Table(name: 'organisations')]
class Organisation
{
    // An organisation is removed with remove() of this class only, as it
    // records the deletion in the administration log.
    use Database\Recordable {
        remove as private removeRecord;
    }
    use Database\Resource;
    use Validable;
    // The open invitation is changed with resetOpenInvitation() and
    // disableOpenInvitation() of this class only, as they record the change
    // in the administration log.
    use invitations\HasOpenInvitation {
        resetOpenInvitation as private resetOpenInvitationToken;
        disableOpenInvitation as private disableOpenInvitationToken;
    }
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
     * Create the organisation with its default team, make the given user its
     * admin and record the creation in the administration log.
     *
     * @param Actor $actor
     */
    public function createWithAdmin(User $admin, User|string $actor): void
    {
        $database = Database::get();
        $database->beginTransaction();

        try {
            $this->save();

            $event = new OrganisationEvent($this, 'organisation_created', $actor);
            $event->setTargetUser($admin);
            $event->save();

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
     * Save the given invitation to join the organisation, with a new token,
     * and record it in the administration log.
     *
     * The invited email is erased from the log a while after the invitation
     * expired, unless it is accepted.
     */
    public function sendInvitation(Invitation $invitation, User $actor): void
    {
        $database = Database::get();
        $database->beginTransaction();

        try {
            $invitation->initToken();
            $invitation->save();

            $event = new OrganisationEvent($this, 'invitation_sent', $actor);
            $event->setTargetEmail($invitation->email);
            $event->setInvitation($invitation);
            $event->save();

            OrganisationEvent::scheduleInvitationEmailErasure($invitation, ended_at: $invitation->expiredAt());

            $database->commit();
        } catch (\Throwable $exception) {
            $database->rollBack();
            throw $exception;
        }

        $this->unmemoize('invitations');
    }

    /**
     * Renew the token of the given invitation to join the organisation, and
     * record it in the administration log.
     *
     * The erasure of the invited email is postponed in all the events of the
     * invitation, as it expires later.
     */
    public function resendInvitation(Invitation $invitation, User $actor): void
    {
        $database = Database::get();
        $database->beginTransaction();

        try {
            $invitation->renewToken();

            $event = new OrganisationEvent($this, 'invitation_resent', $actor);
            $event->setTargetEmail($invitation->email);
            $event->setInvitation($invitation);
            $event->save();

            OrganisationEvent::scheduleInvitationEmailErasure($invitation, ended_at: $invitation->expiredAt());

            $database->commit();
        } catch (\Throwable $exception) {
            $database->rollBack();
            throw $exception;
        }
    }

    /**
     * Delete the given invitation to join the organisation, and record it in
     * the administration log.
     *
     * The erasure of the invited email is scheduled in all the events of the
     * invitation.
     */
    public function cancelInvitation(Invitation $invitation, User $actor): void
    {
        $database = Database::get();
        $database->beginTransaction();

        try {
            $event = new OrganisationEvent($this, 'invitation_cancelled', $actor);
            $event->setTargetEmail($invitation->email);
            $event->setInvitation($invitation);
            $event->save();

            OrganisationEvent::scheduleInvitationEmailErasure($invitation, ended_at: \Minz\Time::now());

            $invitation->remove();

            $database->commit();
        } catch (\Throwable $exception) {
            $database->rollBack();
            throw $exception;
        }

        $this->unmemoize('invitations');
    }

    /**
     * Delete the organisation with all its data, and record it in the
     * administration log, which outlives the organisation.
     *
     * The actor is who deletes the organisation: an admin, or the system if
     * the organisation has no members anymore.
     *
     * @param Actor $actor
     */
    public function remove(User|string $actor): bool
    {
        $database = Database::get();
        $database->beginTransaction();

        try {
            $event = new OrganisationEvent($this, 'organisation_deleted', $actor);
            $event->save();

            $result = $this->removeRecord();

            $database->commit();
        } catch (\Throwable $exception) {
            $database->rollBack();
            throw $exception;
        }

        return $result;
    }

    /**
     * Enable the open invitation with a new token, and record it in the
     * administration log.
     */
    public function resetOpenInvitation(User $actor): void
    {
        $database = Database::get();
        $database->beginTransaction();

        try {
            $this->resetOpenInvitationToken();

            $event = new OrganisationEvent($this, 'open_invitation_generated', $actor);
            $event->save();

            $database->commit();
        } catch (\Throwable $exception) {
            $database->rollBack();
            throw $exception;
        }
    }

    /**
     * Disable the open invitation, and record it in the administration log.
     */
    public function disableOpenInvitation(User $actor): void
    {
        if (!$this->hasOpenInvitation()) {
            return;
        }

        $database = Database::get();
        $database->beginTransaction();

        try {
            $this->disableOpenInvitationToken();

            $event = new OrganisationEvent($this, 'open_invitation_disabled', $actor);
            $event->save();

            $database->commit();
        } catch (\Throwable $exception) {
            $database->rollBack();
            throw $exception;
        }
    }

    /**
     * Make the given user a member of the organisation and record it in the
     * administration log.
     *
     * The actor is who adds the member: the support, or the user themself if
     * they join the organisation. In this case, the invitation is the one
     * they accepted; without it, they joined with the invitation link.
     *
     * If the user left the organisation recently, the erasure of their
     * identity in the administration log is cancelled.
     *
     * @param value-of<TeamMembership::VALID_ROLES> $role
     * @param Actor $actor
     *
     * @throws \LogicException
     *     If the actor is the system, as it never adds members.
     */
    public function addMember(
        User $user,
        string $role,
        User|string $actor,
        ?Invitation $invitation = null,
    ): void {
        if ($actor === 'system') {
            throw new \LogicException('The system cannot add a member to an organisation.');
        }

        $database = Database::get();
        $database->beginTransaction();

        try {
            $this->defaultTeam()->addMember($user, $role);

            OrganisationEvent::cancelIdentityErasure($this, $user);

            // The events of a same action share the same date.
            $now = \Minz\Time::now();

            $event = new OrganisationEvent($this, 'member_added', $actor);
            $event->setTargetUser($user);
            $event->created_at = $now;

            if ($actor === 'support') {
                $event->metadata = ['via' => 'support'];
            } elseif ($invitation) {
                $event->setInvitation($invitation);
                $event->metadata = ['via' => 'invitation'];
                OrganisationEvent::replaceInvitationEmailByMember($invitation, $user);
            } else {
                $event->metadata = ['via' => 'open_invitation'];
            }

            $event->save();

            if ($role === 'admin') {
                $event = new OrganisationEvent($this, 'admin_appointed', $actor);
                $event->setTargetUser($user);
                $event->created_at = $now;
                $event->save();
            }

            $database->commit();
        } catch (\Throwable $exception) {
            $database->rollBack();
            throw $exception;
        }
    }

    /**
     * Make the given member an admin of the organisation and record it in
     * the administration log.
     *
     * @param Actor $actor
     *
     * @throws \DomainException
     *     If the user is not a member of the organisation.
     */
    public function appointAdmin(User $member, User|string $actor): void
    {
        $membership = $this->defaultTeam()->membership($member);

        if (!$membership) {
            throw new \DomainException('The user is not a member of the organisation.');
        }

        $database = Database::get();
        $database->beginTransaction();

        try {
            $membership->promoteToAdmin();

            $event = new OrganisationEvent($this, 'admin_appointed', $actor);
            $event->setTargetUser($member);
            $event->save();

            $database->commit();
        } catch (\Throwable $exception) {
            $database->rollBack();
            throw $exception;
        }
    }

    /**
     * Remove the given member from all the teams of the organisation and
     * record it in the administration log.
     *
     * The actor is who removes the member: the member themself if they leave
     * the organisation, an admin, or the system if the account of the member
     * is being deleted.
     *
     * @param Actor $actor
     *
     * @throws \LogicException
     *     If the actor is the support, as it never removes members.
     */
    public function removeMember(User $member, User|string $actor): void
    {
        if ($actor === 'support') {
            throw new \LogicException('The support cannot remove a member from an organisation.');
        }

        $database = Database::get();
        $database->beginTransaction();

        try {
            // Lock the organisation so that concurrent removals are handled
            // one after the other. Otherwise, two admins leaving at the same
            // time would both see the other as a remaining admin.
            $sql = <<<SQL
                SELECT id
                FROM organisations
                WHERE id = :id
                FOR UPDATE
            SQL;

            $statement = $database->prepare($sql);
            $statement->execute([
                ':id' => $this->id,
            ]);

            $membership = $this->defaultTeam()->membership($member);

            if (!$membership) {
                // The user is not a member: there is nothing to remove nor to
                // record.
                $database->commit();
                return;
            }

            try {
                // The membership may have been loaded before the lock: reload
                // it to read its current state.
                $membership = $membership->reload();
            } catch (\Minz\Errors\MissingRecordError) {
                // The member has been removed by a concurrent request, which
                // has already recorded the event.
                $database->commit();
                return;
            }

            $sql = <<<SQL
                DELETE FROM team_memberships
                WHERE user_id = :user_id
                AND team_id IN (
                    SELECT t.id
                    FROM teams t
                    WHERE t.organisation_id = :organisation_id
                )
            SQL;

            $statement = $database->prepare($sql);
            $statement->execute([
                ':user_id' => $member->id,
                ':organisation_id' => $this->id,
            ]);

            // The events of a same action share the same date.
            $now = \Minz\Time::now();

            $event = new OrganisationEvent($this, 'member_removed', $actor);
            $event->setTargetUser($member);
            $event->created_at = $now;

            if ($actor === 'system') {
                $event->metadata = ['via' => 'account_deletion'];
            } elseif ($actor->id === $member->id) {
                $event->metadata = ['via' => 'self'];
            } else {
                $event->metadata = ['via' => 'admin'];
            }

            $event->save();

            if ($membership->isAdmin() && $this->isWithoutAdmin()) {
                $event = new OrganisationEvent($this, 'organisation_without_admin', 'system');
                $event->created_at = $now;
                $event->save();
            }

            // Must be done once the event of the removal is saved, as the
            // identity of the member must be erased from it as well.
            OrganisationEvent::scheduleIdentityErasure($this, $member);

            $database->commit();
        } catch (\Throwable $exception) {
            $database->rollBack();
            throw $exception;
        }

        $this->unmemoize('default_team');
        $this->unmemoize('memberships');
    }

    /**
     * Return whether the given user is a member of the organisation.
     */
    public function hasMember(User $user): bool
    {
        return $this->defaultTeam()->hasMember($user);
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
     * Return the collections owned by the teams of the organisation, sorted
     * by name.
     *
     * @return Collection[]
     */
    public function collections(): array
    {
        $sql = <<<SQL
            SELECT c.*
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

        $collections = Collection::fromDatabaseRows($statement->fetchAll());

        return utils\Sorter::localeSort($collections, 'name');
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
     * Return the organisations which have no members anymore.
     *
     * @return self[]
     */
    public static function listWithoutMember(): array
    {
        $sql = <<<SQL
            SELECT o.*
            FROM organisations o

            WHERE NOT EXISTS (
                SELECT 1
                FROM teams t, team_memberships tm

                WHERE t.organisation_id = o.id
                AND t.type = 'default'
                AND tm.team_id = t.id
            )
        SQL;

        $database = Database::get();
        $statement = $database->query($sql);

        return self::fromDatabaseRows($statement->fetchAll());
    }
}
