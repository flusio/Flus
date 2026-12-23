<?php

namespace App\controllers\organisations;

use App\forms;
use App\models;
use App\utils;
use tests\factories\InvitationFactory;
use tests\factories\OrganisationFactory;
use tests\factories\UserFactory;

class InvitationsTest extends \PHPUnit\Framework\TestCase
{
    use \Minz\Tests\ApplicationHelper;
    use \Minz\Tests\CsrfHelper;
    use \Minz\Tests\InitializerHelper;
    use \Minz\Tests\MailerAsserts;
    use \Minz\Tests\ResponseAsserts;
    use \Minz\Tests\TimeHelper;
    use \tests\LoginHelper;

    public function testCreateCreatesInvitationAndSendsEmail(): void
    {
        $user = $this->login();
        $organisation = OrganisationFactory::create([
            'name' => 'Flus Corp',
        ]);
        $organisation->addMember($user, 'admin', 'support');

        $response = $this->appRun('POST', "/organisations/{$organisation->id}/invitations", [
            'email' => 'charlie@example.org',
            'csrf_token' => $this->csrfToken(forms\invitations\Invite::class),
        ]);

        $this->assertResponseCode($response, 302, "/organisations/{$organisation->id}/members");
        $success = utils\Notification::popSuccess();
        $this->assertSame('Invitation sent to charlie@example.org.', $success);
        $invitation = models\Invitation::take();
        $this->assertNotNull($invitation);
        $this->assertSame('charlie@example.org', $invitation->email);
        $this->assertSame($user->id, $invitation->user_id);
        $this->assertSame($organisation->id, $invitation->organisation_id);
        $this->assertSame(1, models\SentEmail::count());
        $this->assertEmailsCount(1);
        $email = \Minz\Tests\Mailer::take();
        $this->assertNotNull($email);
        $this->assertEmailContainsTo($email, 'charlie@example.org');
        $this->assertEmailContainsBody($email, "/invitations/{$invitation->token}");
        $this->assertEmailContainsBody($email, 'invites you to join an organisation');
        $this->assertStringNotContainsString('Flus Corp', $email->Body);
    }

    public function testCreateRecordsAnEvent(): void
    {
        $this->freeze();
        $user = $this->login();
        $organisation = OrganisationFactory::create();
        $organisation->addMember($user, 'admin', 'support');

        $response = $this->appRun('POST', "/organisations/{$organisation->id}/invitations", [
            'email' => 'charlie@example.org',
            'csrf_token' => $this->csrfToken(forms\invitations\Invite::class),
        ]);

        $this->assertResponseCode($response, 302, "/organisations/{$organisation->id}/members");
        $invitation = models\Invitation::take();
        $this->assertNotNull($invitation);
        $event = models\OrganisationEvent::requireBy([
            'organisation_id' => $organisation->id,
            'type' => 'invitation_sent',
        ]);
        $this->assertSame($user->id, $event->actor_user_id);
        $this->assertSame('email', $event->target_type);
        $this->assertNull($event->target_user_id);
        $this->assertSame('charlie@example.org', $event->target_label);
        $this->assertSame($invitation->id, $event->invitation_id);
        // The email is erased one month after the invitation expired.
        $this->assertNotNull($event->target_erase_at);
        $this->assertSame(
            $invitation->expiredAt()->modify('+1 month')->getTimestamp(),
            $event->target_erase_at->getTimestamp(),
        );
    }

    public function testCreateRedirectsToLoginIfNotConnected(): void
    {
        $organisation = OrganisationFactory::create();

        $response = $this->appRun('POST', "/organisations/{$organisation->id}/invitations", [
            'email' => 'charlie@example.org',
            'csrf_token' => $this->csrfToken(forms\invitations\Invite::class),
        ]);

        $this->assertResponseCode($response, 302, '/login?redirect_to=%2F');
        $this->assertSame(0, models\Invitation::count());
        $this->assertEmailsCount(0);
    }

    public function testCreateFailsIfUserIsNotAdminOfTheOrganisation(): void
    {
        $user = $this->login();
        $organisation = OrganisationFactory::create();
        $organisation->addMember($user, 'member', 'support');

        $response = $this->appRun('POST', "/organisations/{$organisation->id}/invitations", [
            'email' => 'charlie@example.org',
            'csrf_token' => $this->csrfToken(forms\invitations\Invite::class),
        ]);

        $this->assertResponseCode($response, 403);
        $this->assertSame(0, models\Invitation::count());
        $this->assertEmailsCount(0);
    }

    public function testCreateFailsIfAnInvitationIsAlreadyPending(): void
    {
        $user = $this->login();
        $organisation = OrganisationFactory::create();
        $organisation->addMember($user, 'admin', 'support');
        InvitationFactory::invite($user, 'charlie@example.org', to: $organisation);

        $response = $this->appRun('POST', "/organisations/{$organisation->id}/invitations", [
            'email' => 'charlie@example.org',
            'csrf_token' => $this->csrfToken(forms\invitations\Invite::class),
        ]);

        $this->assertResponseCode($response, 400);
        $this->assertResponseContains($response, 'An invitation is already pending for this address.');
        $this->assertSame(1, models\Invitation::count());
        $this->assertEmailsCount(0);
    }

    public function testCreateFailsIfARefusedInvitationIsStillPending(): void
    {
        $user = $this->login();
        $recipient = UserFactory::create([
            'email' => 'charlie@example.org',
        ]);
        $organisation = OrganisationFactory::create();
        $organisation->addMember($user, 'admin', 'support');
        $invitation = InvitationFactory::invite($user, 'charlie@example.org', to: $organisation);
        $recipient->refuseInvitation($invitation);

        $response = $this->appRun('POST', "/organisations/{$organisation->id}/invitations", [
            'email' => 'charlie@example.org',
            'csrf_token' => $this->csrfToken(forms\invitations\Invite::class),
        ]);

        $this->assertResponseCode($response, 400);
        $this->assertResponseContains($response, 'An invitation is already pending for this address.');
        $this->assertSame(1, models\Invitation::count());
        $this->assertEmailsCount(0);
    }

    public function testCreateFailsIfThePersonIsAlreadyMember(): void
    {
        $user = $this->login();
        $member = UserFactory::create([
            'email' => 'charlie@example.org',
        ]);
        $organisation = OrganisationFactory::create();
        $organisation->addMember($user, 'admin', 'support');
        $organisation->addMember($member, 'member', 'support');

        $response = $this->appRun('POST', "/organisations/{$organisation->id}/invitations", [
            'email' => 'charlie@example.org',
            'csrf_token' => $this->csrfToken(forms\invitations\Invite::class),
        ]);

        $this->assertResponseCode($response, 400);
        $this->assertResponseContains($response, 'This person already has access.');
        $this->assertSame(0, models\Invitation::count());
        $this->assertEmailsCount(0);
    }

    public function testResendRenewsTokenAndSendsEmail(): void
    {
        $user = $this->login();
        $organisation = OrganisationFactory::create([
            'name' => 'Flus Corp',
        ]);
        $organisation->addMember($user, 'admin', 'support');
        $invitation = InvitationFactory::invite($user, 'charlie@example.org', to: $organisation);
        $previous_token = $invitation->token;

        $response = $this->appRun(
            'POST',
            "/organisations/{$organisation->id}/invitations/{$invitation->id}/resend",
            [
                'csrf_token' => $this->csrfToken(forms\invitations\ResendInvitation::class),
            ],
        );

        $this->assertResponseCode($response, 302, "/organisations/{$organisation->id}/members");
        $invitation = $invitation->reload();
        $this->assertNotSame($previous_token, $invitation->token);
        $this->assertFalse(models\Token::exists($previous_token));
        $this->assertEmailsCount(1);
        $email = \Minz\Tests\Mailer::take();
        $this->assertNotNull($email);
        $this->assertEmailContainsTo($email, 'charlie@example.org');
        $this->assertEmailContainsBody($email, "/invitations/{$invitation->token}");
        $this->assertEmailContainsBody($email, 'invites you to join an organisation');
        $this->assertStringNotContainsString('Flus Corp', $email->Body);
    }

    public function testResendRecordsAnEventAndPostponesTheErasureOfTheEmail(): void
    {
        $user = $this->login();
        $organisation = OrganisationFactory::create();
        $organisation->addMember($user, 'admin', 'support');
        $sent_at = \Minz\Time::ago(3, 'days');
        $resent_at = \Minz\Time::now();
        $this->freeze($sent_at);
        $invitation = new models\Invitation($user, $organisation);
        $invitation->setEmail('charlie@example.org');
        $organisation->sendInvitation($invitation, $user);
        $this->freeze($resent_at);

        $response = $this->appRun(
            'POST',
            "/organisations/{$organisation->id}/invitations/{$invitation->id}/resend",
            [
                'csrf_token' => $this->csrfToken(forms\invitations\ResendInvitation::class),
            ],
        );

        $this->assertResponseCode($response, 302, "/organisations/{$organisation->id}/members");
        $invitation = $invitation->reload();
        $erase_at = $invitation->expiredAt()->modify('+1 month');
        $resent_event = models\OrganisationEvent::requireBy([
            'organisation_id' => $organisation->id,
            'type' => 'invitation_resent',
        ]);
        $this->assertSame($user->id, $resent_event->actor_user_id);
        $this->assertSame('email', $resent_event->target_type);
        $this->assertSame('charlie@example.org', $resent_event->target_label);
        $this->assertSame($invitation->id, $resent_event->invitation_id);
        $this->assertNotNull($resent_event->target_erase_at);
        $this->assertSame($erase_at->getTimestamp(), $resent_event->target_erase_at->getTimestamp());
        $sent_event = models\OrganisationEvent::requireBy([
            'organisation_id' => $organisation->id,
            'type' => 'invitation_sent',
        ]);
        $this->assertNotNull($sent_event->target_erase_at);
        $this->assertSame($erase_at->getTimestamp(), $sent_event->target_erase_at->getTimestamp());
    }

    public function testResendMakesARefusedInvitationValidAgain(): void
    {
        $user = $this->login();
        $recipient = UserFactory::create([
            'email' => 'charlie@example.org',
        ]);
        $organisation = OrganisationFactory::create();
        $organisation->addMember($user, 'admin', 'support');
        $invitation = InvitationFactory::invite($user, 'charlie@example.org', to: $organisation);
        $recipient->refuseInvitation($invitation);

        $response = $this->appRun(
            'POST',
            "/organisations/{$organisation->id}/invitations/{$invitation->id}/resend",
            [
                'csrf_token' => $this->csrfToken(forms\invitations\ResendInvitation::class),
            ],
        );

        $this->assertResponseCode($response, 302, "/organisations/{$organisation->id}/members");
        $this->assertSame(1, $recipient->countReceivedInvitations());
        $this->assertEmailsCount(1);
    }

    public function testResendFailsIfUserIsNotAdminOfTheOrganisation(): void
    {
        $user = $this->login();
        $admin = UserFactory::create();
        $organisation = OrganisationFactory::create();
        $organisation->addMember($admin, 'admin', 'support');
        $organisation->addMember($user, 'member', 'support');
        $invitation = InvitationFactory::invite($admin, 'charlie@example.org', to: $organisation);
        $previous_token = $invitation->token;

        $response = $this->appRun(
            'POST',
            "/organisations/{$organisation->id}/invitations/{$invitation->id}/resend",
            [
                'csrf_token' => $this->csrfToken(forms\invitations\ResendInvitation::class),
            ],
        );

        $this->assertResponseCode($response, 403);
        $invitation = $invitation->reload();
        $this->assertSame($previous_token, $invitation->token);
        $this->assertEmailsCount(0);
    }

    public function testResendFailsIfInvitationConcernsAnotherOrganisation(): void
    {
        $user = $this->login();
        $other_admin = UserFactory::create();
        $organisation = OrganisationFactory::create();
        $organisation->addMember($user, 'admin', 'support');
        $other_organisation = OrganisationFactory::create();
        $other_organisation->addMember($other_admin, 'admin', 'support');
        $invitation = InvitationFactory::invite($other_admin, 'charlie@example.org', to: $other_organisation);
        $previous_token = $invitation->token;

        $response = $this->appRun(
            'POST',
            "/organisations/{$organisation->id}/invitations/{$invitation->id}/resend",
            [
                'csrf_token' => $this->csrfToken(forms\invitations\ResendInvitation::class),
            ],
        );

        $this->assertResponseCode($response, 404);
        $invitation = $invitation->reload();
        $this->assertSame($previous_token, $invitation->token);
        $this->assertEmailsCount(0);
    }

    public function testCancelDeletesInvitation(): void
    {
        $user = $this->login();
        $organisation = OrganisationFactory::create();
        $organisation->addMember($user, 'admin', 'support');
        $invitation = InvitationFactory::invite($user, 'charlie@example.org', to: $organisation);

        $response = $this->appRun(
            'POST',
            "/organisations/{$organisation->id}/invitations/{$invitation->id}/cancel",
            [
                'csrf_token' => $this->csrfToken(forms\invitations\CancelInvitation::class),
            ],
        );

        $this->assertResponseCode($response, 302, "/organisations/{$organisation->id}/members");
        $this->assertFalse(models\Invitation::exists($invitation->id));
        $this->assertFalse(models\Token::exists($invitation->token));
    }

    public function testCancelRecordsAnEventAndSchedulesTheErasureOfTheEmail(): void
    {
        $this->freeze();
        $user = $this->login();
        $organisation = OrganisationFactory::create();
        $organisation->addMember($user, 'admin', 'support');
        $invitation = new models\Invitation($user, $organisation);
        $invitation->setEmail('charlie@example.org');
        $organisation->sendInvitation($invitation, $user);

        $response = $this->appRun(
            'POST',
            "/organisations/{$organisation->id}/invitations/{$invitation->id}/cancel",
            [
                'csrf_token' => $this->csrfToken(forms\invitations\CancelInvitation::class),
            ],
        );

        $this->assertResponseCode($response, 302, "/organisations/{$organisation->id}/members");
        $erase_at = \Minz\Time::fromNow(1, 'month');
        $cancelled_event = models\OrganisationEvent::requireBy([
            'organisation_id' => $organisation->id,
            'type' => 'invitation_cancelled',
        ]);
        $this->assertSame($user->id, $cancelled_event->actor_user_id);
        $this->assertSame('email', $cancelled_event->target_type);
        $this->assertSame('charlie@example.org', $cancelled_event->target_label);
        $this->assertSame($invitation->id, $cancelled_event->invitation_id);
        $this->assertNotNull($cancelled_event->target_erase_at);
        $this->assertSame($erase_at->getTimestamp(), $cancelled_event->target_erase_at->getTimestamp());
        $sent_event = models\OrganisationEvent::requireBy([
            'organisation_id' => $organisation->id,
            'type' => 'invitation_sent',
        ]);
        $this->assertNotNull($sent_event->target_erase_at);
        $this->assertSame($erase_at->getTimestamp(), $sent_event->target_erase_at->getTimestamp());
    }

    public function testCancelFailsIfUserIsNotAdminOfTheOrganisation(): void
    {
        $user = $this->login();
        $admin = UserFactory::create();
        $organisation = OrganisationFactory::create();
        $organisation->addMember($admin, 'admin', 'support');
        $organisation->addMember($user, 'member', 'support');
        $invitation = InvitationFactory::invite($admin, 'charlie@example.org', to: $organisation);

        $response = $this->appRun(
            'POST',
            "/organisations/{$organisation->id}/invitations/{$invitation->id}/cancel",
            [
                'csrf_token' => $this->csrfToken(forms\invitations\CancelInvitation::class),
            ],
        );

        $this->assertResponseCode($response, 403);
        $this->assertTrue(models\Invitation::exists($invitation->id));
    }

    public function testCancelFailsIfInvitationConcernsAnotherOrganisation(): void
    {
        $user = $this->login();
        $other_admin = UserFactory::create();
        $organisation = OrganisationFactory::create();
        $organisation->addMember($user, 'admin', 'support');
        $other_organisation = OrganisationFactory::create();
        $other_organisation->addMember($other_admin, 'admin', 'support');
        $invitation = InvitationFactory::invite($other_admin, 'charlie@example.org', to: $other_organisation);

        $response = $this->appRun(
            'POST',
            "/organisations/{$organisation->id}/invitations/{$invitation->id}/cancel",
            [
                'csrf_token' => $this->csrfToken(forms\invitations\CancelInvitation::class),
            ],
        );

        $this->assertResponseCode($response, 404);
        $this->assertTrue(models\Invitation::exists($invitation->id));
    }
}
