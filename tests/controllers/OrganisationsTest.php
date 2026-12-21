<?php

namespace App\controllers;

use App\forms;
use tests\factories\OrganisationFactory;

class OrganisationsTest extends \PHPUnit\Framework\TestCase
{
    use \Minz\Tests\ApplicationHelper;
    use \Minz\Tests\CsrfHelper;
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

    public function testEditRendersCorrectly(): void
    {
        $user = $this->login();
        $organisation = OrganisationFactory::create();
        $organisation->addMember($user, 'admin');

        $response = $this->appRun('GET', "/organisations/{$organisation->id}/edit");

        $this->assertResponseCode($response, 200);
        $this->assertResponseTemplateName($response, 'organisations/edit.html.twig');
        $this->assertResponseContains($response, 'Organisation settings');
    }

    public function testEditFailsIfUserIsNotAdminOfTheOrganisation(): void
    {
        $user = $this->login();
        $organisation = OrganisationFactory::create();
        $organisation->addMember($user, 'member');

        $response = $this->appRun('GET', "/organisations/{$organisation->id}/edit");

        $this->assertResponseCode($response, 403);
    }

    public function testUpdateChangesTheNameAndRedirects(): void
    {
        $user = $this->login();
        $organisation = OrganisationFactory::create([
            'name' => 'Old name',
        ]);
        $organisation->addMember($user, 'admin');

        $response = $this->appRun('POST', "/organisations/{$organisation->id}/edit", [
            'csrf_token' => $this->csrfToken(forms\organisations\Organisation::class),
            'name' => 'New name',
        ]);

        $this->assertResponseCode($response, 302, "/organisations/{$organisation->id}/edit");
        $organisation = $organisation->reload();
        $this->assertSame('New name', $organisation->name);
    }

    public function testUpdateFailsIfUserIsNotAdminOfTheOrganisation(): void
    {
        $user = $this->login();
        $organisation = OrganisationFactory::create([
            'name' => 'Old name',
        ]);
        $organisation->addMember($user, 'member');

        $response = $this->appRun('POST', "/organisations/{$organisation->id}/edit", [
            'csrf_token' => $this->csrfToken(forms\organisations\Organisation::class),
            'name' => 'New name',
        ]);

        $this->assertResponseCode($response, 403);
        $organisation = $organisation->reload();
        $this->assertSame('Old name', $organisation->name);
    }

    public function testUpdateFailsIfCsrfIsInvalid(): void
    {
        $user = $this->login();
        $organisation = OrganisationFactory::create([
            'name' => 'Old name',
        ]);
        $organisation->addMember($user, 'admin');

        $response = $this->appRun('POST', "/organisations/{$organisation->id}/edit", [
            'csrf_token' => 'not the token',
            'name' => 'New name',
        ]);

        $this->assertResponseCode($response, 400);
        $this->assertResponseContains($response, 'A security verification failed');
        $organisation = $organisation->reload();
        $this->assertSame('Old name', $organisation->name);
    }

    public function testUpdateFailsIfNameIsMissing(): void
    {
        $user = $this->login();
        $organisation = OrganisationFactory::create([
            'name' => 'Old name',
        ]);
        $organisation->addMember($user, 'admin');

        $response = $this->appRun('POST', "/organisations/{$organisation->id}/edit", [
            'csrf_token' => $this->csrfToken(forms\organisations\Organisation::class),
            'name' => '',
        ]);

        $this->assertResponseCode($response, 400);
        $this->assertResponseContains($response, 'The name is required');
        $organisation = $organisation->reload();
        $this->assertSame('Old name', $organisation->name);
    }
}
