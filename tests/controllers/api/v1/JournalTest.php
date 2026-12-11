<?php

namespace App\controllers\api\v1;

use App\auth;
use App\models;
use tests\factories\CollectionFactory;
use tests\factories\LinkFactory;
use tests\factories\UserFactory;

class JournalTest extends \PHPUnit\Framework\TestCase
{
    use \Minz\Tests\InitializerHelper;
    use \Minz\Tests\TimeHelper;
    use \tests\ApiHelper;

    public function testIndexReturnsTheLinksOfTheJournal(): void
    {
        $this->freeze();
        $user = $this->login();
        $journal = $user->journal();
        $link1 = LinkFactory::create([
            'owner_id' => $user->owner()->id,
        ]);
        $link2 = LinkFactory::create([
            'owner_id' => $user->owner()->id,
        ]);
        $journal->addLinks([$link1], by: $user, at: \Minz\Time::ago(5, 'minutes'));
        $journal->addLinks([$link2], by: $user, at: \Minz\Time::ago(10, 'minutes'));

        $response = $this->apiRun('GET', '/api/v1/journal');

        $this->assertResponseCode($response, 200);
        $link1->published_at = \Minz\Time::ago(5, 'minutes');
        $link2->published_at = \Minz\Time::ago(10, 'minutes');
        $this->assertApiResponse($response, [
            $link1->toJson($user),
            $link2->toJson($user),
        ]);
    }

    public function testIndexReturnsTheOriginsOfTheLinks(): void
    {
        $user = $this->login();
        $other_user = UserFactory::create();
        $journal = $user->journal();
        $collection = CollectionFactory::create([
            'owner_id' => $other_user->owner()->id,
            'name' => 'My collection',
            'is_public' => true,
        ]);
        $origin = \Minz\Url::absoluteFor('source', ['id' => $collection->id]);
        $link = LinkFactory::create([
            'owner_id' => $user->owner()->id,
            'origin' => $origin,
        ]);
        $journal->addLinks([$link], by: $user);

        $response = $this->apiRun('GET', '/api/v1/journal');

        $this->assertResponseCode($response, 200);
        // The origin is asserted literally: comparing to toJson() would reuse
        // the values that the controller memoized in the shared
        // OriginFormatter, and so would hide a broken preloading.
        $expected_origin = json_encode([
            'value' => $origin,
            'label' => 'My collection',
            'url' => $origin,
        ]);
        $this->assertNotFalse($expected_origin);
        $this->assertResponseContains($response, $expected_origin);
    }

    public function testIndexFailsIfNotConnected(): void
    {
        $user = UserFactory::create();
        $journal = $user->journal();
        $link1 = LinkFactory::create([
            'owner_id' => $user->owner()->id,
        ]);
        $link2 = LinkFactory::create([
            'owner_id' => $user->owner()->id,
        ]);
        $journal->addLinks([$link1], by: $user, at: \Minz\Time::ago(5, 'minutes'));
        $journal->addLinks([$link2], by: $user, at: \Minz\Time::ago(10, 'minutes'));

        $response = $this->apiRun('GET', '/api/v1/journal');

        $this->assertResponseCode($response, 401);
        $this->assertApiResponse($response, [
            'error' => 'The request is not authenticated.',
        ]);
    }

    public function testCreateAddsLinksToTheJournal(): void
    {
        $user = $this->login();
        $other_user = UserFactory::create();
        $user->journal();
        $link1 = LinkFactory::create([
            'url' => 'https://example.com/1',
            'owner_id' => $other_user->owner()->id,
            'is_hidden' => false,
        ]);
        $link2 = LinkFactory::create([
            'url' => 'https://example.com/2',
            'owner_id' => $other_user->owner()->id,
            'is_hidden' => false,
        ]);
        $collection = CollectionFactory::create([
            'owner_id' => $other_user->owner()->id,
            'is_public' => true,
        ]);
        $link1->addCollection($collection, by: $other_user);
        $link2->addCollection($collection, by: $other_user);
        $user->follow($collection);

        $response = $this->apiRun('POST', '/api/v1/journal');

        $this->assertResponseCode($response, 200);
        $this->assertApiResponse($response, [
            'count' => 2,
        ]);
    }

    public function testCreateFailsIfNotConnected(): void
    {
        $user = UserFactory::create();
        $other_user = UserFactory::create();
        $user->journal();
        $link1 = LinkFactory::create([
            'owner_id' => $other_user->owner()->id,
            'is_hidden' => false,
        ]);
        $link2 = LinkFactory::create([
            'owner_id' => $other_user->owner()->id,
            'is_hidden' => false,
        ]);
        $collection = CollectionFactory::create([
            'owner_id' => $other_user->owner()->id,
            'is_public' => true,
        ]);
        $link1->addCollection($collection, by: $other_user);
        $link2->addCollection($collection, by: $other_user);
        $user->follow($collection);

        $response = $this->apiRun('POST', '/api/v1/journal');

        $this->assertResponseCode($response, 401);
        $this->assertApiResponse($response, [
            'error' => 'The request is not authenticated.',
        ]);
    }
}
