<?php

namespace App\controllers\collections;

use App\forms;
use App\models;
use App\utils;
use tests\factories\CollectionFactory;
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
    use \tests\FakerHelper;
    use \tests\LoginHelper;

    public function testCreateCreatesInvitationAndSendsEmail(): void
    {
        $this->freeze();
        /** @var string */
        $username = $this->fake('username');
        $user = $this->login([
            'username' => $username,
        ]);
        /** @var string */
        $collection_name = $this->fake('words', 3, true);
        $collection = CollectionFactory::create([
            'owner_id' => $user->owner()->id,
            'name' => $collection_name,
        ]);

        $response = $this->appRun('POST', "/collections/{$collection->id}/invitations", [
            'email' => ' Alix@Example.org ',
            'csrf_token' => $this->csrfToken(forms\invitations\Invite::class),
        ]);

        $this->assertResponseCode($response, 302, "/collections/{$collection->id}/shares");
        $success = utils\Notification::popSuccess();
        $this->assertSame('Invitation sent to alix@example.org.', $success);
        $invitation = models\Invitation::take();
        $this->assertNotNull($invitation);
        $this->assertSame('alix@example.org', $invitation->email);
        $this->assertSame($user->id, $invitation->user_id);
        $this->assertSame($collection->id, $invitation->collection_id);
        $this->assertNull($invitation->stream_id);
        $this->assertSame(
            \Minz\Time::fromNow(7, 'days')->getTimestamp(),
            $invitation->expiredAt()->getTimestamp(),
        );
        $this->assertSame(1, models\SentEmail::count());
        $this->assertEmailsCount(1);
        $email = \Minz\Tests\Mailer::take();
        $this->assertNotNull($email);
        $this->assertEmailSubject($email, "{$username} invites you on Flus");
        $this->assertEmailContainsTo($email, 'alix@example.org');
        $this->assertEmailContainsBody($email, "/invitations/{$invitation->token}");
        $this->assertEmailContainsBody($email, 'invites you to access a collection');
        $this->assertStringNotContainsString($collection_name, $email->Body);
    }

    public function testCreateWorksIfEmailMatchesAnAccountWithoutAccess(): void
    {
        $user = $this->login();
        $other_user = UserFactory::create();
        $collection = CollectionFactory::create([
            'owner_id' => $user->owner()->id,
        ]);

        $response = $this->appRun('POST', "/collections/{$collection->id}/invitations", [
            'email' => $other_user->email,
            'csrf_token' => $this->csrfToken(forms\invitations\Invite::class),
        ]);

        $this->assertResponseCode($response, 302, "/collections/{$collection->id}/shares");
        $success = utils\Notification::popSuccess();
        $this->assertSame("Invitation sent to {$other_user->email}.", $success);
        $this->assertSame(1, models\Invitation::count());
        $this->assertEmailsCount(1);
    }

    public function testCreateWorksIfCollectionIsSharedWithWriteAccess(): void
    {
        $user = $this->login();
        $other_user = UserFactory::create();
        $collection = CollectionFactory::create([
            'owner_id' => $other_user->owner()->id,
        ]);
        $collection->shareWith($user, 'write');

        $response = $this->appRun('POST', "/collections/{$collection->id}/invitations", [
            'email' => 'alix@example.org',
            'csrf_token' => $this->csrfToken(forms\invitations\Invite::class),
        ]);

        $this->assertResponseCode($response, 302, "/collections/{$collection->id}/shares");
        $invitation = models\Invitation::take();
        $this->assertNotNull($invitation);
        $this->assertSame($user->id, $invitation->user_id);
    }

    public function testCreateWorksIfAnExpiredInvitationExistsForTheEmail(): void
    {
        $user = $this->login();
        $collection = CollectionFactory::create([
            'owner_id' => $user->owner()->id,
        ]);
        InvitationFactory::invite($user, 'alix@example.org', to: $collection, expired: true);

        $response = $this->appRun('POST', "/collections/{$collection->id}/invitations", [
            'email' => 'alix@example.org',
            'csrf_token' => $this->csrfToken(forms\invitations\Invite::class),
        ]);

        $this->assertResponseCode($response, 302, "/collections/{$collection->id}/shares");
        $this->assertSame(2, models\Invitation::count());
        $this->assertEmailsCount(1);
    }

    public function testCreateWorksIfTheLimitWasReachedMoreThanADayAgo(): void
    {
        $user = $this->login();
        $collection = CollectionFactory::create([
            'owner_id' => $user->owner()->id,
        ]);
        $yesterday = \Minz\Time::ago(25, 'hours');
        foreach (range(1, 20) as $index) {
            $sent_email = new models\SentEmail($user, 'invitation');
            $sent_email->created_at = $yesterday;
            $sent_email->save();
        }

        $response = $this->appRun('POST', "/collections/{$collection->id}/invitations", [
            'email' => 'alix@example.org',
            'csrf_token' => $this->csrfToken(forms\invitations\Invite::class),
        ]);

        $this->assertResponseCode($response, 302, "/collections/{$collection->id}/shares");
        $this->assertSame(1, models\Invitation::count());
    }

    public function testCreateRedirectsToLoginIfNotConnected(): void
    {
        $user = UserFactory::create();
        $collection = CollectionFactory::create([
            'owner_id' => $user->owner()->id,
        ]);

        $response = $this->appRun('POST', "/collections/{$collection->id}/invitations", [
            'email' => 'alix@example.org',
            'csrf_token' => $this->csrfToken(forms\invitations\Invite::class),
        ]);

        $this->assertResponseCode($response, 302, '/login?redirect_to=%2F');
        $this->assertSame(0, models\Invitation::count());
    }

    public function testCreateFailsIfCollectionDoesNotExist(): void
    {
        $this->login();

        $response = $this->appRun('POST', '/collections/not-an-id/invitations', [
            'email' => 'alix@example.org',
            'csrf_token' => $this->csrfToken(forms\invitations\Invite::class),
        ]);

        $this->assertResponseCode($response, 404);
        $this->assertSame(0, models\Invitation::count());
    }

    public function testCreateFailsIfCollectionIsNotShared(): void
    {
        $this->login();
        $other_user = UserFactory::create();
        $collection = CollectionFactory::create([
            'owner_id' => $other_user->owner()->id,
            'is_public' => true,
        ]);

        $response = $this->appRun('POST', "/collections/{$collection->id}/invitations", [
            'email' => 'alix@example.org',
            'csrf_token' => $this->csrfToken(forms\invitations\Invite::class),
        ]);

        $this->assertResponseCode($response, 403);
        $this->assertSame(0, models\Invitation::count());
    }

    public function testCreateFailsIfCollectionIsOwnedByOrganisation(): void
    {
        $user = $this->login([
            'validated_at' => \Minz\Time::now(),
        ]);
        $organisation = OrganisationFactory::create();
        $organisation->addMember($user, 'admin', 'support');
        $collection = CollectionFactory::create([
            'owner_id' => $organisation->defaultTeam()->owner()->id,
        ]);

        $response = $this->appRun('POST', "/collections/{$collection->id}/invitations", [
            'email' => 'alix@example.org',
            'csrf_token' => $this->csrfToken(forms\invitations\Invite::class),
        ]);

        $this->assertResponseCode($response, 403);
        $this->assertSame(0, models\Invitation::count());
    }

    public function testCreateFailsIfCollectionIsSharedWithReadAccess(): void
    {
        $user = $this->login();
        $other_user = UserFactory::create();
        $collection = CollectionFactory::create([
            'owner_id' => $other_user->owner()->id,
        ]);
        $collection->shareWith($user, 'read');

        $response = $this->appRun('POST', "/collections/{$collection->id}/invitations", [
            'email' => 'alix@example.org',
            'csrf_token' => $this->csrfToken(forms\invitations\Invite::class),
        ]);

        $this->assertResponseCode($response, 403);
        $this->assertSame(0, models\Invitation::count());
    }

    public function testCreateFailsIfCsrfIsInvalid(): void
    {
        $user = $this->login();
        $collection = CollectionFactory::create([
            'owner_id' => $user->owner()->id,
        ]);

        $response = $this->appRun('POST', "/collections/{$collection->id}/invitations", [
            'email' => 'alix@example.org',
            'csrf_token' => 'not the token',
        ]);

        $this->assertResponseCode($response, 400);
        $this->assertResponseContains($response, 'A security verification failed');
        $this->assertSame(0, models\Invitation::count());
        $this->assertEmailsCount(0);
    }

    public function testCreateFailsIfUserIsNotValidated(): void
    {
        $user = $this->login([
            'created_at' => \Minz\Time::now(),
            'validated_at' => null,
        ]);
        $collection = CollectionFactory::create([
            'owner_id' => $user->owner()->id,
        ]);

        $response = $this->appRun('POST', "/collections/{$collection->id}/invitations", [
            'email' => 'alix@example.org',
            'csrf_token' => $this->csrfToken(forms\invitations\Invite::class),
        ]);

        $this->assertResponseCode($response, 400);
        $this->assertResponseContains($response, 'You must validate your account before inviting people.');
        $this->assertSame(0, models\Invitation::count());
        $this->assertEmailsCount(0);
    }

    public function testCreateFailsIfEmailIsInvalid(): void
    {
        $user = $this->login();
        $collection = CollectionFactory::create([
            'owner_id' => $user->owner()->id,
        ]);

        $response = $this->appRun('POST', "/collections/{$collection->id}/invitations", [
            'email' => 'not an email',
            'csrf_token' => $this->csrfToken(forms\invitations\Invite::class),
        ]);

        $this->assertResponseCode($response, 400);
        $this->assertResponseContains($response, 'The address email is invalid.');
        $this->assertSame(0, models\Invitation::count());
        $this->assertEmailsCount(0);
    }

    public function testCreateFailsIfEmailIsTheEmailOfTheUser(): void
    {
        $user = $this->login();
        $collection = CollectionFactory::create([
            'owner_id' => $user->owner()->id,
        ]);

        $response = $this->appRun('POST', "/collections/{$collection->id}/invitations", [
            'email' => $user->email,
            'csrf_token' => $this->csrfToken(forms\invitations\Invite::class),
        ]);

        $this->assertResponseCode($response, 400);
        $this->assertResponseContains($response, 'You can’t invite yourself.');
        $this->assertSame(0, models\Invitation::count());
        $this->assertEmailsCount(0);
    }

    public function testCreateFailsIfAnInvitationIsAlreadyPending(): void
    {
        $user = $this->login();
        $collection = CollectionFactory::create([
            'owner_id' => $user->owner()->id,
        ]);
        InvitationFactory::invite($user, 'alix@example.org', to: $collection);

        $response = $this->appRun('POST', "/collections/{$collection->id}/invitations", [
            'email' => 'alix@example.org',
            'csrf_token' => $this->csrfToken(forms\invitations\Invite::class),
        ]);

        $this->assertResponseCode($response, 400);
        $this->assertResponseContains($response, 'An invitation is already pending for this address.');
        $this->assertSame(1, models\Invitation::count());
        $this->assertEmailsCount(0);
    }

    public function testCreateFailsIfThePersonAlreadyHasAccess(): void
    {
        $user = $this->login();
        $other_user = UserFactory::create();
        $collection = CollectionFactory::create([
            'owner_id' => $user->owner()->id,
        ]);
        $collection->shareWith($other_user, 'read');

        $response = $this->appRun('POST', "/collections/{$collection->id}/invitations", [
            'email' => $other_user->email,
            'csrf_token' => $this->csrfToken(forms\invitations\Invite::class),
        ]);

        $this->assertResponseCode($response, 400);
        $this->assertResponseContains($response, 'This person already has access.');
        $this->assertSame(0, models\Invitation::count());
        $this->assertEmailsCount(0);
    }

    public function testCreateFailsIfThePersonIsTheOwner(): void
    {
        $user = $this->login();
        $other_user = UserFactory::create();
        $collection = CollectionFactory::create([
            'owner_id' => $other_user->owner()->id,
        ]);
        $collection->shareWith($user, 'write');

        $response = $this->appRun('POST', "/collections/{$collection->id}/invitations", [
            'email' => $other_user->email,
            'csrf_token' => $this->csrfToken(forms\invitations\Invite::class),
        ]);

        $this->assertResponseCode($response, 400);
        $this->assertResponseContains($response, 'This person already has access.');
        $this->assertSame(0, models\Invitation::count());
        $this->assertEmailsCount(0);
    }

    public function testCreateFailsIfTheLimitPerDayIsReached(): void
    {
        $user = $this->login();
        $collection = CollectionFactory::create([
            'owner_id' => $user->owner()->id,
        ]);
        foreach (range(1, 20) as $index) {
            $sent_email = new models\SentEmail($user, 'invitation');
            $sent_email->save();
        }

        $response = $this->appRun('POST', "/collections/{$collection->id}/invitations", [
            'email' => 'alix@example.org',
            'csrf_token' => $this->csrfToken(forms\invitations\Invite::class),
        ]);

        $this->assertResponseCode($response, 400);
        $this->assertResponseContains(
            $response,
            'You have reached the limit of 20 invitations per day. Try again tomorrow.'
        );
        $this->assertSame(0, models\Invitation::count());
        $this->assertEmailsCount(0);
    }

    public function testResendRenewsTokenAndSendsEmail(): void
    {
        $user = $this->login();
        $other_user = UserFactory::create();
        $collection = CollectionFactory::create([
            'owner_id' => $user->owner()->id,
        ]);
        $collection->shareWith($other_user, 'write');
        $invitation = InvitationFactory::invite($other_user, 'alix@example.org', to: $collection);
        $previous_token = $invitation->token;

        $response = $this->appRun('POST', "/collections/{$collection->id}/invitations/{$invitation->id}/resend", [
            'csrf_token' => $this->csrfToken(forms\invitations\ResendInvitation::class),
        ]);

        $this->assertResponseCode($response, 302, "/collections/{$collection->id}/shares");
        $success = utils\Notification::popSuccess();
        $this->assertSame('Invitation sent again to alix@example.org.', $success);
        $invitation = $invitation->reload();
        $this->assertNotSame($previous_token, $invitation->token);
        $this->assertFalse(models\Token::exists($previous_token));
        $this->assertSame($user->id, $invitation->user_id);
        $this->assertSame(1, models\SentEmail::count());
        $this->assertEmailsCount(1);
        $email = \Minz\Tests\Mailer::take();
        $this->assertNotNull($email);
        $this->assertEmailContainsTo($email, 'alix@example.org');
        $this->assertEmailContainsBody($email, "/invitations/{$invitation->token}");
    }

    public function testResendRedirectsToLoginIfNotConnected(): void
    {
        $user = UserFactory::create();
        $collection = CollectionFactory::create([
            'owner_id' => $user->owner()->id,
        ]);
        $invitation = InvitationFactory::invite($user, 'alix@example.org', to: $collection);
        $previous_token = $invitation->token;

        $response = $this->appRun('POST', "/collections/{$collection->id}/invitations/{$invitation->id}/resend", [
            'csrf_token' => $this->csrfToken(forms\invitations\ResendInvitation::class),
        ]);

        $this->assertResponseCode($response, 302, '/login?redirect_to=%2F');
        $invitation = $invitation->reload();
        $this->assertSame($previous_token, $invitation->token);
        $this->assertEmailsCount(0);
    }

    public function testResendFailsIfInvitationConcernsAnotherCollection(): void
    {
        $user = $this->login();
        $other_user = UserFactory::create();
        $collection = CollectionFactory::create([
            'owner_id' => $user->owner()->id,
        ]);
        $other_collection = CollectionFactory::create([
            'owner_id' => $other_user->owner()->id,
        ]);
        $invitation = InvitationFactory::invite($other_user, 'alix@example.org', to: $other_collection);
        $previous_token = $invitation->token;

        $response = $this->appRun('POST', "/collections/{$collection->id}/invitations/{$invitation->id}/resend", [
            'csrf_token' => $this->csrfToken(forms\invitations\ResendInvitation::class),
        ]);

        $this->assertResponseCode($response, 404);
        $invitation = $invitation->reload();
        $this->assertSame($previous_token, $invitation->token);
        $this->assertEmailsCount(0);
    }

    public function testResendFailsIfCollectionIsSharedWithReadAccess(): void
    {
        $user = $this->login();
        $other_user = UserFactory::create();
        $collection = CollectionFactory::create([
            'owner_id' => $other_user->owner()->id,
        ]);
        $collection->shareWith($user, 'read');
        $invitation = InvitationFactory::invite($other_user, 'alix@example.org', to: $collection);
        $previous_token = $invitation->token;

        $response = $this->appRun('POST', "/collections/{$collection->id}/invitations/{$invitation->id}/resend", [
            'csrf_token' => $this->csrfToken(forms\invitations\ResendInvitation::class),
        ]);

        $this->assertResponseCode($response, 403);
        $invitation = $invitation->reload();
        $this->assertSame($previous_token, $invitation->token);
        $this->assertEmailsCount(0);
    }

    public function testResendFailsIfTheLimitPerDayIsReached(): void
    {
        $user = $this->login();
        $collection = CollectionFactory::create([
            'owner_id' => $user->owner()->id,
        ]);
        $invitation = InvitationFactory::invite($user, 'alix@example.org', to: $collection);
        $previous_token = $invitation->token;
        foreach (range(1, 20) as $index) {
            $sent_email = new models\SentEmail($user, 'invitation');
            $sent_email->save();
        }

        $response = $this->appRun('POST', "/collections/{$collection->id}/invitations/{$invitation->id}/resend", [
            'csrf_token' => $this->csrfToken(forms\invitations\ResendInvitation::class),
        ]);

        $this->assertResponseCode($response, 302, "/collections/{$collection->id}/shares");
        $error = utils\Notification::popError();
        $this->assertSame('You have reached the limit of 20 invitations per day. Try again tomorrow.', $error);
        $invitation = $invitation->reload();
        $this->assertSame($previous_token, $invitation->token);
        $this->assertEmailsCount(0);
    }

    public function testResendFailsIfUserIsNotValidated(): void
    {
        $user = $this->login([
            'created_at' => \Minz\Time::now(),
            'validated_at' => null,
        ]);
        $collection = CollectionFactory::create([
            'owner_id' => $user->owner()->id,
        ]);
        $invitation = InvitationFactory::invite($user, 'alix@example.org', to: $collection);
        $previous_token = $invitation->token;

        $response = $this->appRun('POST', "/collections/{$collection->id}/invitations/{$invitation->id}/resend", [
            'csrf_token' => $this->csrfToken(forms\invitations\ResendInvitation::class),
        ]);

        $this->assertResponseCode($response, 302, "/collections/{$collection->id}/shares");
        $error = utils\Notification::popError();
        $this->assertSame('You must validate your account before inviting people.', $error);
        $invitation = $invitation->reload();
        $this->assertSame($previous_token, $invitation->token);
        $this->assertEmailsCount(0);
    }

    public function testResendFailsIfCsrfIsInvalid(): void
    {
        $user = $this->login();
        $collection = CollectionFactory::create([
            'owner_id' => $user->owner()->id,
        ]);
        $invitation = InvitationFactory::invite($user, 'alix@example.org', to: $collection);
        $previous_token = $invitation->token;

        $response = $this->appRun('POST', "/collections/{$collection->id}/invitations/{$invitation->id}/resend", [
            'csrf_token' => 'not the token',
        ]);

        $this->assertResponseCode($response, 302, "/collections/{$collection->id}/shares");
        $error = utils\Notification::popError();
        $this->assertStringContainsString('A security verification failed', $error);
        $invitation = $invitation->reload();
        $this->assertSame($previous_token, $invitation->token);
        $this->assertEmailsCount(0);
    }

    public function testCancelDeletesInvitation(): void
    {
        $user = $this->login();
        $collection = CollectionFactory::create([
            'owner_id' => $user->owner()->id,
        ]);
        $invitation = InvitationFactory::invite($user, 'alix@example.org', to: $collection);

        $response = $this->appRun('POST', "/collections/{$collection->id}/invitations/{$invitation->id}/cancel", [
            'csrf_token' => $this->csrfToken(forms\invitations\CancelInvitation::class),
        ]);

        $this->assertResponseCode($response, 302, "/collections/{$collection->id}/shares");
        $this->assertFalse(models\Invitation::exists($invitation->id));
        $this->assertFalse(models\Token::exists($invitation->token));
    }

    public function testCancelFailsIfInvitationConcernsAnotherCollection(): void
    {
        $user = $this->login();
        $other_user = UserFactory::create();
        $collection = CollectionFactory::create([
            'owner_id' => $user->owner()->id,
        ]);
        $other_collection = CollectionFactory::create([
            'owner_id' => $other_user->owner()->id,
        ]);
        $invitation = InvitationFactory::invite($other_user, 'alix@example.org', to: $other_collection);

        $response = $this->appRun('POST', "/collections/{$collection->id}/invitations/{$invitation->id}/cancel", [
            'csrf_token' => $this->csrfToken(forms\invitations\CancelInvitation::class),
        ]);

        $this->assertResponseCode($response, 404);
        $this->assertTrue(models\Invitation::exists($invitation->id));
    }

    public function testCancelFailsIfCollectionIsSharedWithReadAccess(): void
    {
        $user = $this->login();
        $other_user = UserFactory::create();
        $collection = CollectionFactory::create([
            'owner_id' => $other_user->owner()->id,
        ]);
        $collection->shareWith($user, 'read');
        $invitation = InvitationFactory::invite($other_user, 'alix@example.org', to: $collection);

        $response = $this->appRun('POST', "/collections/{$collection->id}/invitations/{$invitation->id}/cancel", [
            'csrf_token' => $this->csrfToken(forms\invitations\CancelInvitation::class),
        ]);

        $this->assertResponseCode($response, 403);
        $this->assertTrue(models\Invitation::exists($invitation->id));
    }

    public function testCancelFailsIfCsrfIsInvalid(): void
    {
        $user = $this->login();
        $collection = CollectionFactory::create([
            'owner_id' => $user->owner()->id,
        ]);
        $invitation = InvitationFactory::invite($user, 'alix@example.org', to: $collection);

        $response = $this->appRun('POST', "/collections/{$collection->id}/invitations/{$invitation->id}/cancel", [
            'csrf_token' => 'not the token',
        ]);

        $this->assertResponseCode($response, 302, "/collections/{$collection->id}/shares");
        $error = utils\Notification::popError();
        $this->assertStringContainsString('A security verification failed', $error);
        $this->assertTrue(models\Invitation::exists($invitation->id));
    }
}
