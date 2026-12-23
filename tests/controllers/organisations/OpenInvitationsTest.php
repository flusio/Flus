<?php

namespace App\controllers\organisations;

use App\forms;
use App\models;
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
        $organisation = OrganisationFactory::create([
            'open_invitation_token' => null,
        ]);
        $organisation->addMember($user, 'admin', 'support');

        $response = $this->appRun('POST', "/organisations/{$organisation->id}/open-invitation", [
            'csrf_token' => $this->csrfToken(forms\invitations\ResetOpenInvitation::class),
        ]);

        $this->assertResponseCode($response, 302, "/organisations/{$organisation->id}/members");
        $organisation = $organisation->reload();
        $this->assertNotNull($organisation->open_invitation_token);
        $this->assertSame(32, strlen($organisation->open_invitation_token));
    }

    public function testUpdateResetsTheOpenInvitation(): void
    {
        $user = $this->login([
            'validated_at' => \Minz\Time::now(),
        ]);
        $organisation = OrganisationFactory::create();
        $organisation->addMember($user, 'admin', 'support');
        $organisation->resetOpenInvitation($user);
        $previous_token = $organisation->open_invitation_token;

        $response = $this->appRun('POST', "/organisations/{$organisation->id}/open-invitation", [
            'csrf_token' => $this->csrfToken(forms\invitations\ResetOpenInvitation::class),
        ]);

        $this->assertResponseCode($response, 302, "/organisations/{$organisation->id}/members");
        $organisation = $organisation->reload();
        $this->assertNotNull($organisation->open_invitation_token);
        $this->assertNotSame($previous_token, $organisation->open_invitation_token);
    }

    public function testUpdateRecordsAnEvent(): void
    {
        $user = $this->login([
            'validated_at' => \Minz\Time::now(),
        ]);
        $organisation = OrganisationFactory::create([
            'open_invitation_token' => null,
        ]);
        $organisation->addMember($user, 'admin', 'support');

        $response = $this->appRun('POST', "/organisations/{$organisation->id}/open-invitation", [
            'csrf_token' => $this->csrfToken(forms\invitations\ResetOpenInvitation::class),
        ]);

        $this->assertResponseCode($response, 302, "/organisations/{$organisation->id}/members");
        $event = models\OrganisationEvent::requireBy([
            'organisation_id' => $organisation->id,
            'type' => 'open_invitation_generated',
        ]);
        $this->assertSame($user->id, $event->actor_user_id);
    }

    public function testUpdateFailsIfUserIsNotAdminOfTheOrganisation(): void
    {
        $user = $this->login([
            'validated_at' => \Minz\Time::now(),
        ]);
        $organisation = OrganisationFactory::create([
            'open_invitation_token' => null,
        ]);
        $organisation->addMember($user, 'member', 'support');

        $response = $this->appRun('POST', "/organisations/{$organisation->id}/open-invitation", [
            'csrf_token' => $this->csrfToken(forms\invitations\ResetOpenInvitation::class),
        ]);

        $this->assertResponseCode($response, 403);
        $organisation = $organisation->reload();
        $this->assertNull($organisation->open_invitation_token);
    }

    public function testDeleteDisablesTheOpenInvitation(): void
    {
        $user = $this->login();
        $organisation = OrganisationFactory::create();
        $organisation->addMember($user, 'admin', 'support');
        $organisation->resetOpenInvitation($user);

        $response = $this->appRun('POST', "/organisations/{$organisation->id}/open-invitation/delete", [
            'csrf_token' => $this->csrfToken(forms\invitations\DisableOpenInvitation::class),
        ]);

        $this->assertResponseCode($response, 302, "/organisations/{$organisation->id}/members");
        $organisation = $organisation->reload();
        $this->assertNull($organisation->open_invitation_token);
    }

    public function testDeleteRecordsAnEvent(): void
    {
        $user = $this->login();
        $organisation = OrganisationFactory::create();
        $organisation->addMember($user, 'admin', 'support');
        $organisation->resetOpenInvitation($user);

        $response = $this->appRun('POST', "/organisations/{$organisation->id}/open-invitation/delete", [
            'csrf_token' => $this->csrfToken(forms\invitations\DisableOpenInvitation::class),
        ]);

        $this->assertResponseCode($response, 302, "/organisations/{$organisation->id}/members");
        $event = models\OrganisationEvent::requireBy([
            'organisation_id' => $organisation->id,
            'type' => 'open_invitation_disabled',
        ]);
        $this->assertSame($user->id, $event->actor_user_id);
    }

    public function testDeleteKeepsTheMembersWhoJoined(): void
    {
        $user = $this->login();
        $other_user = UserFactory::create();
        $organisation = OrganisationFactory::create();
        $organisation->addMember($user, 'admin', 'support');
        $organisation->resetOpenInvitation($user);
        $organisation->addMember($other_user, 'member', 'support');

        $response = $this->appRun('POST', "/organisations/{$organisation->id}/open-invitation/delete", [
            'csrf_token' => $this->csrfToken(forms\invitations\DisableOpenInvitation::class),
        ]);

        $this->assertResponseCode($response, 302, "/organisations/{$organisation->id}/members");
        $organisation = $organisation->reload();
        $this->assertTrue($organisation->hasMember($other_user));
    }

    public function testDeleteFailsIfUserIsNotAdminOfTheOrganisation(): void
    {
        $user = $this->login();
        $organisation = OrganisationFactory::create();
        $organisation->addMember($user, 'member', 'support');
        $admin = UserFactory::create();
        $organisation->resetOpenInvitation($admin);

        $response = $this->appRun('POST', "/organisations/{$organisation->id}/open-invitation/delete", [
            'csrf_token' => $this->csrfToken(forms\invitations\DisableOpenInvitation::class),
        ]);

        $this->assertResponseCode($response, 403);
        $organisation = $organisation->reload();
        $this->assertNotNull($organisation->open_invitation_token);
    }
}
