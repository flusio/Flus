<?php

namespace App\controllers\streams;

use App\forms;
use App\models;
use App\utils;
use tests\factories\StreamFactory;
use tests\factories\UserFactory;

class SharesTest extends \PHPUnit\Framework\TestCase
{
    use \Minz\Tests\ApplicationHelper;
    use \Minz\Tests\CsrfHelper;
    use \Minz\Tests\InitializerHelper;
    use \Minz\Tests\ResponseAsserts;
    use \tests\FakerHelper;
    use \tests\LoginHelper;

    public function testIndexRendersCorrectly(): void
    {
        $user = $this->login();
        /** @var string */
        $stream_name = $this->fake('text', 50);
        $stream = StreamFactory::create([
            'owner_id' => $user->owner()->id,
            'name' => $stream_name,
        ]);

        $response = $this->appRun('GET', "/streams/{$stream->id}/shares");

        $this->assertResponseCode($response, 200);
        $this->assertResponseTemplateName($response, 'streams/shares/index.html.twig');
        $this->assertResponseContains($response, $stream_name);
    }

    public function testIndexRendersExistingShares(): void
    {
        $user = $this->login();
        /** @var string */
        $username = $this->fake('username');
        $other_user = UserFactory::create([
            'username' => $username,
        ]);
        $stream = StreamFactory::create([
            'owner_id' => $user->owner()->id,
        ]);
        $stream->shareWith($other_user);

        $response = $this->appRun('GET', "/streams/{$stream->id}/shares");

        $this->assertResponseContains($response, $username);
    }

    public function testIndexRedirectsIfNotConnected(): void
    {
        $user = UserFactory::create();
        $stream = StreamFactory::create([
            'owner_id' => $user->owner()->id,
        ]);

        $response = $this->appRun('GET', "/streams/{$stream->id}/shares");

        $redirect_to = urlencode("/streams/{$stream->id}/shares");
        $this->assertResponseCode($response, 302, "/login?redirect_to={$redirect_to}");
    }

    public function testIndexFailsIfStreamDoesNotExist(): void
    {
        $user = $this->login();
        StreamFactory::create([
            'owner_id' => $user->owner()->id,
        ]);

        $response = $this->appRun('GET', '/streams/not-an-id/shares');

        $this->assertResponseCode($response, 404);
    }

    public function testIndexFailsIfUserDoesNotOwnTheStream(): void
    {
        $this->login();
        $other_user = UserFactory::create();
        $stream = StreamFactory::create([
            'owner_id' => $other_user->owner()->id,
        ]);

        $response = $this->appRun('GET', "/streams/{$stream->id}/shares");

        $this->assertResponseCode($response, 403);
    }

    public function testIndexFailsIfStreamIsSharedWithUser(): void
    {
        $user = $this->login();
        $other_user = UserFactory::create();
        $stream = StreamFactory::create([
            'owner_id' => $other_user->owner()->id,
        ]);
        $stream->shareWith($user);

        $response = $this->appRun('GET', "/streams/{$stream->id}/shares");

        $this->assertResponseCode($response, 403);
    }

    public function testDeleteDeletesStreamShare(): void
    {
        $user = $this->login();
        $other_user = UserFactory::create();
        $stream = StreamFactory::create([
            'owner_id' => $user->owner()->id,
        ]);
        $stream->shareWith($other_user);

        $response = $this->appRun('POST', "/streams/{$stream->id}/unshare", [
            'csrf_token' => $this->csrfToken(forms\streams\UnshareStream::class),
            'user_id' => $other_user->id,
        ]);

        $this->assertResponseCode($response, 302, "/streams/{$stream->id}/shares");
        $this->assertSame(0, models\StreamShare::count());
    }

    public function testDeleteRedirectsToLoginIfNotConnected(): void
    {
        $user = UserFactory::create();
        $other_user = UserFactory::create();
        $stream = StreamFactory::create([
            'owner_id' => $user->owner()->id,
        ]);
        $stream->shareWith($other_user);

        $response = $this->appRun('POST', "/streams/{$stream->id}/unshare", [
            'csrf_token' => $this->csrfToken(forms\streams\UnshareStream::class),
            'user_id' => $other_user->id,
        ]);

        $this->assertResponseCode($response, 302, '/login?redirect_to=%2F');
        $this->assertSame(1, models\StreamShare::count());
    }

    public function testDeleteFailsIfStreamDoesNotExist(): void
    {
        $user = $this->login();
        $other_user = UserFactory::create();
        $stream = StreamFactory::create([
            'owner_id' => $user->owner()->id,
        ]);
        $stream->shareWith($other_user);

        $response = $this->appRun('POST', '/streams/not-an-id/unshare', [
            'csrf_token' => $this->csrfToken(forms\streams\UnshareStream::class),
            'user_id' => $other_user->id,
        ]);

        $this->assertResponseCode($response, 404);
        $this->assertSame(1, models\StreamShare::count());
    }

    public function testDeleteFailsIfUserDoesNotOwnTheStream(): void
    {
        $this->login();
        $other_user = UserFactory::create();
        $yet_another_user = UserFactory::create();
        $stream = StreamFactory::create([
            'owner_id' => $other_user->owner()->id,
        ]);
        $stream->shareWith($yet_another_user);

        $response = $this->appRun('POST', "/streams/{$stream->id}/unshare", [
            'csrf_token' => $this->csrfToken(forms\streams\UnshareStream::class),
            'user_id' => $yet_another_user->id,
        ]);

        $this->assertResponseCode($response, 403);
        $this->assertSame(1, models\StreamShare::count());
    }

    public function testDeleteFailsIfUserIsInvalid(): void
    {
        $user = $this->login();
        $other_user = UserFactory::create();
        $stream = StreamFactory::create([
            'owner_id' => $user->owner()->id,
        ]);
        $stream->shareWith($other_user);

        $response = $this->appRun('POST', "/streams/{$stream->id}/unshare", [
            'csrf_token' => $this->csrfToken(forms\streams\UnshareStream::class),
            'user_id' => 'not an id',
        ]);

        $this->assertResponseCode($response, 302, "/streams/{$stream->id}/shares");
        $error = utils\Notification::popError();
        $this->assertSame('This user doesn’t exist.', $error);
        $this->assertSame(1, models\StreamShare::count());
    }

    public function testDeleteFailsIfCsrfIsInvalid(): void
    {
        $user = $this->login();
        $other_user = UserFactory::create();
        $stream = StreamFactory::create([
            'owner_id' => $user->owner()->id,
        ]);
        $stream->shareWith($other_user);

        $response = $this->appRun('POST', "/streams/{$stream->id}/unshare", [
            'csrf_token' => 'not the token',
            'user_id' => $other_user->id,
        ]);

        $this->assertResponseCode($response, 302, "/streams/{$stream->id}/shares");
        $error = utils\Notification::popError();
        $this->assertStringContainsString('A security verification failed', $error);
        $this->assertSame(1, models\StreamShare::count());
    }

    public function testLeaveRemovesAccessAndRedirects(): void
    {
        $user = $this->login();
        $other_user = UserFactory::create();
        /** @var string */
        $name = $this->fake('words', 3, true);
        $stream = StreamFactory::create([
            'owner_id' => $other_user->owner()->id,
            'name' => $name,
            'is_public' => false,
        ]);
        $stream->shareWith($user);

        $response = $this->appRun('POST', "/streams/{$stream->id}/leave", [
            'csrf_token' => $this->csrfToken(forms\streams\LeaveStream::class),
        ]);

        $this->assertResponseCode($response, 302, '/journal');
        $this->assertFalse($stream->sharedWith($user));
        $success = utils\Notification::popSuccess();
        $this->assertSame("You left the stream “{$name}”.", $success);
    }

    public function testLeaveRedirectsToStreamIfItIsPublic(): void
    {
        $user = $this->login();
        $other_user = UserFactory::create();
        $stream = StreamFactory::create([
            'owner_id' => $other_user->owner()->id,
            'is_public' => true,
        ]);
        $stream->shareWith($user);

        $response = $this->appRun('POST', "/streams/{$stream->id}/leave", [
            'csrf_token' => $this->csrfToken(forms\streams\LeaveStream::class),
        ]);

        $this->assertResponseCode($response, 302, "/streams/{$stream->id}");
        $this->assertFalse($stream->sharedWith($user));
    }

    public function testLeaveRedirectsToLoginIfNotConnected(): void
    {
        $user = UserFactory::create();
        $other_user = UserFactory::create();
        $stream = StreamFactory::create([
            'owner_id' => $other_user->owner()->id,
        ]);
        $stream->shareWith($user);

        $response = $this->appRun('POST', "/streams/{$stream->id}/leave", [
            'csrf_token' => $this->csrfToken(forms\streams\LeaveStream::class),
        ]);

        $this->assertResponseCode($response, 302, '/login?redirect_to=%2F');
        $this->assertTrue($stream->sharedWith($user));
    }

    public function testLeaveFailsIfStreamDoesNotExist(): void
    {
        $user = $this->login();
        $other_user = UserFactory::create();
        $stream = StreamFactory::create([
            'owner_id' => $other_user->owner()->id,
        ]);
        $stream->shareWith($user);

        $response = $this->appRun('POST', '/streams/not-an-id/leave', [
            'csrf_token' => $this->csrfToken(forms\streams\LeaveStream::class),
        ]);

        $this->assertResponseCode($response, 404);
        $this->assertTrue($stream->sharedWith($user));
    }

    public function testLeaveFailsIfStreamIsNotShared(): void
    {
        $this->login();
        $other_user = UserFactory::create();
        $stream = StreamFactory::create([
            'owner_id' => $other_user->owner()->id,
            'is_public' => true,
        ]);

        $response = $this->appRun('POST', "/streams/{$stream->id}/leave", [
            'csrf_token' => $this->csrfToken(forms\streams\LeaveStream::class),
        ]);

        $this->assertResponseCode($response, 403);
    }

    public function testLeaveFailsIfUserOwnsTheStream(): void
    {
        $user = $this->login();
        $stream = StreamFactory::create([
            'owner_id' => $user->owner()->id,
        ]);

        $response = $this->appRun('POST', "/streams/{$stream->id}/leave", [
            'csrf_token' => $this->csrfToken(forms\streams\LeaveStream::class),
        ]);

        $this->assertResponseCode($response, 403);
    }

    public function testLeaveFailsIfCsrfIsInvalid(): void
    {
        $user = $this->login();
        $other_user = UserFactory::create();
        $stream = StreamFactory::create([
            'owner_id' => $other_user->owner()->id,
        ]);
        $stream->shareWith($user);

        $response = $this->appRun('POST', "/streams/{$stream->id}/leave", [
            'csrf_token' => 'not the token',
        ]);

        $this->assertResponseCode($response, 302, '/');
        $this->assertTrue($stream->sharedWith($user));
        $error = utils\Notification::popError();
        $this->assertStringContainsString('A security verification failed', $error);
    }
}
