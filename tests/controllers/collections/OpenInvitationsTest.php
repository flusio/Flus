<?php

namespace App\controllers\collections;

use App\forms;
use App\utils;
use tests\factories\CollectionFactory;
use tests\factories\OrganisationFactory;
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
        $collection = CollectionFactory::create([
            'owner_id' => $user->owner()->id,
            'open_invitation_token' => null,
        ]);

        $response = $this->appRun('POST', "/collections/{$collection->id}/open-invitation", [
            'csrf_token' => $this->csrfToken(forms\invitations\ResetOpenInvitation::class),
        ]);

        $this->assertResponseCode($response, 302, "/collections/{$collection->id}/shares");
        $collection = $collection->reload();
        $this->assertNotNull($collection->open_invitation_token);
        $this->assertSame(32, strlen($collection->open_invitation_token));
    }

    public function testUpdateResetsTheOpenInvitation(): void
    {
        $user = $this->login([
            'validated_at' => \Minz\Time::now(),
        ]);
        $collection = CollectionFactory::create([
            'owner_id' => $user->owner()->id,
        ]);
        $collection->resetOpenInvitation();
        $previous_token = $collection->open_invitation_token;

        $response = $this->appRun('POST', "/collections/{$collection->id}/open-invitation", [
            'csrf_token' => $this->csrfToken(forms\invitations\ResetOpenInvitation::class),
        ]);

        $this->assertResponseCode($response, 302, "/collections/{$collection->id}/shares");
        $collection = $collection->reload();
        $this->assertNotNull($collection->open_invitation_token);
        $this->assertNotSame($previous_token, $collection->open_invitation_token);
    }

    public function testUpdateWorksIfCollectionIsSharedWithWriteAccess(): void
    {
        $user = $this->login([
            'validated_at' => \Minz\Time::now(),
        ]);
        $other_user = UserFactory::create();
        $collection = CollectionFactory::create([
            'owner_id' => $other_user->owner()->id,
            'open_invitation_token' => null,
        ]);
        $collection->shareWith($user, 'write');

        $response = $this->appRun('POST', "/collections/{$collection->id}/open-invitation", [
            'csrf_token' => $this->csrfToken(forms\invitations\ResetOpenInvitation::class),
        ]);

        $this->assertResponseCode($response, 302, "/collections/{$collection->id}/shares");
        $collection = $collection->reload();
        $this->assertNotNull($collection->open_invitation_token);
    }

    public function testUpdateRedirectsToLoginIfNotConnected(): void
    {
        $user = UserFactory::create();
        $collection = CollectionFactory::create([
            'owner_id' => $user->owner()->id,
            'open_invitation_token' => null,
        ]);

        $response = $this->appRun('POST', "/collections/{$collection->id}/open-invitation", [
            'csrf_token' => $this->csrfToken(forms\invitations\ResetOpenInvitation::class),
        ]);

        $this->assertResponseCode($response, 302, '/login?redirect_to=%2F');
        $collection = $collection->reload();
        $this->assertNull($collection->open_invitation_token);
    }

    public function testUpdateFailsIfCollectionIsSharedWithReadAccess(): void
    {
        $user = $this->login();
        $other_user = UserFactory::create();
        $collection = CollectionFactory::create([
            'owner_id' => $other_user->owner()->id,
            'open_invitation_token' => null,
        ]);
        $collection->shareWith($user, 'read');

        $response = $this->appRun('POST', "/collections/{$collection->id}/open-invitation", [
            'csrf_token' => $this->csrfToken(forms\invitations\ResetOpenInvitation::class),
        ]);

        $this->assertResponseCode($response, 403);
        $collection = $collection->reload();
        $this->assertNull($collection->open_invitation_token);
    }

    public function testUpdateFailsIfCollectionIsOwnedByOrganisation(): void
    {
        $user = $this->login([
            'validated_at' => \Minz\Time::now(),
        ]);
        $organisation = OrganisationFactory::create();
        $organisation->addMember($user, 'admin', 'support');
        $collection = CollectionFactory::create([
            'owner_id' => $organisation->defaultTeam()->owner()->id,
            'open_invitation_token' => null,
        ]);

        $response = $this->appRun('POST', "/collections/{$collection->id}/open-invitation", [
            'csrf_token' => $this->csrfToken(forms\invitations\ResetOpenInvitation::class),
        ]);

        $this->assertResponseCode($response, 403);
        $collection = $collection->reload();
        $this->assertNull($collection->open_invitation_token);
    }

    public function testUpdateFailsIfUserIsNotValidated(): void
    {
        $user = $this->login([
            'created_at' => \Minz\Time::now(),
            'validated_at' => null,
        ]);
        $collection = CollectionFactory::create([
            'owner_id' => $user->owner()->id,
            'open_invitation_token' => null,
        ]);

        $response = $this->appRun('POST', "/collections/{$collection->id}/open-invitation", [
            'csrf_token' => $this->csrfToken(forms\invitations\ResetOpenInvitation::class),
        ]);

        $this->assertResponseCode($response, 302, "/collections/{$collection->id}/shares");
        $error = utils\Notification::popError();
        $this->assertSame('You must validate your account before inviting people.', $error);
        $collection = $collection->reload();
        $this->assertNull($collection->open_invitation_token);
    }

    public function testUpdateFailsIfCsrfIsInvalid(): void
    {
        $user = $this->login();
        $collection = CollectionFactory::create([
            'owner_id' => $user->owner()->id,
            'open_invitation_token' => null,
        ]);

        $response = $this->appRun('POST', "/collections/{$collection->id}/open-invitation", [
            'csrf_token' => 'not the token',
        ]);

        $this->assertResponseCode($response, 302, "/collections/{$collection->id}/shares");
        $error = utils\Notification::popError();
        $this->assertStringContainsString('A security verification failed', $error);
        $collection = $collection->reload();
        $this->assertNull($collection->open_invitation_token);
    }

    public function testDeleteDisablesTheOpenInvitation(): void
    {
        $user = $this->login();
        $collection = CollectionFactory::create([
            'owner_id' => $user->owner()->id,
        ]);
        $collection->resetOpenInvitation();

        $response = $this->appRun('POST', "/collections/{$collection->id}/open-invitation/delete", [
            'csrf_token' => $this->csrfToken(forms\invitations\DisableOpenInvitation::class),
        ]);

        $this->assertResponseCode($response, 302, "/collections/{$collection->id}/shares");
        $collection = $collection->reload();
        $this->assertNull($collection->open_invitation_token);
    }

    public function testDeleteKeepsTheAccessOfThePeopleWhoJoined(): void
    {
        $user = $this->login();
        $other_user = UserFactory::create();
        $collection = CollectionFactory::create([
            'owner_id' => $user->owner()->id,
        ]);
        $collection->resetOpenInvitation();
        $collection->shareWith($other_user, 'read');

        $response = $this->appRun('POST', "/collections/{$collection->id}/open-invitation/delete", [
            'csrf_token' => $this->csrfToken(forms\invitations\DisableOpenInvitation::class),
        ]);

        $this->assertResponseCode($response, 302, "/collections/{$collection->id}/shares");
        $collection = $collection->reload();
        $this->assertTrue($collection->sharedWith($other_user));
    }

    public function testDeleteFailsIfCollectionIsSharedWithReadAccess(): void
    {
        $user = $this->login();
        $other_user = UserFactory::create();
        $collection = CollectionFactory::create([
            'owner_id' => $other_user->owner()->id,
        ]);
        $collection->shareWith($user, 'read');
        $collection->resetOpenInvitation();

        $response = $this->appRun('POST', "/collections/{$collection->id}/open-invitation/delete", [
            'csrf_token' => $this->csrfToken(forms\invitations\DisableOpenInvitation::class),
        ]);

        $this->assertResponseCode($response, 403);
        $collection = $collection->reload();
        $this->assertNotNull($collection->open_invitation_token);
    }

    public function testDeleteFailsIfCsrfIsInvalid(): void
    {
        $user = $this->login();
        $collection = CollectionFactory::create([
            'owner_id' => $user->owner()->id,
        ]);
        $collection->resetOpenInvitation();

        $response = $this->appRun('POST', "/collections/{$collection->id}/open-invitation/delete", [
            'csrf_token' => 'not the token',
        ]);

        $this->assertResponseCode($response, 302, "/collections/{$collection->id}/shares");
        $error = utils\Notification::popError();
        $this->assertStringContainsString('A security verification failed', $error);
        $collection = $collection->reload();
        $this->assertNotNull($collection->open_invitation_token);
    }
}
