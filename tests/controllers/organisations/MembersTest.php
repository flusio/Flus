<?php

namespace App\controllers\organisations;

use App\forms;
use App\models;
use App\utils;
use tests\factories\InvitationFactory;
use tests\factories\OrganisationEventFactory;
use tests\factories\OrganisationFactory;
use tests\factories\UserFactory;

class MembersTest extends \PHPUnit\Framework\TestCase
{
    use \Minz\Tests\ApplicationHelper;
    use \Minz\Tests\CsrfHelper;
    use \Minz\Tests\InitializerHelper;
    use \Minz\Tests\ResponseAsserts;
    use \Minz\Tests\TimeHelper;
    use \tests\FakerHelper;
    use \tests\LoginHelper;

    public function testIndexListsTheMembersWithTheirRole(): void
    {
        $user = $this->login([
            'username' => 'Alix Hambourg',
        ]);
        $other_user = UserFactory::create([
            'username' => 'Charlie Gature',
        ]);
        $organisation = OrganisationFactory::create([
            'name' => 'Flus Corp',
        ]);
        $organisation->addMember($user, 'member', 'support');
        $organisation->addMember($other_user, 'admin', 'support');

        $response = $this->appRun('GET', "/organisations/{$organisation->id}/members");

        $this->assertResponseCode($response, 200);
        $this->assertResponseTemplateName($response, 'organisations/members/index.html.twig');
        $this->assertResponseContains($response, 'Members of Flus Corp');
        $this->assertResponseContains($response, 'Alix Hambourg');
        $this->assertResponseContains($response, 'Charlie Gature');
        $this->assertResponseContains($response, 'Admin');
    }

    public function testIndexListsThePendingInvitationsToTheAdmins(): void
    {
        $user = $this->login();
        $organisation = OrganisationFactory::create();
        $organisation->addMember($user, 'admin', 'support');
        InvitationFactory::invite($user, 'charlie@example.org', to: $organisation);

        $response = $this->appRun('GET', "/organisations/{$organisation->id}/members");

        $this->assertResponseCode($response, 200);
        $this->assertResponseContains($response, 'charlie@example.org');
        $this->assertResponseContains($response, 'Pending invitation');
        $this->assertResponseContains($response, 'Invite people');
    }

    public function testIndexListsTheRefusedInvitationsAsPending(): void
    {
        $user = $this->login();
        $recipient = UserFactory::create([
            'email' => 'charlie@example.org',
        ]);
        $organisation = OrganisationFactory::create();
        $organisation->addMember($user, 'admin', 'support');
        $invitation = InvitationFactory::invite($user, 'charlie@example.org', to: $organisation);
        $recipient->refuseInvitation($invitation);

        $response = $this->appRun('GET', "/organisations/{$organisation->id}/members");

        $this->assertResponseCode($response, 200);
        $this->assertResponseContains($response, 'charlie@example.org');
        $this->assertResponseContains($response, 'Pending invitation');
    }

    public function testIndexDoesNotListThePendingInvitationsToTheMembers(): void
    {
        $user = $this->login();
        $admin = UserFactory::create();
        $organisation = OrganisationFactory::create();
        $organisation->addMember($admin, 'admin', 'support');
        $organisation->addMember($user, 'member', 'support');
        InvitationFactory::invite($admin, 'charlie@example.org', to: $organisation);

        $response = $this->appRun('GET', "/organisations/{$organisation->id}/members");

        $this->assertResponseCode($response, 200);
        $this->assertResponseNotContains($response, 'charlie@example.org');
        $this->assertResponseNotContains($response, 'Invite people');
    }

    public function testIndexRedirectsIfNotConnected(): void
    {
        $organisation = OrganisationFactory::create();
        $redirect_to = urlencode("/organisations/{$organisation->id}/members");

        $response = $this->appRun('GET', "/organisations/{$organisation->id}/members");

        $this->assertResponseCode($response, 302, "/login?redirect_to={$redirect_to}");
    }

    public function testIndexFailsIfUserIsNotMemberOfTheOrganisation(): void
    {
        $this->login();
        $organisation = OrganisationFactory::create();

        $response = $this->appRun('GET', "/organisations/{$organisation->id}/members");

        $this->assertResponseCode($response, 403);
    }

    public function testDeletionRendersCorrectly(): void
    {
        $user = $this->login();
        $member = UserFactory::create([
            'username' => 'Charlie Gature',
        ]);
        $organisation = OrganisationFactory::create([
            'name' => 'Flus Corp',
        ]);
        $organisation->addMember($user, 'admin', 'support');
        $organisation->addMember($member, 'member', 'support');

        $response = $this->appRun('GET', "/organisations/{$organisation->id}/members/{$member->id}/deletion");

        $this->assertResponseCode($response, 200);
        $this->assertResponseTemplateName($response, 'organisations/members/deletion.html.twig');
        $this->assertResponseContains(
            $response,
            'You’re about to remove Charlie Gature from the organisation Flus Corp.',
        );
        $this->assertResponseNotContains($response, 'Your password');
    }

    public function testDeletionAsksThePasswordToRemoveAnAdmin(): void
    {
        $user = $this->login();
        $member = UserFactory::create();
        $organisation = OrganisationFactory::create();
        $organisation->addMember($user, 'admin', 'support');
        $organisation->addMember($member, 'admin', 'support');

        $response = $this->appRun('GET', "/organisations/{$organisation->id}/members/{$member->id}/deletion");

        $this->assertResponseCode($response, 200);
        $this->assertResponseContains($response, 'Your password');
    }

    public function testDeletionRendersTheLeavingPageForTheUserThemself(): void
    {
        $user = $this->login();
        $organisation = OrganisationFactory::create([
            'name' => 'Flus Corp',
        ]);
        $organisation->addMember($user, 'member', 'support');
        $other_user = UserFactory::create();
        $organisation->addMember($other_user, 'admin', 'support');

        $response = $this->appRun('GET', "/organisations/{$organisation->id}/members/{$user->id}/deletion");

        $this->assertResponseCode($response, 200);
        $this->assertResponseContains($response, 'You’re about to leave the organisation Flus Corp.');
        $this->assertResponseNotContains($response, 'Your password');
        $this->assertResponseNotContains($response, 'I understand what will happen to the organisation');
    }

    public function testDeletionWarnsTheLastAdminLeavingTheOrganisation(): void
    {
        $user = $this->login();
        $other_user = UserFactory::create();
        $organisation = OrganisationFactory::create();
        $organisation->addMember($user, 'admin', 'support');
        $organisation->addMember($other_user, 'member', 'support');

        $response = $this->appRun('GET', "/organisations/{$organisation->id}/members/{$user->id}/deletion");

        $this->assertResponseCode($response, 200);
        $this->assertResponseContains($response, 'The organisation will be left without admin');
        $this->assertResponseContains($response, 'I understand what will happen to the organisation');
        $this->assertResponseContains($response, 'Your password');
    }

    public function testDeletionFailsIfMemberTriesToRemoveAnotherMember(): void
    {
        $user = $this->login();
        $member = UserFactory::create();
        $organisation = OrganisationFactory::create();
        $organisation->addMember($user, 'member', 'support');
        $organisation->addMember($member, 'member', 'support');

        $response = $this->appRun('GET', "/organisations/{$organisation->id}/members/{$member->id}/deletion");

        $this->assertResponseCode($response, 403);
    }

    public function testDeleteRemovesTheMemberAndKeepsTheirAccount(): void
    {
        $user = $this->login();
        $member = UserFactory::create([
            'username' => 'Charlie Gature',
        ]);
        $organisation = OrganisationFactory::create();
        $organisation->addMember($user, 'admin', 'support');
        $organisation->addMember($member, 'member', 'support');

        $response = $this->appRun('POST', "/organisations/{$organisation->id}/members/{$member->id}/deletion", [
            'csrf_token' => $this->csrfToken(forms\organisations\DeleteMember::class),
        ]);

        $this->assertResponseCode($response, 302, "/organisations/{$organisation->id}/members");
        $organisation = $organisation->reload();
        $this->assertFalse($organisation->hasMember($member));
        $this->assertTrue($organisation->hasAdmin($user));
        $this->assertTrue(models\User::exists($member->id));
        $success = utils\Notification::popSuccess();
        $this->assertSame('Charlie Gature is no longer a member of the organisation.', $success);
    }

    public function testDeleteRemovesAnAdminWithThePassword(): void
    {
        /** @var string */
        $password = $this->fake('password');
        $user = $this->login([
            'password_hash' => models\User::passwordHash($password),
        ]);
        $member = UserFactory::create();
        $organisation = OrganisationFactory::create();
        $organisation->addMember($user, 'admin', 'support');
        $organisation->addMember($member, 'admin', 'support');

        $response = $this->appRun('POST', "/organisations/{$organisation->id}/members/{$member->id}/deletion", [
            'csrf_token' => $this->csrfToken(forms\organisations\DeleteMember::class),
            'password' => $password,
        ]);

        $this->assertResponseCode($response, 302, "/organisations/{$organisation->id}/members");
        $organisation = $organisation->reload();
        $this->assertFalse($organisation->hasMember($member));
    }

    public function testDeleteMakesAMemberLeaveTheOrganisation(): void
    {
        $user = $this->login();
        $admin = UserFactory::create();
        $organisation = OrganisationFactory::create([
            'name' => 'Flus Corp',
        ]);
        $organisation->addMember($admin, 'admin', 'support');
        $organisation->addMember($user, 'member', 'support');

        $response = $this->appRun('POST', "/organisations/{$organisation->id}/members/{$user->id}/deletion", [
            'csrf_token' => $this->csrfToken(forms\organisations\DeleteMember::class),
        ]);

        $this->assertResponseCode($response, 302, '/');
        $organisation = $organisation->reload();
        $this->assertFalse($organisation->hasMember($user));
        $this->assertTrue(models\User::exists($user->id));
        $success = utils\Notification::popSuccess();
        $this->assertSame('You left the organisation “Flus Corp”.', $success);
    }

    public function testDeleteMakesAnAdminLeaveWithThePassword(): void
    {
        /** @var string */
        $password = $this->fake('password');
        $user = $this->login([
            'password_hash' => models\User::passwordHash($password),
        ]);
        $other_admin = UserFactory::create();
        $organisation = OrganisationFactory::create();
        $organisation->addMember($user, 'admin', 'support');
        $organisation->addMember($other_admin, 'admin', 'support');

        $response = $this->appRun('POST', "/organisations/{$organisation->id}/members/{$user->id}/deletion", [
            'csrf_token' => $this->csrfToken(forms\organisations\DeleteMember::class),
            'password' => $password,
        ]);

        $this->assertResponseCode($response, 302, '/');
        $organisation = $organisation->reload();
        $this->assertFalse($organisation->hasMember($user));
    }

    public function testDeleteLeavesTheOrganisationWithoutAdminIfTheLastAdminConfirms(): void
    {
        /** @var string */
        $password = $this->fake('password');
        $user = $this->login([
            'password_hash' => models\User::passwordHash($password),
        ]);
        $member = UserFactory::create();
        $organisation = OrganisationFactory::create();
        $organisation->addMember($user, 'admin', 'support');
        $organisation->addMember($member, 'member', 'support');

        $response = $this->appRun('POST', "/organisations/{$organisation->id}/members/{$user->id}/deletion", [
            'csrf_token' => $this->csrfToken(forms\organisations\DeleteMember::class),
            'password' => $password,
            'confirm' => true,
        ]);

        $this->assertResponseCode($response, 302, '/');
        $organisation = $organisation->reload();
        $this->assertFalse($organisation->hasMember($user));
        $this->assertTrue($organisation->isWithoutAdmin());
        $this->assertTrue($organisation->hasMember($member));
    }

    public function testDeleteRecordsAnEventIfAnAdminRemovesAMember(): void
    {
        $this->freeze();
        $user = $this->login([
            'username' => 'Alix Hambourg',
        ]);
        $member = UserFactory::create([
            'username' => 'Charlie Gature',
        ]);
        $organisation = OrganisationFactory::create();
        $organisation->addMember($user, 'admin', 'support');
        $organisation->addMember($member, 'member', 'support');

        $response = $this->appRun('POST', "/organisations/{$organisation->id}/members/{$member->id}/deletion", [
            'csrf_token' => $this->csrfToken(forms\organisations\DeleteMember::class),
        ]);

        $this->assertResponseCode($response, 302, "/organisations/{$organisation->id}/members");
        $event = models\OrganisationEvent::requireBy([
            'organisation_id' => $organisation->id,
            'type' => 'member_removed',
        ]);
        $this->assertSame(['via' => 'admin'], $event->metadata);
        $this->assertSame('user', $event->actor_type);
        $this->assertSame($user->id, $event->actor_user_id);
        $this->assertSame('Alix Hambourg', $event->actor_label);
        $this->assertNull($event->actor_erase_at);
        $this->assertSame('user', $event->target_type);
        $this->assertSame($member->id, $event->target_user_id);
        $this->assertSame('Charlie Gature', $event->target_label);
        $this->assertNotNull($event->target_erase_at);
        $this->assertSame(
            \Minz\Time::fromNow(1, 'month')->getTimestamp(),
            $event->target_erase_at->getTimestamp(),
        );
    }

    public function testDeleteRecordsAnEventIfAMemberLeaves(): void
    {
        $this->freeze();
        $user = $this->login([
            'username' => 'Charlie Gature',
        ]);
        $admin = UserFactory::create();
        $organisation = OrganisationFactory::create();
        $organisation->addMember($admin, 'admin', 'support');
        $organisation->addMember($user, 'member', 'support');

        $response = $this->appRun('POST', "/organisations/{$organisation->id}/members/{$user->id}/deletion", [
            'csrf_token' => $this->csrfToken(forms\organisations\DeleteMember::class),
        ]);

        $this->assertResponseCode($response, 302, '/');
        $event = models\OrganisationEvent::requireBy([
            'organisation_id' => $organisation->id,
            'type' => 'member_removed',
        ]);
        $this->assertSame(['via' => 'self'], $event->metadata);
        $this->assertSame('user', $event->actor_type);
        $this->assertSame($user->id, $event->actor_user_id);
        $this->assertSame('Charlie Gature', $event->actor_label);
        $this->assertNotNull($event->actor_erase_at);
        $this->assertSame(
            \Minz\Time::fromNow(1, 'month')->getTimestamp(),
            $event->actor_erase_at->getTimestamp(),
        );
        $this->assertSame('user', $event->target_type);
        $this->assertSame($user->id, $event->target_user_id);
        $this->assertSame('Charlie Gature', $event->target_label);
        $this->assertNotNull($event->target_erase_at);
        $this->assertSame(
            \Minz\Time::fromNow(1, 'month')->getTimestamp(),
            $event->target_erase_at->getTimestamp(),
        );
    }

    public function testDeleteRecordsAnEventIfTheOrganisationIsLeftWithoutAdmin(): void
    {
        /** @var string */
        $password = $this->fake('password');
        $user = $this->login([
            'password_hash' => models\User::passwordHash($password),
        ]);
        $member = UserFactory::create();
        $organisation = OrganisationFactory::create();
        $organisation->addMember($user, 'admin', 'support');
        $organisation->addMember($member, 'member', 'support');

        $response = $this->appRun('POST', "/organisations/{$organisation->id}/members/{$user->id}/deletion", [
            'csrf_token' => $this->csrfToken(forms\organisations\DeleteMember::class),
            'password' => $password,
            'confirm' => true,
        ]);

        $this->assertResponseCode($response, 302, '/');
        $member_event = models\OrganisationEvent::requireBy([
            'organisation_id' => $organisation->id,
            'type' => 'member_removed',
        ]);
        $event = models\OrganisationEvent::requireBy([
            'organisation_id' => $organisation->id,
            'type' => 'organisation_without_admin',
        ]);
        $this->assertSame('system', $event->actor_type);
        $this->assertNull($event->actor_user_id);
        $this->assertNull($event->actor_label);
        $this->assertSame(
            $member_event->created_at->getTimestamp(),
            $event->created_at->getTimestamp(),
        );
    }

    public function testDeleteDoesNotRecordAnOrganisationWithoutAdminEventIfAnAdminRemains(): void
    {
        /** @var string */
        $password = $this->fake('password');
        $user = $this->login([
            'password_hash' => models\User::passwordHash($password),
        ]);
        $other_admin = UserFactory::create();
        $organisation = OrganisationFactory::create();
        $organisation->addMember($user, 'admin', 'support');
        $organisation->addMember($other_admin, 'admin', 'support');

        $response = $this->appRun('POST', "/organisations/{$organisation->id}/members/{$user->id}/deletion", [
            'csrf_token' => $this->csrfToken(forms\organisations\DeleteMember::class),
            'password' => $password,
        ]);

        $this->assertResponseCode($response, 302, '/');
        $this->assertFalse(models\OrganisationEvent::existsBy([
            'organisation_id' => $organisation->id,
            'type' => 'organisation_without_admin',
        ]));
    }

    public function testDeleteSchedulesTheErasureOfTheMemberInTheirPreviousEvents(): void
    {
        $this->freeze();
        $user = $this->login();
        $member = UserFactory::create();
        $organisation = OrganisationFactory::create();
        $organisation->addMember($user, 'admin', 'support');
        $organisation->addMember($member, 'member', 'support');
        $member_event = OrganisationEventFactory::record(
            $organisation,
            'logo_changed',
            actor: $member,
            values: [
                'actor_erase_at' => null,
            ],
        );
        $user_event = OrganisationEventFactory::record(
            $organisation,
            'logo_changed',
            actor: $user,
            values: [
                'actor_erase_at' => null,
            ],
        );
        $other_organisation = OrganisationFactory::create();
        $other_organisation_event = OrganisationEventFactory::record(
            $other_organisation,
            'logo_changed',
            actor: $member,
            values: [
                'actor_erase_at' => null,
            ],
        );

        $response = $this->appRun('POST', "/organisations/{$organisation->id}/members/{$member->id}/deletion", [
            'csrf_token' => $this->csrfToken(forms\organisations\DeleteMember::class),
        ]);

        $this->assertResponseCode($response, 302, "/organisations/{$organisation->id}/members");
        $member_event = $member_event->reload();
        $this->assertNotNull($member_event->actor_erase_at);
        $this->assertSame(
            \Minz\Time::fromNow(1, 'month')->getTimestamp(),
            $member_event->actor_erase_at->getTimestamp(),
        );
        $this->assertNull($user_event->reload()->actor_erase_at);
        $this->assertNull($other_organisation_event->reload()->actor_erase_at);
    }

    public function testDeleteFailsToRemoveAnAdminIfPasswordIsIncorrect(): void
    {
        /** @var string */
        $password = $this->fake('password');
        $user = $this->login([
            'password_hash' => models\User::passwordHash($password),
        ]);
        $member = UserFactory::create();
        $organisation = OrganisationFactory::create();
        $organisation->addMember($user, 'admin', 'support');
        $organisation->addMember($member, 'admin', 'support');

        $response = $this->appRun('POST', "/organisations/{$organisation->id}/members/{$member->id}/deletion", [
            'csrf_token' => $this->csrfToken(forms\organisations\DeleteMember::class),
            'password' => 'not the password',
        ]);

        $this->assertResponseCode($response, 400);
        $this->assertResponseContains($response, 'The password is incorrect.');
        $organisation = $organisation->reload();
        $this->assertTrue($organisation->hasAdmin($member));
    }

    public function testDeleteFailsIfMemberTriesToRemoveAnotherMember(): void
    {
        $user = $this->login();
        $member = UserFactory::create();
        $organisation = OrganisationFactory::create();
        $organisation->addMember($user, 'member', 'support');
        $organisation->addMember($member, 'member', 'support');

        $response = $this->appRun('POST', "/organisations/{$organisation->id}/members/{$member->id}/deletion", [
            'csrf_token' => $this->csrfToken(forms\organisations\DeleteMember::class),
        ]);

        $this->assertResponseCode($response, 403);
        $organisation = $organisation->reload();
        $this->assertTrue($organisation->hasMember($member));
    }

    public function testDeleteFailsIfUserIsNotMemberOfTheOrganisation(): void
    {
        $this->login();
        $admin = UserFactory::create();
        $member = UserFactory::create();
        $organisation = OrganisationFactory::create();
        $organisation->addMember($admin, 'admin', 'support');
        $organisation->addMember($member, 'member', 'support');

        $response = $this->appRun('POST', "/organisations/{$organisation->id}/members/{$member->id}/deletion", [
            'csrf_token' => $this->csrfToken(forms\organisations\DeleteMember::class),
        ]);

        $this->assertResponseCode($response, 403);
        $organisation = $organisation->reload();
        $this->assertTrue($organisation->hasMember($member));
    }

    public function testDeleteFailsToLeaveAsAdminIfPasswordIsIncorrect(): void
    {
        /** @var string */
        $password = $this->fake('password');
        $user = $this->login([
            'password_hash' => models\User::passwordHash($password),
        ]);
        $other_admin = UserFactory::create();
        $organisation = OrganisationFactory::create();
        $organisation->addMember($user, 'admin', 'support');
        $organisation->addMember($other_admin, 'admin', 'support');

        $response = $this->appRun('POST', "/organisations/{$organisation->id}/members/{$user->id}/deletion", [
            'csrf_token' => $this->csrfToken(forms\organisations\DeleteMember::class),
            'password' => 'not the password',
        ]);

        $this->assertResponseCode($response, 400);
        $this->assertResponseContains($response, 'The password is incorrect.');
        $organisation = $organisation->reload();
        $this->assertTrue($organisation->hasAdmin($user));
    }

    public function testDeleteFailsIfTheLastAdminDoesNotConfirm(): void
    {
        /** @var string */
        $password = $this->fake('password');
        $user = $this->login([
            'password_hash' => models\User::passwordHash($password),
        ]);
        $member = UserFactory::create();
        $organisation = OrganisationFactory::create();
        $organisation->addMember($user, 'admin', 'support');
        $organisation->addMember($member, 'member', 'support');

        $response = $this->appRun('POST', "/organisations/{$organisation->id}/members/{$user->id}/deletion", [
            'csrf_token' => $this->csrfToken(forms\organisations\DeleteMember::class),
            'password' => $password,
            'confirm' => false,
        ]);

        $this->assertResponseCode($response, 400);
        $this->assertResponseContains($response, 'You must confirm what will happen to the organisation.');
        $organisation = $organisation->reload();
        $this->assertTrue($organisation->hasAdmin($user));
    }

    public function testDeleteFailsIfTheOnlyMemberDoesNotConfirm(): void
    {
        $user = $this->login();
        $organisation = OrganisationFactory::create();
        $organisation->addMember($user, 'member', 'support');

        $response = $this->appRun('POST', "/organisations/{$organisation->id}/members/{$user->id}/deletion", [
            'csrf_token' => $this->csrfToken(forms\organisations\DeleteMember::class),
            'confirm' => false,
        ]);

        $this->assertResponseCode($response, 400);
        $this->assertResponseContains($response, 'You must confirm what will happen to the organisation.');
        $this->assertResponseContains($response, 'The organisation will soon be deleted with all its data');
        $organisation = $organisation->reload();
        $this->assertTrue($organisation->hasMember($user));
    }

    public function testDeleteFailsIfMemberBelongsToAnotherOrganisation(): void
    {
        $user = $this->login();
        $member = UserFactory::create();
        $organisation = OrganisationFactory::create();
        $organisation->addMember($user, 'admin', 'support');
        $other_organisation = OrganisationFactory::create();
        $other_organisation->addMember($member, 'member', 'support');

        $response = $this->appRun('POST', "/organisations/{$organisation->id}/members/{$member->id}/deletion", [
            'csrf_token' => $this->csrfToken(forms\organisations\DeleteMember::class),
        ]);

        $this->assertResponseCode($response, 404);
        $other_organisation = $other_organisation->reload();
        $this->assertTrue($other_organisation->hasMember($member));
    }

    public function testDeleteFailsIfCsrfIsInvalid(): void
    {
        $user = $this->login();
        $member = UserFactory::create();
        $organisation = OrganisationFactory::create();
        $organisation->addMember($user, 'admin', 'support');
        $organisation->addMember($member, 'member', 'support');

        $response = $this->appRun('POST', "/organisations/{$organisation->id}/members/{$member->id}/deletion", [
            'csrf_token' => 'not the token',
        ]);

        $this->assertResponseCode($response, 400);
        $this->assertResponseContains($response, 'A security verification failed');
        $organisation = $organisation->reload();
        $this->assertTrue($organisation->hasMember($member));
    }
}
