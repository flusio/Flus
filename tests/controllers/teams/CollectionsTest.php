<?php

namespace App\controllers\teams;

use App\forms;
use App\models;
use tests\factories\OrganisationFactory;
use tests\factories\UserFactory;

class CollectionsTest extends \PHPUnit\Framework\TestCase
{
    use \Minz\Tests\ApplicationHelper;
    use \Minz\Tests\CsrfHelper;
    use \Minz\Tests\InitializerHelper;
    use \Minz\Tests\ResponseAsserts;
    use \tests\FakerHelper;
    use \tests\LoginHelper;

    public function testNewRendersCorrectly(): void
    {
        $user = $this->login();
        $organisation = OrganisationFactory::create();
        $organisation->addMember($user, 'member', 'support');
        $team = $organisation->defaultTeam();

        $response = $this->appRun('GET', "/teams/{$team->id}/collections/new");

        $this->assertResponseCode($response, 200);
        $this->assertResponseTemplateName($response, 'teams/collections/new.html.twig');
        $this->assertResponseContains($response, 'New collection');
    }

    public function testNewFailsIfNotMemberOfTeam(): void
    {
        $this->login();
        $organisation = OrganisationFactory::create();
        $team = $organisation->defaultTeam();

        $response = $this->appRun('GET', "/teams/{$team->id}/collections/new");

        $this->assertResponseCode($response, 403);
    }

    public function testCreateCreatesCollectionOwnedByTeamAndRedirects(): void
    {
        $user = $this->login();
        $organisation = OrganisationFactory::create();
        $organisation->addMember($user, 'member', 'support');
        $team = $organisation->defaultTeam();
        /** @var string */
        $name = $this->fake('words', 3, true);

        $this->assertSame(0, models\Collection::count());

        $response = $this->appRun('POST', "/teams/{$team->id}/collections/new", [
            'csrf_token' => $this->csrfToken(forms\collections\Collection::class),
            'name' => $name,
        ]);

        $this->assertSame(1, models\Collection::count());
        $collection = models\Collection::take();
        $this->assertNotNull($collection);
        $this->assertResponseCode($response, 302, "/collections/{$collection->id}");
        $this->assertSame($name, $collection->name);
        $this->assertSame($team->owner()->id, $collection->owner_id);
        $this->assertSame($user->id, $collection->user_id);
        $this->assertFalse($collection->is_public);
    }

    public function testCreateFailsIfNotMemberOfTeam(): void
    {
        $this->login();
        $organisation = OrganisationFactory::create();
        $team = $organisation->defaultTeam();
        /** @var string */
        $name = $this->fake('words', 3, true);

        $response = $this->appRun('POST', "/teams/{$team->id}/collections/new", [
            'csrf_token' => $this->csrfToken(forms\collections\Collection::class),
            'name' => $name,
        ]);

        $this->assertResponseCode($response, 403);
        $this->assertSame(0, models\Collection::count());
    }

    public function testCreateFailsIfNoLongerMemberOfTeam(): void
    {
        $user = $this->login();
        $admin = UserFactory::create();
        $organisation = OrganisationFactory::create();
        $organisation->addMember($admin, 'admin', 'support');
        $organisation->addMember($user, 'member', 'support');
        $organisation->removeMember($user, $admin);
        $team = $organisation->defaultTeam();
        /** @var string */
        $name = $this->fake('words', 3, true);

        $response = $this->appRun('POST', "/teams/{$team->id}/collections/new", [
            'csrf_token' => $this->csrfToken(forms\collections\Collection::class),
            'name' => $name,
        ]);

        $this->assertResponseCode($response, 403);
        $this->assertSame(0, models\Collection::count());
    }

    public function testCreateFailsIfCsrfIsInvalid(): void
    {
        $user = $this->login();
        $organisation = OrganisationFactory::create();
        $organisation->addMember($user, 'member', 'support');
        $team = $organisation->defaultTeam();
        /** @var string */
        $name = $this->fake('words', 3, true);

        $response = $this->appRun('POST', "/teams/{$team->id}/collections/new", [
            'csrf_token' => 'not the token',
            'name' => $name,
        ]);

        $this->assertResponseCode($response, 400);
        $this->assertResponseContains($response, 'A security verification failed');
        $this->assertSame(0, models\Collection::count());
    }

    public function testCreateFailsIfNameIsMissing(): void
    {
        $user = $this->login();
        $organisation = OrganisationFactory::create();
        $organisation->addMember($user, 'member', 'support');
        $team = $organisation->defaultTeam();

        $response = $this->appRun('POST', "/teams/{$team->id}/collections/new", [
            'csrf_token' => $this->csrfToken(forms\collections\Collection::class),
            'name' => '',
        ]);

        $this->assertResponseCode($response, 400);
        $this->assertResponseContains($response, 'The name is required');
        $this->assertSame(0, models\Collection::count());
    }
}
