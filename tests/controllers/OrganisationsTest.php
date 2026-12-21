<?php

namespace App\controllers;

use tests\factories\OrganisationFactory;

class OrganisationsTest extends \PHPUnit\Framework\TestCase
{
    use \Minz\Tests\ApplicationHelper;
    use \Minz\Tests\InitializerHelper;
    use \Minz\Tests\ResponseAsserts;
    use \tests\LoginHelper;

    public function testShowRendersCorrectly(): void
    {
        $user = $this->login();
        $organisation = OrganisationFactory::create([
            'name' => 'Flus Corp',
        ]);
        $organisation->addMember($user, 'admin');

        $response = $this->appRun('GET', "/organisations/{$organisation->id}");

        $this->assertResponseCode($response, 200);
        $this->assertResponseTemplateName($response, 'organisations/show.html.twig');
        $this->assertResponseContains($response, 'Flus Corp');
    }

    public function testShowRedirectsIfNotConnected(): void
    {
        $organisation = OrganisationFactory::create();

        $response = $this->appRun('GET', "/organisations/{$organisation->id}");

        $redirect_to = urlencode("/organisations/{$organisation->id}");
        $this->assertResponseCode($response, 302, "/login?redirect_to={$redirect_to}");
    }

    public function testShowFailsIfOrganisationDoesNotExist(): void
    {
        $this->login();

        $response = $this->appRun('GET', '/organisations/unknown');

        $this->assertResponseCode($response, 404);
    }

    public function testShowFailsIfUserIsNotMemberOfTheOrganisation(): void
    {
        $this->login();
        $organisation = OrganisationFactory::create();

        $response = $this->appRun('GET', "/organisations/{$organisation->id}");

        $this->assertResponseCode($response, 403);
    }
}
