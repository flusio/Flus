<?php

namespace App\controllers\streams;

use App\forms;
use App\utils;
use tests\factories\StreamFactory;
use tests\factories\UserFactory;

class OpenInvitationsTest extends \PHPUnit\Framework\TestCase
{
    use \Minz\Tests\ApplicationHelper;
    use \Minz\Tests\CsrfHelper;
    use \Minz\Tests\InitializerHelper;
    use \Minz\Tests\ResponseAsserts;
    use \tests\LoginHelper;

    public function testUpdateEnablesTheOpenInvitation(): void
    {
        $user = $this->login([
            'validated_at' => \Minz\Time::now(),
        ]);
        $stream = StreamFactory::create([
            'owner_id' => $user->owner()->id,
            'open_invitation_token' => null,
        ]);

        $response = $this->appRun('POST', "/streams/{$stream->id}/open-invitation", [
            'csrf_token' => $this->csrfToken(forms\invitations\ResetOpenInvitation::class),
        ]);

        $this->assertResponseCode($response, 302, "/streams/{$stream->id}/shares");
        $stream = $stream->reload();
        $this->assertNotNull($stream->open_invitation_token);
        $this->assertSame(32, strlen($stream->open_invitation_token));
    }

    public function testUpdateResetsTheOpenInvitation(): void
    {
        $user = $this->login([
            'validated_at' => \Minz\Time::now(),
        ]);
        $stream = StreamFactory::create([
            'owner_id' => $user->owner()->id,
        ]);
        $stream->resetOpenInvitation();
        $previous_token = $stream->open_invitation_token;

        $response = $this->appRun('POST', "/streams/{$stream->id}/open-invitation", [
            'csrf_token' => $this->csrfToken(forms\invitations\ResetOpenInvitation::class),
        ]);

        $this->assertResponseCode($response, 302, "/streams/{$stream->id}/shares");
        $stream = $stream->reload();
        $this->assertNotNull($stream->open_invitation_token);
        $this->assertNotSame($previous_token, $stream->open_invitation_token);
    }

    public function testUpdateRedirectsToLoginIfNotConnected(): void
    {
        $user = UserFactory::create();
        $stream = StreamFactory::create([
            'owner_id' => $user->owner()->id,
            'open_invitation_token' => null,
        ]);

        $response = $this->appRun('POST', "/streams/{$stream->id}/open-invitation", [
            'csrf_token' => $this->csrfToken(forms\invitations\ResetOpenInvitation::class),
        ]);

        $this->assertResponseCode($response, 302, '/login?redirect_to=%2F');
        $stream = $stream->reload();
        $this->assertNull($stream->open_invitation_token);
    }

    public function testUpdateFailsIfUserDoesNotOwnTheStream(): void
    {
        $user = $this->login();
        $other_user = UserFactory::create();
        $stream = StreamFactory::create([
            'owner_id' => $other_user->owner()->id,
            'open_invitation_token' => null,
        ]);
        $stream->shareWith($user);

        $response = $this->appRun('POST', "/streams/{$stream->id}/open-invitation", [
            'csrf_token' => $this->csrfToken(forms\invitations\ResetOpenInvitation::class),
        ]);

        $this->assertResponseCode($response, 403);
        $stream = $stream->reload();
        $this->assertNull($stream->open_invitation_token);
    }

    public function testUpdateFailsIfUserIsNotValidated(): void
    {
        $user = $this->login([
            'created_at' => \Minz\Time::now(),
            'validated_at' => null,
        ]);
        $stream = StreamFactory::create([
            'owner_id' => $user->owner()->id,
            'open_invitation_token' => null,
        ]);

        $response = $this->appRun('POST', "/streams/{$stream->id}/open-invitation", [
            'csrf_token' => $this->csrfToken(forms\invitations\ResetOpenInvitation::class),
        ]);

        $this->assertResponseCode($response, 302, "/streams/{$stream->id}/shares");
        $error = utils\Notification::popError();
        $this->assertSame('You must validate your account before inviting people.', $error);
        $stream = $stream->reload();
        $this->assertNull($stream->open_invitation_token);
    }

    public function testUpdateFailsIfCsrfIsInvalid(): void
    {
        $user = $this->login();
        $stream = StreamFactory::create([
            'owner_id' => $user->owner()->id,
            'open_invitation_token' => null,
        ]);

        $response = $this->appRun('POST', "/streams/{$stream->id}/open-invitation", [
            'csrf_token' => 'not the token',
        ]);

        $this->assertResponseCode($response, 302, "/streams/{$stream->id}/shares");
        $error = utils\Notification::popError();
        $this->assertStringContainsString('A security verification failed', $error);
        $stream = $stream->reload();
        $this->assertNull($stream->open_invitation_token);
    }

    public function testDeleteDisablesTheOpenInvitation(): void
    {
        $user = $this->login();
        $stream = StreamFactory::create([
            'owner_id' => $user->owner()->id,
        ]);
        $stream->resetOpenInvitation();

        $response = $this->appRun('POST', "/streams/{$stream->id}/open-invitation/delete", [
            'csrf_token' => $this->csrfToken(forms\invitations\DisableOpenInvitation::class),
        ]);

        $this->assertResponseCode($response, 302, "/streams/{$stream->id}/shares");
        $stream = $stream->reload();
        $this->assertNull($stream->open_invitation_token);
    }

    public function testDeleteKeepsTheAccessOfThePeopleWhoJoined(): void
    {
        $user = $this->login();
        $other_user = UserFactory::create();
        $stream = StreamFactory::create([
            'owner_id' => $user->owner()->id,
        ]);
        $stream->resetOpenInvitation();
        $stream->shareWith($other_user);

        $response = $this->appRun('POST', "/streams/{$stream->id}/open-invitation/delete", [
            'csrf_token' => $this->csrfToken(forms\invitations\DisableOpenInvitation::class),
        ]);

        $this->assertResponseCode($response, 302, "/streams/{$stream->id}/shares");
        $stream = $stream->reload();
        $this->assertTrue($stream->sharedWith($other_user));
    }

    public function testDeleteFailsIfUserDoesNotOwnTheStream(): void
    {
        $user = $this->login();
        $other_user = UserFactory::create();
        $stream = StreamFactory::create([
            'owner_id' => $other_user->owner()->id,
        ]);
        $stream->shareWith($user);
        $stream->resetOpenInvitation();

        $response = $this->appRun('POST', "/streams/{$stream->id}/open-invitation/delete", [
            'csrf_token' => $this->csrfToken(forms\invitations\DisableOpenInvitation::class),
        ]);

        $this->assertResponseCode($response, 403);
        $stream = $stream->reload();
        $this->assertNotNull($stream->open_invitation_token);
    }

    public function testDeleteFailsIfCsrfIsInvalid(): void
    {
        $user = $this->login();
        $stream = StreamFactory::create([
            'owner_id' => $user->owner()->id,
        ]);
        $stream->resetOpenInvitation();

        $response = $this->appRun('POST', "/streams/{$stream->id}/open-invitation/delete", [
            'csrf_token' => 'not the token',
        ]);

        $this->assertResponseCode($response, 302, "/streams/{$stream->id}/shares");
        $error = utils\Notification::popError();
        $this->assertStringContainsString('A security verification failed', $error);
        $stream = $stream->reload();
        $this->assertNotNull($stream->open_invitation_token);
    }
}
