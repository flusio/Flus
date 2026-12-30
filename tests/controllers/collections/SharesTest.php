<?php

namespace App\controllers\collections;

use App\forms;
use App\models;
use App\utils;
use tests\factories\CollectionFactory;
use tests\factories\InvitationFactory;
use tests\factories\OrganisationFactory;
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
        $collection_name = $this->fake('text', 50);
        $collection = CollectionFactory::create([
            'owner_id' => $user->owner()->id,
            'name' => $collection_name,
        ]);

        $response = $this->appRun('GET', "/collections/{$collection->id}/shares");

        $this->assertResponseCode($response, 200);
        $this->assertResponseTemplateName($response, 'collections/shares/index.html.twig');
        $this->assertResponseContains($response, $collection_name);
    }

    public function testIndexRendersExistingShares(): void
    {
        $user = $this->login();
        /** @var string */
        $username = $this->fake('username');
        $other_user = UserFactory::create([
            'username' => $username,
        ]);
        $collection = CollectionFactory::create([
            'owner_id' => $user->owner()->id,
        ]);
        $collection->shareWith($other_user, 'read');

        $response = $this->appRun('GET', "/collections/{$collection->id}/shares");

        $this->assertResponseContains($response, $username);
    }

    public function testIndexWorksIfCollectionIsSharedWithWriteAccess(): void
    {
        $user = $this->login();
        $other_user = UserFactory::create();
        /** @var string */
        $collection_name = $this->fake('text', 50);
        $collection = CollectionFactory::create([
            'owner_id' => $other_user->owner()->id,
            'name' => $collection_name,
        ]);
        $collection->shareWith($user, 'write');

        $response = $this->appRun('GET', "/collections/{$collection->id}/shares");

        $this->assertResponseCode($response, 200);
        $this->assertResponseTemplateName($response, 'collections/shares/index.html.twig');
        $this->assertResponseContains($response, $collection_name);
    }

    public function testIndexRedirectsIfNotConnected(): void
    {
        $user = UserFactory::create();
        $collection = CollectionFactory::create([
            'owner_id' => $user->owner()->id,
        ]);

        $response = $this->appRun('GET', "/collections/{$collection->id}/shares");

        $redirect_to = urlencode("/collections/{$collection->id}/shares");
        $this->assertResponseCode($response, 302, "/login?redirect_to={$redirect_to}");
    }

    public function testIndexFailsIfCollectionDoesNotExist(): void
    {
        $user = $this->login();
        CollectionFactory::create([
            'owner_id' => $user->owner()->id,
        ]);

        $response = $this->appRun('GET', '/collections/not-an-id/shares');

        $this->assertResponseCode($response, 404);
    }

    public function testIndexFailsIfCollectionIsNotShared(): void
    {
        $this->login();
        $other_user = UserFactory::create();
        $collection = CollectionFactory::create([
            'owner_id' => $other_user->owner()->id,
        ]);

        $response = $this->appRun('GET', "/collections/{$collection->id}/shares");

        $this->assertResponseCode($response, 403);
    }

    public function testIndexFailsIfCollectionIsOwnedByOrganisation(): void
    {
        $user = $this->login();
        $organisation = OrganisationFactory::create();
        $organisation->addMember($user, 'admin', 'support');
        $collection = CollectionFactory::create([
            'owner_id' => $organisation->defaultTeam()->owner()->id,
        ]);

        $response = $this->appRun('GET', "/collections/{$collection->id}/shares");

        $this->assertResponseCode($response, 403);
    }

    public function testIndexFailsIfCollectionIsSharedWithReadAccess(): void
    {
        $user = $this->login();
        $other_user = UserFactory::create();
        $collection = CollectionFactory::create([
            'owner_id' => $other_user->owner()->id,
        ]);
        $collection->shareWith($user, 'read');

        $response = $this->appRun('GET', "/collections/{$collection->id}/shares");

        $this->assertResponseCode($response, 403);
    }

    public function testUpdateChangesShareType(): void
    {
        $user = $this->login();
        $other_user = UserFactory::create();
        $collection = CollectionFactory::create([
            'owner_id' => $user->owner()->id,
        ]);
        $collection_share = $collection->shareWith($other_user, 'read');

        $response = $this->appRun('POST', "/collections/{$collection->id}/shares/{$collection_share->id}", [
            'type' => 'write',
            'csrf_token' => $this->csrfToken(forms\collections\EditCollectionShare::class),
        ]);

        $this->assertResponseCode($response, 302, "/collections/{$collection->id}/shares");
        $this->assertTrue($collection->sharedWith($other_user, 'write'));
    }

    public function testUpdateToReadAccessDeletesTheInvitationsOfTheUser(): void
    {
        $user = $this->login();
        $other_user = UserFactory::create();
        $collection = CollectionFactory::create([
            'owner_id' => $user->owner()->id,
        ]);
        $collection_share = $collection->shareWith($other_user, 'write');
        $other_user_invitation = InvitationFactory::invite($other_user, 'alix@example.org', to: $collection);
        $user_invitation = InvitationFactory::invite($user, 'charlie@example.org', to: $collection);

        $response = $this->appRun('POST', "/collections/{$collection->id}/shares/{$collection_share->id}", [
            'type' => 'read',
            'csrf_token' => $this->csrfToken(forms\collections\EditCollectionShare::class),
        ]);

        $this->assertResponseCode($response, 302, "/collections/{$collection->id}/shares");
        $this->assertFalse(models\Invitation::exists($other_user_invitation->id));
        $this->assertFalse(models\Token::exists($other_user_invitation->token));
        $this->assertTrue(models\Invitation::exists($user_invitation->id));
    }

    public function testUpdateWorksIfCollectionIsSharedWithWriteAccess(): void
    {
        $user = $this->login();
        $other_user = UserFactory::create();
        $yet_another_user = UserFactory::create();
        $collection = CollectionFactory::create([
            'owner_id' => $other_user->owner()->id,
        ]);
        $collection->shareWith($user, 'write');
        $collection_share = $collection->shareWith($yet_another_user, 'write');

        $response = $this->appRun('POST', "/collections/{$collection->id}/shares/{$collection_share->id}", [
            'type' => 'read',
            'csrf_token' => $this->csrfToken(forms\collections\EditCollectionShare::class),
        ]);

        $this->assertResponseCode($response, 302, "/collections/{$collection->id}/shares");
        $this->assertTrue($collection->sharedWith($yet_another_user, 'read'));
        $this->assertFalse($collection->sharedWith($yet_another_user, 'write'));
    }

    public function testUpdateRedirectsToLoginIfNotConnected(): void
    {
        $user = UserFactory::create();
        $other_user = UserFactory::create();
        $collection = CollectionFactory::create([
            'owner_id' => $user->owner()->id,
        ]);
        $collection_share = $collection->shareWith($other_user, 'read');

        $response = $this->appRun('POST', "/collections/{$collection->id}/shares/{$collection_share->id}", [
            'type' => 'write',
            'csrf_token' => $this->csrfToken(forms\collections\EditCollectionShare::class),
        ]);

        $this->assertResponseCode($response, 302, '/login?redirect_to=%2F');
        $this->assertFalse($collection->sharedWith($other_user, 'write'));
    }

    public function testUpdateFailsIfCollectionDoesNotExist(): void
    {
        $user = $this->login();
        $other_user = UserFactory::create();
        $collection = CollectionFactory::create([
            'owner_id' => $user->owner()->id,
        ]);
        $collection_share = $collection->shareWith($other_user, 'read');

        $response = $this->appRun('POST', "/collections/not-an-id/shares/{$collection_share->id}", [
            'type' => 'write',
            'csrf_token' => $this->csrfToken(forms\collections\EditCollectionShare::class),
        ]);

        $this->assertResponseCode($response, 404);
        $this->assertFalse($collection->sharedWith($other_user, 'write'));
    }

    public function testUpdateFailsIfShareDoesNotExist(): void
    {
        $user = $this->login();
        $collection = CollectionFactory::create([
            'owner_id' => $user->owner()->id,
        ]);

        $response = $this->appRun('POST', "/collections/{$collection->id}/shares/not-an-id", [
            'type' => 'write',
            'csrf_token' => $this->csrfToken(forms\collections\EditCollectionShare::class),
        ]);

        $this->assertResponseCode($response, 404);
    }

    public function testUpdateFailsIfShareConcernsAnotherCollection(): void
    {
        $user = $this->login();
        $other_user = UserFactory::create();
        $collection = CollectionFactory::create([
            'owner_id' => $user->owner()->id,
        ]);
        $other_collection = CollectionFactory::create([
            'owner_id' => $other_user->owner()->id,
        ]);
        $collection_share = $other_collection->shareWith($user, 'read');

        $response = $this->appRun('POST', "/collections/{$collection->id}/shares/{$collection_share->id}", [
            'type' => 'write',
            'csrf_token' => $this->csrfToken(forms\collections\EditCollectionShare::class),
        ]);

        $this->assertResponseCode($response, 404);
        $this->assertFalse($other_collection->sharedWith($user, 'write'));
    }

    public function testUpdateFailsIfCollectionIsNotShared(): void
    {
        $this->login();
        $other_user = UserFactory::create();
        $yet_another_user = UserFactory::create();
        $collection = CollectionFactory::create([
            'owner_id' => $other_user->owner()->id,
            'is_public' => true,
        ]);
        $collection_share = $collection->shareWith($yet_another_user, 'read');

        $response = $this->appRun('POST', "/collections/{$collection->id}/shares/{$collection_share->id}", [
            'type' => 'write',
            'csrf_token' => $this->csrfToken(forms\collections\EditCollectionShare::class),
        ]);

        $this->assertResponseCode($response, 403);
        $this->assertFalse($collection->sharedWith($yet_another_user, 'write'));
    }

    public function testUpdateFailsIfCollectionIsSharedWithReadAccess(): void
    {
        $user = $this->login();
        $other_user = UserFactory::create();
        $collection = CollectionFactory::create([
            'owner_id' => $other_user->owner()->id,
        ]);
        $collection_share = $collection->shareWith($user, 'read');

        $response = $this->appRun('POST', "/collections/{$collection->id}/shares/{$collection_share->id}", [
            'type' => 'write',
            'csrf_token' => $this->csrfToken(forms\collections\EditCollectionShare::class),
        ]);

        $this->assertResponseCode($response, 403);
        $this->assertFalse($collection->sharedWith($user, 'write'));
    }

    public function testUpdateFailsIfTypeIsInvalid(): void
    {
        $user = $this->login();
        $other_user = UserFactory::create();
        $collection = CollectionFactory::create([
            'owner_id' => $user->owner()->id,
        ]);
        $collection_share = $collection->shareWith($other_user, 'read');

        $response = $this->appRun('POST', "/collections/{$collection->id}/shares/{$collection_share->id}", [
            'type' => 'not a type',
            'csrf_token' => $this->csrfToken(forms\collections\EditCollectionShare::class),
        ]);

        $this->assertResponseCode($response, 302, "/collections/{$collection->id}/shares");
        $error = utils\Notification::popError();
        $this->assertSame('The type is invalid.', $error);
        $this->assertTrue($collection->sharedWith($other_user, 'read'));
        $this->assertFalse($collection->sharedWith($other_user, 'write'));
    }

    public function testUpdateFailsIfCsrfIsInvalid(): void
    {
        $user = $this->login();
        $other_user = UserFactory::create();
        $collection = CollectionFactory::create([
            'owner_id' => $user->owner()->id,
        ]);
        $collection_share = $collection->shareWith($other_user, 'read');

        $response = $this->appRun('POST', "/collections/{$collection->id}/shares/{$collection_share->id}", [
            'type' => 'write',
            'csrf_token' => 'not the token',
        ]);

        $this->assertResponseCode($response, 302, "/collections/{$collection->id}/shares");
        $error = utils\Notification::popError();
        $this->assertStringContainsString('A security verification failed', $error);
        $this->assertFalse($collection->sharedWith($other_user, 'write'));
    }

    public function testDeleteDeletesCollectionShare(): void
    {
        $user = $this->login();
        $other_user = UserFactory::create();
        $collection = CollectionFactory::create([
            'owner_id' => $user->owner()->id,
        ]);
        $collection->shareWith($other_user, 'read');

        $this->assertTrue($collection->sharedWith($other_user));

        $response = $this->appRun('POST', "/collections/{$collection->id}/unshare", [
            'user_id' => $other_user->id,
            'csrf_token' => $this->csrfToken(forms\collections\UnshareCollection::class),
        ]);

        $this->assertResponseCode($response, 302, "/collections/{$collection->id}/shares");
        $collection = $collection->reload();
        $this->assertFalse($collection->sharedWith($other_user));
    }

    public function testDeleteDeletesTheInvitationsOfTheUser(): void
    {
        $user = $this->login();
        $other_user = UserFactory::create();
        $collection = CollectionFactory::create([
            'owner_id' => $user->owner()->id,
        ]);
        $collection->shareWith($other_user, 'write');
        $other_user_invitation = InvitationFactory::invite($other_user, 'alix@example.org', to: $collection);
        $user_invitation = InvitationFactory::invite($user, 'charlie@example.org', to: $collection);

        $response = $this->appRun('POST', "/collections/{$collection->id}/unshare", [
            'user_id' => $other_user->id,
            'csrf_token' => $this->csrfToken(forms\collections\UnshareCollection::class),
        ]);

        $this->assertResponseCode($response, 302, "/collections/{$collection->id}/shares");
        $this->assertFalse(models\Invitation::exists($other_user_invitation->id));
        $this->assertTrue(models\Invitation::exists($user_invitation->id));
    }

    public function testDeleteWorksIfCollectionIsSharedWithWriteAccess(): void
    {
        $user = $this->login();
        $other_user = UserFactory::create();
        $yet_another_user = UserFactory::create();
        $collection = CollectionFactory::create([
            'owner_id' => $other_user->owner()->id,
            'is_public' => true,
        ]);
        $collection->shareWith($user, 'write');
        $collection->shareWith($yet_another_user, 'read');

        $response = $this->appRun('POST', "/collections/{$collection->id}/unshare", [
            'user_id' => $yet_another_user->id,
            'csrf_token' => $this->csrfToken(forms\collections\UnshareCollection::class),
        ]);

        $this->assertResponseCode($response, 302, "/collections/{$collection->id}/shares");
        $this->assertFalse($collection->sharedWith($yet_another_user));
    }

    public function testDeleteRedirectsToLoginIfNotConnected(): void
    {
        $user = UserFactory::create();
        $other_user = UserFactory::create();
        $collection = CollectionFactory::create([
            'owner_id' => $user->owner()->id,
        ]);
        $collection->shareWith($other_user, 'read');

        $response = $this->appRun('POST', "/collections/{$collection->id}/unshare", [
            'user_id' => $other_user->id,
            'csrf_token' => $this->csrfToken(forms\collections\UnshareCollection::class),
        ]);

        $this->assertResponseCode($response, 302, '/login?redirect_to=%2F');
        $this->assertTrue($collection->sharedWith($other_user));
    }

    public function testDeleteFailsIfCollectionDoesNotExist(): void
    {
        $user = $this->login();
        $other_user = UserFactory::create();
        $collection = CollectionFactory::create([
            'owner_id' => $user->owner()->id,
        ]);
        $collection->shareWith($other_user, 'read');

        $response = $this->appRun('POST', '/collections/not-an-id/unshare', [
            'user_id' => $other_user->id,
            'csrf_token' => $this->csrfToken(forms\collections\UnshareCollection::class),
        ]);

        $this->assertResponseCode($response, 404);
        $this->assertTrue($collection->sharedWith($other_user));
    }

    public function testDeleteFailsIfCollectionIsNotShared(): void
    {
        $this->login();
        $other_user = UserFactory::create();
        $yet_another_user = UserFactory::create();
        $collection = CollectionFactory::create([
            'owner_id' => $other_user->owner()->id,
            'is_public' => true,
        ]);
        $collection->shareWith($yet_another_user, 'read');

        $response = $this->appRun('POST', "/collections/{$collection->id}/unshare", [
            'user_id' => $yet_another_user->id,
            'csrf_token' => $this->csrfToken(forms\collections\UnshareCollection::class),
        ]);

        $this->assertResponseCode($response, 403);
        $this->assertTrue($collection->sharedWith($yet_another_user));
    }

    public function testDeleteFailsIfCollectionIsSharedWithReadAccess(): void
    {
        $user = $this->login();
        $other_user = UserFactory::create();
        $yet_another_user = UserFactory::create();
        $collection = CollectionFactory::create([
            'owner_id' => $other_user->owner()->id,
            'is_public' => true,
        ]);
        $collection->shareWith($user, 'read');
        $collection->shareWith($yet_another_user, 'read');

        $response = $this->appRun('POST', "/collections/{$collection->id}/unshare", [
            'user_id' => $yet_another_user->id,
            'csrf_token' => $this->csrfToken(forms\collections\UnshareCollection::class),
        ]);

        $this->assertResponseCode($response, 403);
        $this->assertTrue($collection->sharedWith($yet_another_user));
    }

    public function testDeleteFailsIfUserIsInvalid(): void
    {
        $user = $this->login();
        $other_user = UserFactory::create();
        $collection = CollectionFactory::create([
            'owner_id' => $user->owner()->id,
        ]);
        $collection->shareWith($other_user, 'read');

        $response = $this->appRun('POST', "/collections/{$collection->id}/unshare", [
            'user_id' => 'not an id',
            'csrf_token' => $this->csrfToken(forms\collections\UnshareCollection::class),
        ]);

        $this->assertResponseCode($response, 302, "/collections/{$collection->id}/shares");
        $error = utils\Notification::popError();
        $this->assertSame('This user doesn’t exist.', $error);
        $this->assertTrue($collection->sharedWith($other_user));
    }

    public function testDeleteFailsIfCsrfIsInvalid(): void
    {
        $user = $this->login();
        $other_user = UserFactory::create();
        $collection = CollectionFactory::create([
            'owner_id' => $user->owner()->id,
        ]);
        $collection->shareWith($other_user, 'read');

        $response = $this->appRun('POST', "/collections/{$collection->id}/unshare", [
            'user_id' => $other_user->id,
            'csrf_token' => 'not the token',
        ]);

        $this->assertResponseCode($response, 302, "/collections/{$collection->id}/shares");
        $error = utils\Notification::popError();
        $this->assertStringContainsString('A security verification failed', $error);
        $this->assertTrue($collection->sharedWith($other_user));
    }

    public function testLeaveRemovesAccessAndRedirects(): void
    {
        $user = $this->login();
        $other_user = UserFactory::create();
        /** @var string */
        $name = $this->fake('words', 3, true);
        $collection = CollectionFactory::create([
            'owner_id' => $other_user->owner()->id,
            'name' => $name,
            'is_public' => false,
        ]);
        $collection->shareWith($user, 'read');

        $response = $this->appRun('POST', "/collections/{$collection->id}/leave", [
            'csrf_token' => $this->csrfToken(forms\collections\LeaveCollection::class),
        ]);

        $this->assertResponseCode($response, 302, '/links');
        $this->assertFalse($collection->sharedWith($user));
        $success = utils\Notification::popSuccess();
        $this->assertSame("You left the collection “{$name}”.", $success);
    }

    public function testLeaveDeletesTheInvitationsOfTheUser(): void
    {
        $user = $this->login();
        $other_user = UserFactory::create();
        $collection = CollectionFactory::create([
            'owner_id' => $other_user->owner()->id,
        ]);
        $collection->shareWith($user, 'write');
        $user_invitation = InvitationFactory::invite($user, 'alix@example.org', to: $collection);
        $other_user_invitation = InvitationFactory::invite($other_user, 'charlie@example.org', to: $collection);

        $response = $this->appRun('POST', "/collections/{$collection->id}/leave", [
            'csrf_token' => $this->csrfToken(forms\collections\LeaveCollection::class),
        ]);

        $this->assertResponseCode($response, 302);
        $this->assertFalse(models\Invitation::exists($user_invitation->id));
        $this->assertTrue(models\Invitation::exists($other_user_invitation->id));
    }

    public function testLeaveRedirectsToCollectionIfItIsPublic(): void
    {
        $user = $this->login();
        $other_user = UserFactory::create();
        $collection = CollectionFactory::create([
            'owner_id' => $other_user->owner()->id,
            'is_public' => true,
        ]);
        $collection->shareWith($user, 'read');

        $response = $this->appRun('POST', "/collections/{$collection->id}/leave", [
            'csrf_token' => $this->csrfToken(forms\collections\LeaveCollection::class),
        ]);

        $this->assertResponseCode($response, 302, "/collections/{$collection->id}");
        $this->assertFalse($collection->sharedWith($user));
    }

    public function testLeaveRedirectsToLoginIfNotConnected(): void
    {
        $user = UserFactory::create();
        $other_user = UserFactory::create();
        $collection = CollectionFactory::create([
            'owner_id' => $other_user->owner()->id,
        ]);
        $collection->shareWith($user, 'read');

        $response = $this->appRun('POST', "/collections/{$collection->id}/leave", [
            'csrf_token' => $this->csrfToken(forms\collections\LeaveCollection::class),
        ]);

        $this->assertResponseCode($response, 302, '/login?redirect_to=%2F');
        $this->assertTrue($collection->sharedWith($user));
    }

    public function testLeaveFailsIfCollectionDoesNotExist(): void
    {
        $user = $this->login();
        $other_user = UserFactory::create();
        $collection = CollectionFactory::create([
            'owner_id' => $other_user->owner()->id,
        ]);
        $collection->shareWith($user, 'read');

        $response = $this->appRun('POST', '/collections/not-an-id/leave', [
            'csrf_token' => $this->csrfToken(forms\collections\LeaveCollection::class),
        ]);

        $this->assertResponseCode($response, 404);
        $this->assertTrue($collection->sharedWith($user));
    }

    public function testLeaveFailsIfCollectionIsNotShared(): void
    {
        $this->login();
        $other_user = UserFactory::create();
        $collection = CollectionFactory::create([
            'owner_id' => $other_user->owner()->id,
            'is_public' => true,
        ]);

        $response = $this->appRun('POST', "/collections/{$collection->id}/leave", [
            'csrf_token' => $this->csrfToken(forms\collections\LeaveCollection::class),
        ]);

        $this->assertResponseCode($response, 403);
    }

    public function testLeaveFailsIfUserOwnsTheCollection(): void
    {
        $user = $this->login();
        $collection = CollectionFactory::create([
            'owner_id' => $user->owner()->id,
        ]);

        $response = $this->appRun('POST', "/collections/{$collection->id}/leave", [
            'csrf_token' => $this->csrfToken(forms\collections\LeaveCollection::class),
        ]);

        $this->assertResponseCode($response, 403);
    }

    public function testLeaveFailsIfCsrfIsInvalid(): void
    {
        $user = $this->login();
        $other_user = UserFactory::create();
        $collection = CollectionFactory::create([
            'owner_id' => $other_user->owner()->id,
        ]);
        $collection->shareWith($user, 'read');

        $response = $this->appRun('POST', "/collections/{$collection->id}/leave", [
            'csrf_token' => 'not the token',
        ]);

        $this->assertResponseCode($response, 302, '/');
        $this->assertTrue($collection->sharedWith($user));
        $error = utils\Notification::popError();
        $this->assertStringContainsString('A security verification failed', $error);
    }
}
