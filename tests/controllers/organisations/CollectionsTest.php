<?php

namespace App\controllers\organisations;

use tests\factories\CollectionFactory;
use tests\factories\OrganisationFactory;

class CollectionsTest extends \PHPUnit\Framework\TestCase
{
    use \Minz\Tests\ApplicationHelper;
    use \Minz\Tests\InitializerHelper;
    use \Minz\Tests\ResponseAsserts;
    use \tests\FakerHelper;
    use \tests\LoginHelper;

    public function testIndexRendersCorrectly(): void
    {
        $user = $this->login();
        $organisation = OrganisationFactory::create();
        $organisation->addMember($user, 'member', 'support');
        /** @var string */
        $collection_name = $this->fake('words', 3, true);
        CollectionFactory::create([
            'owner_id' => $organisation->defaultTeam()->owner()->id,
            'name' => $collection_name,
            'is_public' => false,
        ]);

        $response = $this->appRun('GET', "/organisations/{$organisation->id}/collections");

        $this->assertResponseCode($response, 200);
        $this->assertResponseTemplateName($response, 'organisations/collections/index.html.twig');
        $this->assertResponseContains($response, $collection_name);
    }

    public function testIndexDoesNotListCollectionsOfTheUser(): void
    {
        $user = $this->login();
        $organisation = OrganisationFactory::create();
        $organisation->addMember($user, 'member', 'support');
        /** @var string */
        $collection_name = $this->fake('words', 3, true);
        CollectionFactory::create([
            'owner_id' => $user->owner()->id,
            'name' => $collection_name,
        ]);

        $response = $this->appRun('GET', "/organisations/{$organisation->id}/collections");

        $this->assertResponseCode($response, 200);
        $this->assertResponseNotContains($response, $collection_name);
    }

    public function testIndexRedirectsIfNotConnected(): void
    {
        $organisation = OrganisationFactory::create();

        $response = $this->appRun('GET', "/organisations/{$organisation->id}/collections");

        $redirect_to = urlencode("/organisations/{$organisation->id}/collections");
        $this->assertResponseCode($response, 302, "/login?redirect_to={$redirect_to}");
    }

    public function testIndexFailsIfNotMemberOfOrganisation(): void
    {
        $this->login();
        $organisation = OrganisationFactory::create();

        $response = $this->appRun('GET', "/organisations/{$organisation->id}/collections");

        $this->assertResponseCode($response, 403);
    }
}
