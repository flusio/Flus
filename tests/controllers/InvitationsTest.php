<?php

namespace App\controllers;

use App\forms;
use App\models;
use App\utils;
use tests\factories\CollectionFactory;
use tests\factories\InvitationFactory;
use tests\factories\OrganisationFactory;
use tests\factories\StreamFactory;
use tests\factories\UserFactory;

class InvitationsTest extends \PHPUnit\Framework\TestCase
{
    use \Minz\Tests\ApplicationHelper;
    use \Minz\Tests\CsrfHelper;
    use \Minz\Tests\InitializerHelper;
    use \Minz\Tests\ResponseAsserts;
    use \tests\FakerHelper;
    use \tests\LoginHelper;

    public function testIndexListsTheInvitationsSentToTheUser(): void
    {
        $this->login([
            'email' => 'alix@example.org',
        ]);
        $inviter = UserFactory::create();
        /** @var string */
        $collection_name = $this->fake('words', 3, true);
        $collection = CollectionFactory::create([
            'owner_id' => $inviter->owner()->id,
            'name' => $collection_name,
        ]);
        /** @var string */
        $stream_name = $this->fake('words', 3, true);
        $stream = StreamFactory::create([
            'owner_id' => $inviter->owner()->id,
            'name' => $stream_name,
        ]);
        /** @var string */
        $other_collection_name = $this->fake('words', 3, true);
        $other_collection = CollectionFactory::create([
            'owner_id' => $inviter->owner()->id,
            'name' => $other_collection_name,
        ]);
        /** @var string */
        $expired_collection_name = $this->fake('words', 3, true);
        $expired_collection = CollectionFactory::create([
            'owner_id' => $inviter->owner()->id,
            'name' => $expired_collection_name,
        ]);
        InvitationFactory::invite($inviter, 'alix@example.org', to: $collection);
        InvitationFactory::invite($inviter, 'alix@example.org', to: $stream);
        InvitationFactory::invite($inviter, 'charlie@example.org', to: $other_collection);
        InvitationFactory::invite($inviter, 'alix@example.org', to: $expired_collection, expired: true);

        $response = $this->appRun('GET', '/invitations');

        $this->assertResponseCode($response, 200);
        $this->assertResponseTemplateName($response, 'invitations/index.html.twig');
        $this->assertResponseContains($response, $collection_name);
        $this->assertResponseContains($response, $stream_name);
        $this->assertResponseNotContains($response, $other_collection_name);
        $this->assertResponseNotContains($response, $expired_collection_name);
    }

    public function testIndexRendersAMessageIfThereIsNoInvitation(): void
    {
        $this->login([
            'email' => 'alix@example.org',
        ]);

        $response = $this->appRun('GET', '/invitations');

        $this->assertResponseCode($response, 200);
        $this->assertResponseContains($response, 'No pending invitations.');
    }

    public function testIndexDoesNotListTheInvitationsIfUserIsNotValidated(): void
    {
        $this->login([
            'email' => 'alix@example.org',
            'created_at' => \Minz\Time::now(),
            'validated_at' => null,
        ]);
        $inviter = UserFactory::create();
        /** @var string */
        $collection_name = $this->fake('words', 3, true);
        $collection = CollectionFactory::create([
            'owner_id' => $inviter->owner()->id,
            'name' => $collection_name,
        ]);
        $invitation = InvitationFactory::invite($inviter, 'alix@example.org', to: $collection);

        $response = $this->appRun('GET', '/invitations');

        $this->assertResponseCode($response, 200);
        $this->assertResponseContains($response, 'You must validate your account to see the invitations');
        $this->assertResponseNotContains($response, $collection_name);
        $this->assertResponseNotContains($response, $invitation->token);
    }

    public function testIndexRedirectsToLoginIfNotConnected(): void
    {
        $response = $this->appRun('GET', '/invitations');

        $redirect_to = urlencode('/invitations');
        $this->assertResponseCode($response, 302, "/login?redirect_to={$redirect_to}");
    }

    public function testShowRendersCorrectly(): void
    {
        $this->login([
            'email' => 'alix@example.org',
        ]);
        /** @var string */
        $inviter_username = $this->fake('username');
        $inviter = UserFactory::create([
            'username' => $inviter_username,
        ]);
        /** @var string */
        $collection_name = $this->fake('words', 3, true);
        $collection = CollectionFactory::create([
            'owner_id' => $inviter->owner()->id,
            'name' => $collection_name,
        ]);
        $invitation = InvitationFactory::invite($inviter, 'alix@example.org', to: $collection);

        $response = $this->appRun('GET', "/invitations/{$invitation->token}");

        $this->assertResponseCode($response, 200);
        $this->assertResponseTemplateName($response, 'invitations/show.html.twig');
        $this->assertResponseContains($response, $inviter_username);
        $this->assertResponseContains($response, $collection_name);
        $this->assertResponseContains($response, "/invitations/{$invitation->token}/accept");
    }

    public function testShowRendersStreamInvitation(): void
    {
        $this->login([
            'email' => 'alix@example.org',
        ]);
        $inviter = UserFactory::create();
        /** @var string */
        $stream_name = $this->fake('words', 3, true);
        $stream = StreamFactory::create([
            'owner_id' => $inviter->owner()->id,
            'name' => $stream_name,
        ]);
        $invitation = InvitationFactory::invite($inviter, 'alix@example.org', to: $stream);

        $response = $this->appRun('GET', "/invitations/{$invitation->token}");

        $this->assertResponseCode($response, 200);
        $this->assertResponseContains($response, "invites you to access the stream “{$stream_name}”");
    }

    public function testShowRendersOrganisationInvitation(): void
    {
        $this->login([
            'email' => 'alix@example.org',
        ]);
        $inviter = UserFactory::create([
            'username' => 'Charlie Gature',
        ]);
        $organisation = OrganisationFactory::create([
            'name' => 'Flus Corp',
        ]);
        $organisation->addMember($inviter, 'admin', 'support');
        $invitation = InvitationFactory::invite($inviter, 'alix@example.org', to: $organisation);

        $response = $this->appRun('GET', "/invitations/{$invitation->token}");

        $this->assertResponseCode($response, 200);
        $this->assertResponseContains($response, 'Charlie Gature invites you to join the organisation “Flus Corp”.');
    }

    public function testShowDoesNotAllowToAcceptIfEmailDoesNotMatch(): void
    {
        $this->login([
            'email' => 'charlie@example.org',
        ]);
        $inviter = UserFactory::create();
        $collection = CollectionFactory::create([
            'owner_id' => $inviter->owner()->id,
        ]);
        $invitation = InvitationFactory::invite($inviter, 'alix@example.org', to: $collection);

        $response = $this->appRun('GET', "/invitations/{$invitation->token}");

        $this->assertResponseCode($response, 200);
        $this->assertResponseContains($response, 'This invitation has been sent to alix@example.org.');
        $this->assertResponseContains($response, 'Log out');
        $this->assertResponseNotContains($response, "/invitations/{$invitation->token}/accept");
    }

    public function testShowProposesToLogInOrRegisterIfNotConnected(): void
    {
        $inviter = UserFactory::create();
        /** @var string */
        $collection_name = $this->fake('words', 3, true);
        $collection = CollectionFactory::create([
            'owner_id' => $inviter->owner()->id,
            'name' => $collection_name,
        ]);
        $invitation = InvitationFactory::invite($inviter, 'alix@example.org', to: $collection);

        $response = $this->appRun('GET', "/invitations/{$invitation->token}");

        $this->assertResponseCode($response, 200);
        $this->assertResponseContains($response, $collection_name);
        $redirect_to = urlencode("/invitations/{$invitation->token}");
        $email = urlencode('alix@example.org');
        $this->assertResponseContains($response, "/login?email={$email}&amp;redirect_to={$redirect_to}");
        $this->assertResponseContains($response, "/registration?email={$email}&amp;redirect_to={$redirect_to}");
        $this->assertResponseNotContains($response, "/invitations/{$invitation->token}/accept");
    }

    public function testShowDoesNotProposeToRegisterIfRegistrationsAreClosed(): void
    {
        \App\Configuration::$application['registrations_opened'] = false;
        $inviter = UserFactory::create();
        $collection = CollectionFactory::create([
            'owner_id' => $inviter->owner()->id,
        ]);
        $invitation = InvitationFactory::invite($inviter, 'alix@example.org', to: $collection);

        $response = $this->appRun('GET', "/invitations/{$invitation->token}");

        $this->assertResponseCode($response, 200);
        $this->assertResponseContains($response, '/login?');
        $this->assertResponseNotContains($response, '/registration?');

        \App\Configuration::$application['registrations_opened'] = true;
    }

    public function testShowFailsIfTokenDoesNotExist(): void
    {
        $this->login();

        $response = $this->appRun('GET', '/invitations/not-a-token');

        $this->assertResponseCode($response, 404);
        $this->assertResponseTemplateName($response, 'invitations/invalid.html.twig');
        $this->assertResponseContains($response, 'This invitation is no longer valid.');
    }

    public function testShowFailsIfInvitationIsRefused(): void
    {
        $user = $this->login([
            'email' => 'alix@example.org',
        ]);
        $inviter = UserFactory::create();
        /** @var string */
        $collection_name = $this->fake('words', 3, true);
        $collection = CollectionFactory::create([
            'owner_id' => $inviter->owner()->id,
            'name' => $collection_name,
        ]);
        $invitation = InvitationFactory::invite($inviter, 'alix@example.org', to: $collection);
        $user->refuseInvitation($invitation);

        $response = $this->appRun('GET', "/invitations/{$invitation->token}");

        $this->assertResponseCode($response, 404);
        $this->assertResponseContains($response, 'This invitation is no longer valid.');
        $this->assertResponseNotContains($response, $collection_name);
    }

    public function testShowFailsIfTokenIsExpired(): void
    {
        $this->login([
            'email' => 'alix@example.org',
        ]);
        $inviter = UserFactory::create();
        /** @var string */
        $collection_name = $this->fake('words', 3, true);
        $collection = CollectionFactory::create([
            'owner_id' => $inviter->owner()->id,
            'name' => $collection_name,
        ]);
        $invitation = InvitationFactory::invite($inviter, 'alix@example.org', to: $collection, expired: true);

        $response = $this->appRun('GET', "/invitations/{$invitation->token}");

        $this->assertResponseCode($response, 404);
        $this->assertResponseContains($response, 'This invitation is no longer valid.');
        $this->assertResponseNotContains($response, $collection_name);
    }

    public function testAcceptSharesCollectionAndDeletesInvitation(): void
    {
        $user = $this->login([
            'email' => 'alix@example.org',
        ]);
        $inviter = UserFactory::create();
        /** @var string */
        $collection_name = $this->fake('words', 3, true);
        $collection = CollectionFactory::create([
            'owner_id' => $inviter->owner()->id,
            'name' => $collection_name,
        ]);
        $invitation = InvitationFactory::invite($inviter, 'alix@example.org', to: $collection);

        $response = $this->appRun('POST', "/invitations/{$invitation->token}/accept", [
            'csrf_token' => $this->csrfToken(forms\invitations\AcceptInvitation::class),
        ]);

        $this->assertResponseCode($response, 302, "/collections/{$collection->id}");
        $this->assertTrue($collection->sharedWith($user, 'read'));
        $this->assertFalse($collection->sharedWith($user, 'write'));
        $this->assertFalse(models\Invitation::exists($invitation->id));
        $this->assertFalse(models\Token::exists($invitation->token));
        $success = utils\Notification::popSuccess();
        $this->assertSame("You now have access to “{$collection_name}”.", $success);
    }

    public function testAcceptSharesStream(): void
    {
        $user = $this->login([
            'email' => 'alix@example.org',
        ]);
        $inviter = UserFactory::create();
        $stream = StreamFactory::create([
            'owner_id' => $inviter->owner()->id,
        ]);
        $invitation = InvitationFactory::invite($inviter, 'alix@example.org', to: $stream);

        $response = $this->appRun('POST', "/invitations/{$invitation->token}/accept", [
            'csrf_token' => $this->csrfToken(forms\invitations\AcceptInvitation::class),
        ]);

        $this->assertResponseCode($response, 302, "/streams/{$stream->id}");
        $this->assertTrue($stream->sharedWith($user));
        $this->assertFalse(models\Invitation::exists($invitation->id));
    }

    public function testAcceptMakesTheUserAMemberOfTheOrganisation(): void
    {
        $user = $this->login([
            'email' => 'alix@example.org',
        ]);
        $inviter = UserFactory::create();
        $organisation = OrganisationFactory::create([
            'name' => 'Flus Corp',
        ]);
        $organisation->addMember($inviter, 'admin', 'support');
        $invitation = InvitationFactory::invite($inviter, 'alix@example.org', to: $organisation);

        $response = $this->appRun('POST', "/invitations/{$invitation->token}/accept", [
            'csrf_token' => $this->csrfToken(forms\invitations\AcceptInvitation::class),
        ]);

        $this->assertResponseCode($response, 302, "/organisations/{$organisation->id}");
        $this->assertTrue($organisation->hasMember($user));
        $this->assertFalse($organisation->hasAdmin($user));
        $this->assertFalse(models\Invitation::exists($invitation->id));
        $success = utils\Notification::popSuccess();
        $this->assertSame('You are now a member of “Flus Corp”.', $success);
    }

    public function testAcceptRecordsAnEventIfTheUserJoinsAnOrganisation(): void
    {
        $user = $this->login([
            'email' => 'alix@example.org',
            'username' => 'Alix Hambourg',
        ]);
        $inviter = UserFactory::create();
        $organisation = OrganisationFactory::create();
        $organisation->addMember($inviter, 'admin', 'support');
        $invitation = InvitationFactory::invite($inviter, 'alix@example.org', to: $organisation);

        $response = $this->appRun('POST', "/invitations/{$invitation->token}/accept", [
            'csrf_token' => $this->csrfToken(forms\invitations\AcceptInvitation::class),
        ]);

        $this->assertResponseCode($response, 302, "/organisations/{$organisation->id}");
        $event = models\OrganisationEvent::requireBy([
            'organisation_id' => $organisation->id,
            'type' => 'member_added',
            'actor_user_id' => $user->id,
        ]);
        $this->assertSame(['via' => 'invitation'], $event->metadata);
        $this->assertSame('user', $event->actor_type);
        $this->assertSame('Alix Hambourg', $event->actor_label);
        $this->assertSame('user', $event->target_type);
        $this->assertSame($user->id, $event->target_user_id);
        $this->assertSame('Alix Hambourg', $event->target_label);
        $this->assertSame($invitation->id, $event->invitation_id);
    }

    public function testAcceptReplacesTheEmailByTheMemberInTheEventsOfTheInvitation(): void
    {
        $user = $this->login([
            'email' => 'alix@example.org',
            'username' => 'Alix Hambourg',
        ]);
        $inviter = UserFactory::create();
        $organisation = OrganisationFactory::create();
        $organisation->addMember($inviter, 'admin', 'support');
        $invitation = new models\Invitation($inviter, $organisation);
        $invitation->setEmail('alix@example.org');
        $organisation->sendInvitation($invitation, $inviter);

        $response = $this->appRun('POST', "/invitations/{$invitation->token}/accept", [
            'csrf_token' => $this->csrfToken(forms\invitations\AcceptInvitation::class),
        ]);

        $this->assertResponseCode($response, 302, "/organisations/{$organisation->id}");
        $event = models\OrganisationEvent::requireBy([
            'organisation_id' => $organisation->id,
            'type' => 'invitation_sent',
        ]);
        $this->assertSame('user', $event->target_type);
        $this->assertSame($user->id, $event->target_user_id);
        $this->assertSame('Alix Hambourg', $event->target_label);
        $this->assertNull($event->target_erase_at);
    }

    public function testAcceptKeepsAnExistingWriteAccess(): void
    {
        $user = $this->login([
            'email' => 'alix@example.org',
        ]);
        $inviter = UserFactory::create();
        $collection = CollectionFactory::create([
            'owner_id' => $inviter->owner()->id,
        ]);
        $invitation = InvitationFactory::invite($inviter, 'alix@example.org', to: $collection);
        $collection->shareWith($user, 'write');

        $response = $this->appRun('POST', "/invitations/{$invitation->token}/accept", [
            'csrf_token' => $this->csrfToken(forms\invitations\AcceptInvitation::class),
        ]);

        $this->assertResponseCode($response, 302, "/collections/{$collection->id}");
        $collection = $collection->reload();
        $this->assertTrue($collection->sharedWith($user, 'write'));
        $this->assertFalse(models\Invitation::exists($invitation->id));
    }

    public function testAcceptValidatesTheEmailOfTheUser(): void
    {
        $user = $this->login([
            'email' => 'alix@example.org',
            'created_at' => \Minz\Time::ago(1, 'week'),
            'validated_at' => null,
        ]);
        $inviter = UserFactory::create();
        $collection = CollectionFactory::create([
            'owner_id' => $inviter->owner()->id,
        ]);
        $invitation = InvitationFactory::invite($inviter, 'alix@example.org', to: $collection);

        $response = $this->appRun('POST', "/invitations/{$invitation->token}/accept", [
            'csrf_token' => $this->csrfToken(forms\invitations\AcceptInvitation::class),
        ]);

        $this->assertResponseCode($response, 302, "/collections/{$collection->id}");
        $user = $user->reload();
        $this->assertTrue($user->isEmailValidated());
        $this->assertTrue($collection->sharedWith($user));
    }

    public function testAcceptRedirectsToLoginIfNotConnected(): void
    {
        $user = UserFactory::create([
            'email' => 'alix@example.org',
        ]);
        $inviter = UserFactory::create();
        $collection = CollectionFactory::create([
            'owner_id' => $inviter->owner()->id,
        ]);
        $invitation = InvitationFactory::invite($inviter, 'alix@example.org', to: $collection);

        $response = $this->appRun('POST', "/invitations/{$invitation->token}/accept", [
            'csrf_token' => $this->csrfToken(forms\invitations\AcceptInvitation::class),
        ]);

        $this->assertResponseCode($response, 302, '/login?redirect_to=%2F');
        $this->assertFalse($collection->sharedWith($user));
        $this->assertTrue(models\Invitation::exists($invitation->id));
    }

    public function testAcceptFailsIfEmailDoesNotMatch(): void
    {
        $user = $this->login([
            'email' => 'charlie@example.org',
        ]);
        $inviter = UserFactory::create();
        $collection = CollectionFactory::create([
            'owner_id' => $inviter->owner()->id,
        ]);
        $invitation = InvitationFactory::invite($inviter, 'alix@example.org', to: $collection);

        $response = $this->appRun('POST', "/invitations/{$invitation->token}/accept", [
            'csrf_token' => $this->csrfToken(forms\invitations\AcceptInvitation::class),
        ]);

        $this->assertResponseCode($response, 403);
        $this->assertFalse($collection->sharedWith($user));
        $this->assertTrue(models\Invitation::exists($invitation->id));
    }

    public function testAcceptFailsIfTokenIsExpired(): void
    {
        $user = $this->login([
            'email' => 'alix@example.org',
        ]);
        $inviter = UserFactory::create();
        $collection = CollectionFactory::create([
            'owner_id' => $inviter->owner()->id,
        ]);
        $invitation = InvitationFactory::invite($inviter, 'alix@example.org', to: $collection, expired: true);

        $response = $this->appRun('POST', "/invitations/{$invitation->token}/accept", [
            'csrf_token' => $this->csrfToken(forms\invitations\AcceptInvitation::class),
        ]);

        $this->assertResponseCode($response, 404);
        $this->assertFalse($collection->sharedWith($user));
    }

    public function testAcceptFailsIfCsrfIsInvalid(): void
    {
        $user = $this->login([
            'email' => 'alix@example.org',
        ]);
        $inviter = UserFactory::create();
        $collection = CollectionFactory::create([
            'owner_id' => $inviter->owner()->id,
        ]);
        $invitation = InvitationFactory::invite($inviter, 'alix@example.org', to: $collection);

        $response = $this->appRun('POST', "/invitations/{$invitation->token}/accept", [
            'csrf_token' => 'not the token',
        ]);

        $this->assertResponseCode($response, 302, "/invitations/{$invitation->token}");
        $this->assertFalse($collection->sharedWith($user));
        $this->assertTrue(models\Invitation::exists($invitation->id));
        $error = utils\Notification::popError();
        $this->assertStringContainsString('A security verification failed', $error);
    }

    public function testRefuseInvalidatesInvitationWithoutDeletingIt(): void
    {
        $user = $this->login([
            'email' => 'alix@example.org',
        ]);
        $inviter = UserFactory::create();
        $collection = CollectionFactory::create([
            'owner_id' => $inviter->owner()->id,
        ]);
        $invitation = InvitationFactory::invite($inviter, 'alix@example.org', to: $collection);

        $response = $this->appRun('POST', "/invitations/{$invitation->token}/refuse", [
            'csrf_token' => $this->csrfToken(forms\invitations\RefuseInvitation::class),
        ]);

        $this->assertResponseCode($response, 302, '/');
        $this->assertFalse($collection->sharedWith($user));
        $this->assertTrue(models\Invitation::exists($invitation->id));
        $token = models\Token::require($invitation->token);
        $this->assertTrue($token->isInvalidated());
        $this->assertSame(0, $user->countReceivedInvitations());
    }

    public function testRefuseRedirectsToRedirectTo(): void
    {
        $this->login([
            'email' => 'alix@example.org',
        ]);
        $inviter = UserFactory::create();
        $collection = CollectionFactory::create([
            'owner_id' => $inviter->owner()->id,
        ]);
        $invitation = InvitationFactory::invite($inviter, 'alix@example.org', to: $collection);

        $response = $this->appRun('POST', "/invitations/{$invitation->token}/refuse", [
            'redirect_to' => '/invitations',
            'csrf_token' => $this->csrfToken(forms\invitations\RefuseInvitation::class),
        ]);

        $this->assertResponseCode($response, 302, '/invitations');
        $token = models\Token::require($invitation->token);
        $this->assertTrue($token->isInvalidated());
    }

    public function testRefuseFailsIfEmailDoesNotMatch(): void
    {
        $this->login([
            'email' => 'charlie@example.org',
        ]);
        $inviter = UserFactory::create();
        $collection = CollectionFactory::create([
            'owner_id' => $inviter->owner()->id,
        ]);
        $invitation = InvitationFactory::invite($inviter, 'alix@example.org', to: $collection);

        $response = $this->appRun('POST', "/invitations/{$invitation->token}/refuse", [
            'csrf_token' => $this->csrfToken(forms\invitations\RefuseInvitation::class),
        ]);

        $this->assertResponseCode($response, 403);
        $token = models\Token::require($invitation->token);
        $this->assertFalse($token->isInvalidated());
    }

    public function testRefuseFailsIfCsrfIsInvalid(): void
    {
        $this->login([
            'email' => 'alix@example.org',
        ]);
        $inviter = UserFactory::create();
        $collection = CollectionFactory::create([
            'owner_id' => $inviter->owner()->id,
        ]);
        $invitation = InvitationFactory::invite($inviter, 'alix@example.org', to: $collection);

        $response = $this->appRun('POST', "/invitations/{$invitation->token}/refuse", [
            'csrf_token' => 'not the token',
        ]);

        $this->assertResponseCode($response, 302, "/invitations/{$invitation->token}");
        $token = models\Token::require($invitation->token);
        $this->assertFalse($token->isInvalidated());
        $error = utils\Notification::popError();
        $this->assertStringContainsString('A security verification failed', $error);
    }
}
