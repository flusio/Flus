<?php

namespace App\controllers;

use App\forms;
use App\models;
use App\utils;
use tests\factories\CollectionFactory;
use tests\factories\OrganisationFactory;
use tests\factories\StreamFactory;
use tests\factories\UserFactory;

class OpenInvitationsTest extends \PHPUnit\Framework\TestCase
{
    use \Minz\Tests\ApplicationHelper;
    use \Minz\Tests\CsrfHelper;
    use \Minz\Tests\InitializerHelper;
    use \Minz\Tests\ResponseAsserts;
    use \tests\FakerHelper;
    use \tests\LoginHelper;

    public function testShowProposesToJoin(): void
    {
        $this->login([
            'validated_at' => \Minz\Time::now(),
        ]);
        $user = UserFactory::create([
            'username' => 'Alix',
        ]);
        /** @var string */
        $collection_name = $this->fake('words', 3, true);
        $collection = CollectionFactory::create([
            'owner_id' => $user->owner()->id,
            'name' => $collection_name,
        ]);
        $collection->resetOpenInvitation();

        $response = $this->appRun('GET', "/join/{$collection->open_invitation_token}");

        $this->assertResponseCode($response, 200);
        $this->assertResponseTemplateName($response, 'open_invitations/show.html.twig');
        $this->assertResponseContains($response, "Alix invites you to access the collection “{$collection_name}”.");
        $this->assertResponseContains($response, 'Join');
    }

    public function testShowRendersStreamInvitation(): void
    {
        $this->login([
            'validated_at' => \Minz\Time::now(),
        ]);
        $user = UserFactory::create([
            'username' => 'Alix',
        ]);
        /** @var string */
        $stream_name = $this->fake('words', 3, true);
        $stream = StreamFactory::create([
            'owner_id' => $user->owner()->id,
            'name' => $stream_name,
        ]);
        $stream->resetOpenInvitation();

        $response = $this->appRun('GET', "/join/{$stream->open_invitation_token}");

        $this->assertResponseCode($response, 200);
        $this->assertResponseContains($response, "Alix invites you to access the stream “{$stream_name}”.");
    }

    public function testShowRendersOrganisationInvitation(): void
    {
        $this->login([
            'validated_at' => \Minz\Time::now(),
        ]);
        $organisation = OrganisationFactory::create([
            'name' => 'Flus Corp',
        ]);
        $admin = UserFactory::create();
        $organisation->resetOpenInvitation($admin);

        $response = $this->appRun('GET', "/join/{$organisation->open_invitation_token}");

        $this->assertResponseCode($response, 200);
        $this->assertResponseContains($response, 'You are invited to join the organisation “Flus Corp”.');
        $this->assertResponseContains($response, 'Join');
    }

    public function testShowProposesToLogInOrRegisterIfNotConnected(): void
    {
        $user = UserFactory::create();
        $collection = CollectionFactory::create([
            'owner_id' => $user->owner()->id,
        ]);
        $collection->resetOpenInvitation();

        $response = $this->appRun('GET', "/join/{$collection->open_invitation_token}");

        $this->assertResponseCode($response, 200);
        $redirect_to = urlencode("/join/{$collection->open_invitation_token}");
        $this->assertResponseContains($response, "/login?redirect_to={$redirect_to}");
        $this->assertResponseContains($response, "/registration?redirect_to={$redirect_to}");
    }

    public function testShowAsksToValidateTheAccount(): void
    {
        $this->login([
            'created_at' => \Minz\Time::now(),
            'validated_at' => null,
        ]);
        $user = UserFactory::create();
        $collection = CollectionFactory::create([
            'owner_id' => $user->owner()->id,
        ]);
        $collection->resetOpenInvitation();

        $response = $this->appRun('GET', "/join/{$collection->open_invitation_token}");

        $this->assertResponseCode($response, 200);
        $this->assertResponseContains($response, 'You must validate your account before joining.');
        $this->assertResponseNotContains($response, 'Join');
    }

    public function testShowTellsIfTheUserAlreadyHasAccess(): void
    {
        $user = $this->login();
        $other_user = UserFactory::create();
        $collection = CollectionFactory::create([
            'owner_id' => $other_user->owner()->id,
        ]);
        $collection->shareWith($user, 'read');
        $collection->resetOpenInvitation();

        $response = $this->appRun('GET', "/join/{$collection->open_invitation_token}");

        $this->assertResponseCode($response, 200);
        $this->assertResponseContains($response, 'You already have access.');
        $this->assertResponseNotContains($response, 'Join');
    }

    public function testShowTellsTheOwnerThatTheyAlreadyHaveAccess(): void
    {
        $user = $this->login();
        $collection = CollectionFactory::create([
            'owner_id' => $user->owner()->id,
        ]);
        $collection->resetOpenInvitation();

        $response = $this->appRun('GET', "/join/{$collection->open_invitation_token}");

        $this->assertResponseCode($response, 200);
        $this->assertResponseContains($response, 'You already have access.');
    }

    public function testShowFailsIfTokenIsInvalid(): void
    {
        $this->login();
        $user = UserFactory::create();
        /** @var string */
        $collection_name = $this->fake('words', 3, true);
        $collection = CollectionFactory::create([
            'owner_id' => $user->owner()->id,
            'name' => $collection_name,
        ]);
        $collection->resetOpenInvitation();
        $previous_token = $collection->open_invitation_token;
        $collection->resetOpenInvitation();

        $response = $this->appRun('GET', "/join/{$previous_token}");

        $this->assertResponseCode($response, 404);
        $this->assertResponseTemplateName($response, 'invitations/invalid.html.twig');
        $this->assertResponseContains($response, 'This invitation is no longer valid.');
        $this->assertResponseNotContains($response, $collection_name);
    }

    public function testJoinSharesTheCollectionWithReadAccess(): void
    {
        $user = $this->login([
            'validated_at' => \Minz\Time::now(),
        ]);
        $other_user = UserFactory::create();
        /** @var string */
        $collection_name = $this->fake('words', 3, true);
        $collection = CollectionFactory::create([
            'owner_id' => $other_user->owner()->id,
            'name' => $collection_name,
        ]);
        $collection->resetOpenInvitation();

        $response = $this->appRun('POST', "/join/{$collection->open_invitation_token}", [
            'csrf_token' => $this->csrfToken(forms\invitations\JoinWithOpenInvitation::class),
        ]);

        $this->assertResponseCode($response, 302, "/collections/{$collection->id}");
        $collection = $collection->reload();
        $this->assertTrue($collection->sharedWith($user, 'read'));
        $this->assertFalse($collection->sharedWith($user, 'write'));
        $success = utils\Notification::popSuccess();
        $this->assertSame("You now have access to “{$collection_name}”.", $success);
    }

    public function testJoinSharesTheStream(): void
    {
        $user = $this->login([
            'validated_at' => \Minz\Time::now(),
        ]);
        $other_user = UserFactory::create();
        /** @var string */
        $stream_name = $this->fake('words', 3, true);
        $stream = StreamFactory::create([
            'owner_id' => $other_user->owner()->id,
            'name' => $stream_name,
        ]);
        $stream->resetOpenInvitation();

        $response = $this->appRun('POST', "/join/{$stream->open_invitation_token}", [
            'csrf_token' => $this->csrfToken(forms\invitations\JoinWithOpenInvitation::class),
        ]);

        $this->assertResponseCode($response, 302, "/streams/{$stream->id}");
        $stream = $stream->reload();
        $this->assertTrue($stream->sharedWith($user));
        $success = utils\Notification::popSuccess();
        $this->assertSame("You now have access to “{$stream_name}”.", $success);
    }

    public function testJoinMakesTheUserAMemberOfTheOrganisation(): void
    {
        $user = $this->login([
            'validated_at' => \Minz\Time::now(),
        ]);
        $organisation = OrganisationFactory::create([
            'name' => 'Flus Corp',
        ]);
        $admin = UserFactory::create();
        $organisation->resetOpenInvitation($admin);

        $response = $this->appRun('POST', "/join/{$organisation->open_invitation_token}", [
            'csrf_token' => $this->csrfToken(forms\invitations\JoinWithOpenInvitation::class),
        ]);

        $this->assertResponseCode($response, 302, "/organisations/{$organisation->id}");
        $organisation = $organisation->reload();
        $this->assertTrue($organisation->hasMember($user));
        $this->assertFalse($organisation->hasAdmin($user));
        $success = utils\Notification::popSuccess();
        $this->assertSame('You are now a member of “Flus Corp”.', $success);
    }

    public function testJoinRecordsAnEventIfTheUserJoinsAnOrganisation(): void
    {
        $user = $this->login([
            'validated_at' => \Minz\Time::now(),
            'username' => 'Alix Hambourg',
        ]);
        $organisation = OrganisationFactory::create();
        $admin = UserFactory::create();
        $organisation->resetOpenInvitation($admin);

        $response = $this->appRun('POST', "/join/{$organisation->open_invitation_token}", [
            'csrf_token' => $this->csrfToken(forms\invitations\JoinWithOpenInvitation::class),
        ]);

        $this->assertResponseCode($response, 302, "/organisations/{$organisation->id}");
        $event = models\OrganisationEvent::requireBy([
            'organisation_id' => $organisation->id,
            'type' => 'member_added',
        ]);
        $this->assertSame(['via' => 'open_invitation'], $event->metadata);
        $this->assertSame('user', $event->actor_type);
        $this->assertSame($user->id, $event->actor_user_id);
        $this->assertSame('Alix Hambourg', $event->actor_label);
        $this->assertSame('user', $event->target_type);
        $this->assertSame($user->id, $event->target_user_id);
        $this->assertSame('Alix Hambourg', $event->target_label);
        $this->assertNull($event->invitation_id);
    }

    public function testJoinFailsIfUserIsAlreadyMemberOfTheOrganisation(): void
    {
        $user = $this->login([
            'validated_at' => \Minz\Time::now(),
        ]);
        $organisation = OrganisationFactory::create();
        $organisation->addMember($user, 'admin', 'support');
        $organisation->resetOpenInvitation($user);

        $response = $this->appRun('POST', "/join/{$organisation->open_invitation_token}", [
            'csrf_token' => $this->csrfToken(forms\invitations\JoinWithOpenInvitation::class),
        ]);

        $this->assertResponseCode($response, 403);
        $organisation = $organisation->reload();
        $this->assertTrue($organisation->hasAdmin($user));
    }

    public function testJoinFailsIfTheOrganisationLinkIsDisabled(): void
    {
        $user = $this->login([
            'validated_at' => \Minz\Time::now(),
        ]);
        $organisation = OrganisationFactory::create();
        $admin = UserFactory::create();
        $organisation->resetOpenInvitation($admin);
        $token = $organisation->open_invitation_token;
        $organisation->disableOpenInvitation($admin);

        $response = $this->appRun('POST', "/join/{$token}", [
            'csrf_token' => $this->csrfToken(forms\invitations\JoinWithOpenInvitation::class),
        ]);

        $this->assertResponseCode($response, 404);
        $organisation = $organisation->reload();
        $this->assertFalse($organisation->hasMember($user));
    }

    public function testJoinRedirectsToLoginIfNotConnected(): void
    {
        $user = UserFactory::create();
        $collection = CollectionFactory::create([
            'owner_id' => $user->owner()->id,
        ]);
        $collection->resetOpenInvitation();

        $response = $this->appRun('POST', "/join/{$collection->open_invitation_token}", [
            'csrf_token' => $this->csrfToken(forms\invitations\JoinWithOpenInvitation::class),
        ]);

        $redirect_to = urlencode("/join/{$collection->open_invitation_token}");
        $this->assertResponseCode($response, 302, "/login?redirect_to={$redirect_to}");
        $collection = $collection->reload();
        $this->assertEmpty($collection->shares());
    }

    public function testJoinFailsIfUserIsNotValidated(): void
    {
        $user = $this->login([
            'created_at' => \Minz\Time::now(),
            'validated_at' => null,
        ]);
        $other_user = UserFactory::create();
        $collection = CollectionFactory::create([
            'owner_id' => $other_user->owner()->id,
        ]);
        $collection->resetOpenInvitation();

        $response = $this->appRun('POST', "/join/{$collection->open_invitation_token}", [
            'csrf_token' => $this->csrfToken(forms\invitations\JoinWithOpenInvitation::class),
        ]);

        $this->assertResponseCode($response, 400);
        $this->assertResponseContains($response, 'You must validate your account before joining.');
        $collection = $collection->reload();
        $this->assertFalse($collection->sharedWith($user));
    }

    public function testJoinFailsIfUserAlreadyHasAccess(): void
    {
        $user = $this->login();
        $other_user = UserFactory::create();
        $collection = CollectionFactory::create([
            'owner_id' => $other_user->owner()->id,
        ]);
        $collection->shareWith($user, 'write');
        $collection->resetOpenInvitation();

        $response = $this->appRun('POST', "/join/{$collection->open_invitation_token}", [
            'csrf_token' => $this->csrfToken(forms\invitations\JoinWithOpenInvitation::class),
        ]);

        $this->assertResponseCode($response, 403);
        $collection = $collection->reload();
        $this->assertTrue($collection->sharedWith($user, 'write'));
    }

    public function testJoinFailsIfCollectionIsOwnedByOrganisation(): void
    {
        $user = $this->login([
            'validated_at' => \Minz\Time::now(),
        ]);
        $organisation = OrganisationFactory::create();
        $collection = CollectionFactory::create([
            'owner_id' => $organisation->defaultTeam()->owner()->id,
            'is_public' => false,
        ]);
        $collection->resetOpenInvitation();

        $response = $this->appRun('POST', "/join/{$collection->open_invitation_token}", [
            'csrf_token' => $this->csrfToken(forms\invitations\JoinWithOpenInvitation::class),
        ]);

        $this->assertResponseCode($response, 403);
        $this->assertFalse($collection->sharedWith($user));
    }

    public function testJoinFailsIfLinkIsDisabled(): void
    {
        $user = $this->login();
        $other_user = UserFactory::create();
        $collection = CollectionFactory::create([
            'owner_id' => $other_user->owner()->id,
        ]);
        $collection->resetOpenInvitation();
        $token = $collection->open_invitation_token;
        $collection->disableOpenInvitation();

        $response = $this->appRun('POST', "/join/{$token}", [
            'csrf_token' => $this->csrfToken(forms\invitations\JoinWithOpenInvitation::class),
        ]);

        $this->assertResponseCode($response, 404);
        $collection = $collection->reload();
        $this->assertFalse($collection->sharedWith($user));
    }

    public function testJoinFailsIfCsrfIsInvalid(): void
    {
        $user = $this->login();
        $other_user = UserFactory::create();
        $collection = CollectionFactory::create([
            'owner_id' => $other_user->owner()->id,
        ]);
        $collection->resetOpenInvitation();

        $response = $this->appRun('POST', "/join/{$collection->open_invitation_token}", [
            'csrf_token' => 'not the token',
        ]);

        $this->assertResponseCode($response, 400);
        $this->assertResponseContains($response, 'A security verification failed');
        $collection = $collection->reload();
        $this->assertFalse($collection->sharedWith($user));
    }
}
