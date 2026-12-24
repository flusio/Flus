<?php

namespace App\controllers;

use App\forms;
use App\models;
use tests\factories\CollectionFactory;
use tests\factories\GroupFactory;
use tests\factories\LinkFactory;
use tests\factories\OrganisationFactory;
use tests\factories\TopicFactory;
use tests\factories\UserFactory;

class ExploreTest extends \PHPUnit\Framework\TestCase
{
    use \Minz\Tests\ApplicationHelper;
    use \Minz\Tests\InitializerHelper;
    use \Minz\Tests\ResponseAsserts;

    public function testShowRendersCorrectly(): void
    {
        $topic_label = 'My topic';
        $collection_name = 'My collection';
        $topic = TopicFactory::create([
            'label' => $topic_label,
        ]);
        $user = UserFactory::create();
        $collection = CollectionFactory::create([
            'name' => $collection_name,
            'is_public' => true,
            'owner_id' => $user->owner()->id,
        ]);
        $collection->setTopics([$topic]);
        $link = LinkFactory::create([
            'is_hidden' => false,
            'owner_id' => $user->owner()->id,
        ]);
        $link->addCollection($collection, by: $user);

        $response = $this->appRun('GET', "/explore?topic={$topic->id}");

        $this->assertResponseCode($response, 200);
        $this->assertResponseContains($response, $topic_label);
        $this->assertResponseContains($response, $collection_name);
        $this->assertResponseTemplateName($response, 'explore/show.html.twig');
    }

    public function testShowAttributesCollectionsOfOrganisationsToTheOrganisation(): void
    {
        $topic = TopicFactory::create();
        $user = UserFactory::create();
        $organisation = OrganisationFactory::create([
            'name' => 'Acme Corp',
        ]);
        $organisation->addMember($user, 'member', 'support');
        $team_owner = $organisation->defaultTeam()->owner();
        $collection = CollectionFactory::create([
            'is_public' => true,
            'owner_id' => $team_owner->id,
        ]);
        $collection->setTopics([$topic]);
        $link = LinkFactory::create([
            'is_hidden' => false,
            'owner_id' => $team_owner->id,
        ]);
        $link->addCollection($collection, by: $user);

        $response = $this->appRun('GET', "/explore?topic={$topic->id}");

        $this->assertResponseCode($response, 200);
        $this->assertResponseContains($response, 'By Acme Corp');
    }

    public function testShowDoesNotListCollectionsIfEmpty(): void
    {
        $topic_label = 'My topic';
        $collection_name = 'My collection';
        $topic = TopicFactory::create([
            'label' => $topic_label,
        ]);
        $collection = CollectionFactory::create([
            'name' => $collection_name,
            'is_public' => true,
        ]);
        $collection->setTopics([$topic]);

        $response = $this->appRun('GET', "/explore?topic={$topic->id}");

        $this->assertResponseCode($response, 200);
        $this->assertResponseNotContains($response, $collection_name);
    }

    public function testShowDoesNotListCollectionsIfOnlyHiddenLinks(): void
    {
        $topic_label = 'My topic';
        $collection_name = 'My collection';
        $topic = TopicFactory::create([
            'label' => $topic_label,
        ]);
        $user = UserFactory::create();
        $collection = CollectionFactory::create([
            'name' => $collection_name,
            'is_public' => true,
            'owner_id' => $user->owner()->id,
        ]);
        $collection->setTopics([$topic]);
        $link = LinkFactory::create([
            'is_hidden' => true,
            'owner_id' => $user->owner()->id,
        ]);
        $link->addCollection($collection, by: $user);

        $response = $this->appRun('GET', "/explore?topic={$topic->id}");

        $this->assertResponseCode($response, 200);
        $this->assertResponseNotContains($response, $collection_name);
    }

    public function testShowDoesNotListCollectionsIfPrivate(): void
    {
        $topic_label = 'My topic';
        $collection_name = 'My collection';
        $topic = TopicFactory::create([
            'label' => $topic_label,
        ]);
        $user = UserFactory::create();
        $collection = CollectionFactory::create([
            'name' => $collection_name,
            'is_public' => false,
            'owner_id' => $user->owner()->id,
        ]);
        $collection->setTopics([$topic]);
        $link = LinkFactory::create([
            'is_hidden' => false,
            'owner_id' => $user->owner()->id,
        ]);
        $link->addCollection($collection, by: $user);

        $response = $this->appRun('GET', "/explore?topic={$topic->id}");

        $this->assertResponseCode($response, 200);
        $this->assertResponseNotContains($response, $collection_name);
    }

    public function testShowRendersPlaceholderIfNotTopics(): void
    {
        $collection_name = 'My collection';
        $user = UserFactory::create();
        $collection = CollectionFactory::create([
            'name' => $collection_name,
            'is_public' => true,
            'owner_id' => $user->owner()->id,
        ]);
        $link = LinkFactory::create([
            'is_hidden' => false,
            'owner_id' => $user->owner()->id,
        ]);
        $link->addCollection($collection, by: $user);

        $response = $this->appRun('GET', '/explore');

        $this->assertResponseCode($response, 200);
        $this->assertResponseContains($response, 'Exploration is disabled as administrator did not setup topics.');
        $this->assertResponseTemplateName($response, 'explore/disabled.html.twig');
    }

    public function testDiscoveryRedirectsToShow(): void
    {
        $response = $this->appRun('GET', '/discovery');

        $this->assertResponseCode($response, 302, '/explore');
    }

    public function testTopicRedirectsToShow(): void
    {
        $response = $this->appRun('GET', '/topics/foo');

        $this->assertResponseCode($response, 302, '/explore?topic=foo');
    }
}
