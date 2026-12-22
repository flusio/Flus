<?php

namespace App\controllers\organisations;

use tests\factories\InvitationFactory;
use tests\factories\OrganisationFactory;
use tests\factories\UserFactory;

class MembersTest extends \PHPUnit\Framework\TestCase
{
    use \Minz\Tests\ApplicationHelper;
    use \Minz\Tests\InitializerHelper;
    use \Minz\Tests\ResponseAsserts;
    use \tests\LoginHelper;

    public function testIndexListsTheMembersWithTheirRole(): void
    {
        $user = $this->login([
            'username' => 'Alix Hambourg',
        ]);
        $other_user = UserFactory::create([
            'username' => 'Charlie Gature',
        ]);
        $organisation = OrganisationFactory::create([
            'name' => 'Flus Corp',
        ]);
        $organisation->addMember($user, 'member');
        $organisation->addMember($other_user, 'admin');

        $response = $this->appRun('GET', "/organisations/{$organisation->id}/members");

        $this->assertResponseCode($response, 200);
        $this->assertResponseTemplateName($response, 'organisations/members/index.html.twig');
        $this->assertResponseContains($response, 'Members of Flus Corp');
        $this->assertResponseContains($response, 'Alix Hambourg');
        $this->assertResponseContains($response, 'Charlie Gature');
        $this->assertResponseContains($response, 'Admin');
    }

    public function testIndexListsThePendingInvitationsToTheAdmins(): void
    {
        $user = $this->login();
        $organisation = OrganisationFactory::create();
        $organisation->addMember($user, 'admin');
        InvitationFactory::invite($user, 'charlie@example.org', to: $organisation);

        $response = $this->appRun('GET', "/organisations/{$organisation->id}/members");

        $this->assertResponseCode($response, 200);
        $this->assertResponseContains($response, 'charlie@example.org');
        $this->assertResponseContains($response, 'Pending invitation');
        $this->assertResponseContains($response, 'Invite people');
    }

    public function testIndexDoesNotListThePendingInvitationsToTheMembers(): void
    {
        $user = $this->login();
        $admin = UserFactory::create();
        $organisation = OrganisationFactory::create();
        $organisation->addMember($admin, 'admin');
        $organisation->addMember($user, 'member');
        InvitationFactory::invite($admin, 'charlie@example.org', to: $organisation);

        $response = $this->appRun('GET', "/organisations/{$organisation->id}/members");

        $this->assertResponseCode($response, 200);
        $this->assertResponseNotContains($response, 'charlie@example.org');
        $this->assertResponseNotContains($response, 'Invite people');
    }

    public function testIndexRedirectsIfNotConnected(): void
    {
        $organisation = OrganisationFactory::create();
        $redirect_to = urlencode("/organisations/{$organisation->id}/members");

        $response = $this->appRun('GET', "/organisations/{$organisation->id}/members");

        $this->assertResponseCode($response, 302, "/login?redirect_to={$redirect_to}");
    }

    public function testIndexFailsIfUserIsNotMemberOfTheOrganisation(): void
    {
        $this->login();
        $organisation = OrganisationFactory::create();

        $response = $this->appRun('GET', "/organisations/{$organisation->id}/members");

        $this->assertResponseCode($response, 403);
    }
}
