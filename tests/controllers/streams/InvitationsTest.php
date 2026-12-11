<?php

namespace App\controllers\streams;

use App\forms;
use App\models;
use App\utils;
use tests\factories\InvitationFactory;
use tests\factories\StreamFactory;
use tests\factories\UserFactory;

class InvitationsTest extends \PHPUnit\Framework\TestCase
{
    use \Minz\Tests\ApplicationHelper;
    use \Minz\Tests\CsrfHelper;
    use \Minz\Tests\InitializerHelper;
    use \Minz\Tests\MailerAsserts;
    use \Minz\Tests\ResponseAsserts;
    use \tests\FakerHelper;
    use \tests\LoginHelper;

    public function testCreateCreatesInvitationAndSendsEmail(): void
    {
        $user = $this->login();
        /** @var string */
        $stream_name = $this->fake('words', 3, true);
        $stream = StreamFactory::create([
            'owner_id' => $user->owner()->id,
            'name' => $stream_name,
        ]);

        $response = $this->appRun('POST', "/streams/{$stream->id}/invitations", [
            'email' => 'alix@example.org',
            'csrf_token' => $this->csrfToken(forms\invitations\Invite::class),
        ]);

        $this->assertResponseCode($response, 302, "/streams/{$stream->id}/shares");
        $success = utils\Notification::popSuccess();
        $this->assertSame('Invitation sent to alix@example.org.', $success);
        $invitation = models\Invitation::take();
        $this->assertNotNull($invitation);
        $this->assertSame('alix@example.org', $invitation->email);
        $this->assertSame($user->id, $invitation->user_id);
        $this->assertSame($stream->id, $invitation->stream_id);
        $this->assertNull($invitation->collection_id);
        $this->assertSame(1, models\SentEmail::count());
        $this->assertEmailsCount(1);
        $email = \Minz\Tests\Mailer::take();
        $this->assertNotNull($email);
        $this->assertEmailContainsTo($email, 'alix@example.org');
        $this->assertEmailContainsBody($email, "/invitations/{$invitation->token}");
        $this->assertEmailContainsBody($email, 'invites you to access a stream');
        $this->assertStringNotContainsString($stream_name, $email->Body);
    }

    public function testCreateRedirectsToLoginIfNotConnected(): void
    {
        $user = UserFactory::create();
        $stream = StreamFactory::create([
            'owner_id' => $user->owner()->id,
        ]);

        $response = $this->appRun('POST', "/streams/{$stream->id}/invitations", [
            'email' => 'alix@example.org',
            'csrf_token' => $this->csrfToken(forms\invitations\Invite::class),
        ]);

        $this->assertResponseCode($response, 302, '/login?redirect_to=%2F');
        $this->assertSame(0, models\Invitation::count());
    }

    public function testCreateFailsIfStreamDoesNotExist(): void
    {
        $this->login();

        $response = $this->appRun('POST', '/streams/not-an-id/invitations', [
            'email' => 'alix@example.org',
            'csrf_token' => $this->csrfToken(forms\invitations\Invite::class),
        ]);

        $this->assertResponseCode($response, 404);
        $this->assertSame(0, models\Invitation::count());
    }

    public function testCreateFailsIfUserDoesNotOwnTheStream(): void
    {
        $this->login();
        $other_user = UserFactory::create();
        $stream = StreamFactory::create([
            'owner_id' => $other_user->owner()->id,
            'is_public' => true,
        ]);

        $response = $this->appRun('POST', "/streams/{$stream->id}/invitations", [
            'email' => 'alix@example.org',
            'csrf_token' => $this->csrfToken(forms\invitations\Invite::class),
        ]);

        $this->assertResponseCode($response, 403);
        $this->assertSame(0, models\Invitation::count());
    }

    public function testCreateFailsIfStreamIsSharedWithUser(): void
    {
        $user = $this->login();
        $other_user = UserFactory::create();
        $stream = StreamFactory::create([
            'owner_id' => $other_user->owner()->id,
        ]);
        $stream->shareWith($user);

        $response = $this->appRun('POST', "/streams/{$stream->id}/invitations", [
            'email' => 'alix@example.org',
            'csrf_token' => $this->csrfToken(forms\invitations\Invite::class),
        ]);

        $this->assertResponseCode($response, 403);
        $this->assertSame(0, models\Invitation::count());
    }

    public function testCreateFailsIfAnInvitationIsAlreadyPending(): void
    {
        $user = $this->login();
        $stream = StreamFactory::create([
            'owner_id' => $user->owner()->id,
        ]);
        InvitationFactory::invite($user, 'alix@example.org', to: $stream);

        $response = $this->appRun('POST', "/streams/{$stream->id}/invitations", [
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
        $stream = StreamFactory::create([
            'owner_id' => $user->owner()->id,
        ]);
        $stream->shareWith($other_user);

        $response = $this->appRun('POST', "/streams/{$stream->id}/invitations", [
            'email' => $other_user->email,
            'csrf_token' => $this->csrfToken(forms\invitations\Invite::class),
        ]);

        $this->assertResponseCode($response, 400);
        $this->assertResponseContains($response, 'This person already has access.');
        $this->assertSame(0, models\Invitation::count());
        $this->assertEmailsCount(0);
    }

    public function testCreateFailsIfUserIsNotValidated(): void
    {
        $user = $this->login([
            'created_at' => \Minz\Time::now(),
            'validated_at' => null,
        ]);
        $stream = StreamFactory::create([
            'owner_id' => $user->owner()->id,
        ]);

        $response = $this->appRun('POST', "/streams/{$stream->id}/invitations", [
            'email' => 'alix@example.org',
            'csrf_token' => $this->csrfToken(forms\invitations\Invite::class),
        ]);

        $this->assertResponseCode($response, 400);
        $this->assertResponseContains($response, 'You must validate your account before inviting people.');
        $this->assertSame(0, models\Invitation::count());
        $this->assertEmailsCount(0);
    }

    public function testResendRenewsTokenAndSendsEmail(): void
    {
        $user = $this->login();
        $stream = StreamFactory::create([
            'owner_id' => $user->owner()->id,
        ]);
        $invitation = InvitationFactory::invite($user, 'alix@example.org', to: $stream);
        $previous_token = $invitation->token;

        $response = $this->appRun('POST', "/streams/{$stream->id}/invitations/{$invitation->id}/resend", [
            'csrf_token' => $this->csrfToken(forms\invitations\ResendInvitation::class),
        ]);

        $this->assertResponseCode($response, 302, "/streams/{$stream->id}/shares");
        $invitation = $invitation->reload();
        $this->assertNotSame($previous_token, $invitation->token);
        $this->assertFalse(models\Token::exists($previous_token));
        $this->assertEmailsCount(1);
    }

    public function testResendFailsIfInvitationConcernsAnotherStream(): void
    {
        $user = $this->login();
        $other_user = UserFactory::create();
        $stream = StreamFactory::create([
            'owner_id' => $user->owner()->id,
        ]);
        $other_stream = StreamFactory::create([
            'owner_id' => $other_user->owner()->id,
        ]);
        $invitation = InvitationFactory::invite($other_user, 'alix@example.org', to: $other_stream);
        $previous_token = $invitation->token;

        $response = $this->appRun('POST', "/streams/{$stream->id}/invitations/{$invitation->id}/resend", [
            'csrf_token' => $this->csrfToken(forms\invitations\ResendInvitation::class),
        ]);

        $this->assertResponseCode($response, 404);
        $invitation = $invitation->reload();
        $this->assertSame($previous_token, $invitation->token);
        $this->assertEmailsCount(0);
    }

    public function testResendRedirectsToLoginIfNotConnected(): void
    {
        $user = UserFactory::create();
        $stream = StreamFactory::create([
            'owner_id' => $user->owner()->id,
        ]);
        $invitation = InvitationFactory::invite($user, 'alix@example.org', to: $stream);
        $previous_token = $invitation->token;

        $response = $this->appRun('POST', "/streams/{$stream->id}/invitations/{$invitation->id}/resend", [
            'csrf_token' => $this->csrfToken(forms\invitations\ResendInvitation::class),
        ]);

        $this->assertResponseCode($response, 302, '/login?redirect_to=%2F');
        $invitation = $invitation->reload();
        $this->assertSame($previous_token, $invitation->token);
        $this->assertEmailsCount(0);
    }

    public function testResendFailsIfUserDoesNotOwnTheStream(): void
    {
        $user = $this->login();
        $other_user = UserFactory::create();
        $stream = StreamFactory::create([
            'owner_id' => $other_user->owner()->id,
        ]);
        $stream->shareWith($user);
        $invitation = InvitationFactory::invite($other_user, 'alix@example.org', to: $stream);
        $previous_token = $invitation->token;

        $response = $this->appRun('POST', "/streams/{$stream->id}/invitations/{$invitation->id}/resend", [
            'csrf_token' => $this->csrfToken(forms\invitations\ResendInvitation::class),
        ]);

        $this->assertResponseCode($response, 403);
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
        $stream = StreamFactory::create([
            'owner_id' => $user->owner()->id,
        ]);
        $invitation = InvitationFactory::invite($user, 'alix@example.org', to: $stream);
        $previous_token = $invitation->token;

        $response = $this->appRun('POST', "/streams/{$stream->id}/invitations/{$invitation->id}/resend", [
            'csrf_token' => $this->csrfToken(forms\invitations\ResendInvitation::class),
        ]);

        $this->assertResponseCode($response, 302, "/streams/{$stream->id}/shares");
        $error = utils\Notification::popError();
        $this->assertSame('You must validate your account before inviting people.', $error);
        $invitation = $invitation->reload();
        $this->assertSame($previous_token, $invitation->token);
        $this->assertEmailsCount(0);
    }

    public function testResendFailsIfCsrfIsInvalid(): void
    {
        $user = $this->login();
        $stream = StreamFactory::create([
            'owner_id' => $user->owner()->id,
        ]);
        $invitation = InvitationFactory::invite($user, 'alix@example.org', to: $stream);
        $previous_token = $invitation->token;

        $response = $this->appRun('POST', "/streams/{$stream->id}/invitations/{$invitation->id}/resend", [
            'csrf_token' => 'not the token',
        ]);

        $this->assertResponseCode($response, 302, "/streams/{$stream->id}/shares");
        $error = utils\Notification::popError();
        $this->assertStringContainsString('A security verification failed', $error);
        $invitation = $invitation->reload();
        $this->assertSame($previous_token, $invitation->token);
        $this->assertEmailsCount(0);
    }

    public function testCancelDeletesInvitation(): void
    {
        $user = $this->login();
        $stream = StreamFactory::create([
            'owner_id' => $user->owner()->id,
        ]);
        $invitation = InvitationFactory::invite($user, 'alix@example.org', to: $stream);

        $response = $this->appRun('POST', "/streams/{$stream->id}/invitations/{$invitation->id}/cancel", [
            'csrf_token' => $this->csrfToken(forms\invitations\CancelInvitation::class),
        ]);

        $this->assertResponseCode($response, 302, "/streams/{$stream->id}/shares");
        $this->assertFalse(models\Invitation::exists($invitation->id));
    }

    public function testCancelFailsIfUserDoesNotOwnTheStream(): void
    {
        $user = $this->login();
        $other_user = UserFactory::create();
        $stream = StreamFactory::create([
            'owner_id' => $other_user->owner()->id,
        ]);
        $stream->shareWith($user);
        $invitation = InvitationFactory::invite($other_user, 'alix@example.org', to: $stream);

        $response = $this->appRun('POST', "/streams/{$stream->id}/invitations/{$invitation->id}/cancel", [
            'csrf_token' => $this->csrfToken(forms\invitations\CancelInvitation::class),
        ]);

        $this->assertResponseCode($response, 403);
        $this->assertTrue(models\Invitation::exists($invitation->id));
    }

    public function testCancelRedirectsToLoginIfNotConnected(): void
    {
        $user = UserFactory::create();
        $stream = StreamFactory::create([
            'owner_id' => $user->owner()->id,
        ]);
        $invitation = InvitationFactory::invite($user, 'alix@example.org', to: $stream);

        $response = $this->appRun('POST', "/streams/{$stream->id}/invitations/{$invitation->id}/cancel", [
            'csrf_token' => $this->csrfToken(forms\invitations\CancelInvitation::class),
        ]);

        $this->assertResponseCode($response, 302, '/login?redirect_to=%2F');
        $this->assertTrue(models\Invitation::exists($invitation->id));
    }

    public function testCancelFailsIfInvitationConcernsAnotherStream(): void
    {
        $user = $this->login();
        $other_user = UserFactory::create();
        $stream = StreamFactory::create([
            'owner_id' => $user->owner()->id,
        ]);
        $other_stream = StreamFactory::create([
            'owner_id' => $other_user->owner()->id,
        ]);
        $invitation = InvitationFactory::invite($other_user, 'alix@example.org', to: $other_stream);

        $response = $this->appRun('POST', "/streams/{$stream->id}/invitations/{$invitation->id}/cancel", [
            'csrf_token' => $this->csrfToken(forms\invitations\CancelInvitation::class),
        ]);

        $this->assertResponseCode($response, 404);
        $this->assertTrue(models\Invitation::exists($invitation->id));
    }

    public function testCancelFailsIfCsrfIsInvalid(): void
    {
        $user = $this->login();
        $stream = StreamFactory::create([
            'owner_id' => $user->owner()->id,
        ]);
        $invitation = InvitationFactory::invite($user, 'alix@example.org', to: $stream);

        $response = $this->appRun('POST', "/streams/{$stream->id}/invitations/{$invitation->id}/cancel", [
            'csrf_token' => 'not the token',
        ]);

        $this->assertResponseCode($response, 302, "/streams/{$stream->id}/shares");
        $error = utils\Notification::popError();
        $this->assertStringContainsString('A security verification failed', $error);
        $this->assertTrue(models\Invitation::exists($invitation->id));
    }
}
