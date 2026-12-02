<?php

namespace App\controllers\streams;

use App\forms;
use App\models;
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
            'user_id' => $user->id,
            'name' => $stream_name,
        ]);

        $response = $this->appRun('POST', "/streams/{$stream->id}/invitations", [
            'email' => 'camille@example.org',
            'csrf_token' => $this->csrfToken(forms\Invite::class),
        ]);

        $this->assertResponseCode($response, 200);
        $this->assertResponseTemplateName($response, 'streams/shares/index.html.twig');
        $this->assertResponseContains($response, 'Invitation sent to camille@example.org.');
        $invitation = models\Invitation::take();
        $this->assertNotNull($invitation);
        $this->assertSame('camille@example.org', $invitation->email);
        $this->assertSame($user->id, $invitation->user_id);
        $this->assertSame($stream->id, $invitation->stream_id);
        $this->assertNull($invitation->collection_id);
        $this->assertSame(1, models\SentEmail::count());
        $this->assertEmailsCount(1);
        $email = \Minz\Tests\Mailer::take();
        $this->assertNotNull($email);
        $this->assertEmailContainsTo($email, 'camille@example.org');
        $this->assertEmailContainsBody($email, "/invitations/{$invitation->token}");
        $this->assertEmailContainsBody($email, 'invites you to access a stream');
        $this->assertStringNotContainsString($stream_name, $email->Body);
    }

    public function testCreateRedirectsToLoginIfNotConnected(): void
    {
        $user = UserFactory::create();
        $stream = StreamFactory::create([
            'user_id' => $user->id,
        ]);

        $response = $this->appRun('POST', "/streams/{$stream->id}/invitations", [
            'email' => 'camille@example.org',
            'csrf_token' => $this->csrfToken(forms\Invite::class),
        ]);

        $this->assertResponseCode($response, 302, '/login?redirect_to=%2F');
        $this->assertSame(0, models\Invitation::count());
    }

    public function testCreateFailsIfStreamDoesNotExist(): void
    {
        $this->login();

        $response = $this->appRun('POST', '/streams/not-an-id/invitations', [
            'email' => 'camille@example.org',
            'csrf_token' => $this->csrfToken(forms\Invite::class),
        ]);

        $this->assertResponseCode($response, 404);
        $this->assertSame(0, models\Invitation::count());
    }

    public function testCreateFailsIfUserDoesNotOwnTheStream(): void
    {
        $this->login();
        $other_user = UserFactory::create();
        $stream = StreamFactory::create([
            'user_id' => $other_user->id,
            'is_public' => true,
        ]);

        $response = $this->appRun('POST', "/streams/{$stream->id}/invitations", [
            'email' => 'camille@example.org',
            'csrf_token' => $this->csrfToken(forms\Invite::class),
        ]);

        $this->assertResponseCode($response, 403);
        $this->assertSame(0, models\Invitation::count());
    }

    public function testCreateFailsIfStreamIsSharedWithUser(): void
    {
        $user = $this->login();
        $other_user = UserFactory::create();
        $stream = StreamFactory::create([
            'user_id' => $other_user->id,
        ]);
        $stream->shareWith($user);

        $response = $this->appRun('POST', "/streams/{$stream->id}/invitations", [
            'email' => 'camille@example.org',
            'csrf_token' => $this->csrfToken(forms\Invite::class),
        ]);

        $this->assertResponseCode($response, 403);
        $this->assertSame(0, models\Invitation::count());
    }

    public function testCreateFailsIfAnInvitationIsAlreadyPending(): void
    {
        $user = $this->login();
        $stream = StreamFactory::create([
            'user_id' => $user->id,
        ]);
        $invitation = new models\Invitation($user, $stream);
        $invitation->setEmail('camille@example.org');
        $invitation->initToken();
        $invitation->save();

        $response = $this->appRun('POST', "/streams/{$stream->id}/invitations", [
            'email' => 'camille@example.org',
            'csrf_token' => $this->csrfToken(forms\Invite::class),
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
            'user_id' => $user->id,
        ]);
        $stream->shareWith($other_user);

        $response = $this->appRun('POST', "/streams/{$stream->id}/invitations", [
            'email' => $other_user->email,
            'csrf_token' => $this->csrfToken(forms\Invite::class),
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
            'user_id' => $user->id,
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
}
