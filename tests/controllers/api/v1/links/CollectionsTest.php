<?php

namespace App\controllers\api\v1\links;

use tests\factories\CollectionFactory;
use tests\factories\LinkFactory;
use tests\factories\UserFactory;

class CollectionsTest extends \PHPUnit\Framework\TestCase
{
    use \Minz\Tests\InitializerHelper;
    use \tests\ApiHelper;

    public function testCreateAddsTheCollectionToTheLink(): void
    {
        $user = $this->login();
        $link = LinkFactory::create([
            'owner_id' => $user->owner()->id,
        ]);
        $collection = CollectionFactory::create([
            'owner_id' => $user->owner()->id,
        ]);

        $response = $this->apiRun('PUT', "/api/v1/links/{$link->id}/collections/{$collection->id}");

        $this->assertResponseCode($response, 200);
        $this->assertTrue($collection->hasLink($link));
        $this->assertSame($user->id, $collection->linkAddedBy($link)?->id);
    }

    public function testCreateFailsIfTheLinkIsNotOwned(): void
    {
        $user = $this->login();
        $link = LinkFactory::create([
            'owner_id' => UserFactory::create()->owner()->id,
        ]);
        $collection = CollectionFactory::create([
            'owner_id' => $user->owner()->id,
        ]);

        $response = $this->apiRun('PUT', "/api/v1/links/{$link->id}/collections/{$collection->id}");

        $this->assertResponseCode($response, 403);
        $this->assertFalse($collection->hasLink($link));
        $this->assertApiResponse($response, [
            'error' => 'You cannot update the link.',
        ]);
    }

    public function testCreateFailsIfTheLinkDoesNotExist(): void
    {
        $user = $this->login();
        $collection = CollectionFactory::create([
            'owner_id' => $user->owner()->id,
        ]);

        $response = $this->apiRun('PUT', "/api/v1/links/not-an-id/collections/{$collection->id}");

        $this->assertResponseCode($response, 404);
        $this->assertApiResponse($response, [
            'error' => 'The link does not exist.',
        ]);
    }

    public function testCreateFailsIfTheCollectionIsNotOwned(): void
    {
        $user = $this->login();
        $link = LinkFactory::create([
            'owner_id' => $user->owner()->id,
        ]);
        $collection = CollectionFactory::create([
            'owner_id' => UserFactory::create()->owner()->id,
        ]);

        $response = $this->apiRun('PUT', "/api/v1/links/{$link->id}/collections/{$collection->id}");

        $this->assertResponseCode($response, 403);
        $this->assertFalse($collection->hasLink($link));
        $this->assertApiResponse($response, [
            'error' => 'You cannot update the link.',
        ]);
    }

    public function testCreateFailsIfTheCollectionDoesNotExist(): void
    {
        $user = $this->login();
        $link = LinkFactory::create([
            'owner_id' => $user->owner()->id,
        ]);

        $response = $this->apiRun('PUT', "/api/v1/links/{$link->id}/collections/not-an-id");

        $this->assertResponseCode($response, 404);
        $this->assertApiResponse($response, [
            'error' => 'The collection does not exist.',
        ]);
    }

    public function testCreateFailsIfNotConnected(): void
    {
        $user = UserFactory::create();
        $link = LinkFactory::create([
            'owner_id' => $user->owner()->id,
        ]);
        $collection = CollectionFactory::create([
            'owner_id' => $user->owner()->id,
        ]);

        $response = $this->apiRun('PUT', "/api/v1/links/{$link->id}/collections/{$collection->id}");

        $this->assertResponseCode($response, 401);
        $this->assertFalse($collection->hasLink($link));
        $this->assertApiResponse($response, [
            'error' => 'The request is not authenticated.',
        ]);
    }

    public function testDeleteRemovesTheCollectionFromTheLink(): void
    {
        $user = $this->login();
        $link = LinkFactory::create([
            'owner_id' => $user->owner()->id,
        ]);
        $collection = CollectionFactory::create([
            'owner_id' => $user->owner()->id,
        ]);
        $link->addCollection($collection, by: $user);

        $response = $this->apiRun('DELETE', "/api/v1/links/{$link->id}/collections/{$collection->id}");

        $this->assertResponseCode($response, 200);
        $this->assertFalse($collection->hasLink($link));
    }

    public function testDeleteFailsIfTheLinkIsNotOwned(): void
    {
        $user = $this->login();
        $other_user = UserFactory::create();
        $link = LinkFactory::create([
            'owner_id' => $other_user->owner()->id,
        ]);
        $collection = CollectionFactory::create([
            'owner_id' => $user->owner()->id,
        ]);
        $link->addCollection($collection, by: $other_user);

        $response = $this->apiRun('DELETE', "/api/v1/links/{$link->id}/collections/{$collection->id}");

        $this->assertResponseCode($response, 403);
        $this->assertTrue($collection->hasLink($link));
        $this->assertApiResponse($response, [
            'error' => 'You cannot update the link.',
        ]);
    }

    public function testDeleteFailsIfTheLinkDoesNotExist(): void
    {
        $user = $this->login();
        $collection = CollectionFactory::create([
            'owner_id' => $user->owner()->id,
        ]);

        $response = $this->apiRun('DELETE', "/api/v1/links/not-an-id/collections/{$collection->id}");

        $this->assertResponseCode($response, 404);
        $this->assertApiResponse($response, [
            'error' => 'The link does not exist.',
        ]);
    }

    public function testDeleteFailsIfTheCollectionIsNotOwned(): void
    {
        $user = $this->login();
        $link = LinkFactory::create([
            'owner_id' => $user->owner()->id,
        ]);
        $collection = CollectionFactory::create([
            'owner_id' => UserFactory::create()->owner()->id,
        ]);
        $link->addCollection($collection, by: $user);

        $response = $this->apiRun('DELETE', "/api/v1/links/{$link->id}/collections/{$collection->id}");

        $this->assertResponseCode($response, 403);
        $this->assertTrue($collection->hasLink($link));
        $this->assertApiResponse($response, [
            'error' => 'You cannot update the link.',
        ]);
    }

    public function testDeleteFailsIfTheCollectionDoesNotExist(): void
    {
        $user = $this->login();
        $link = LinkFactory::create([
            'owner_id' => $user->owner()->id,
        ]);

        $response = $this->apiRun('DELETE', "/api/v1/links/{$link->id}/collections/not-an-id");

        $this->assertResponseCode($response, 404);
        $this->assertApiResponse($response, [
            'error' => 'The collection does not exist.',
        ]);
    }

    public function testDeleteFailsIfNotConnected(): void
    {
        $user = UserFactory::create();
        $link = LinkFactory::create([
            'owner_id' => $user->owner()->id,
        ]);
        $collection = CollectionFactory::create([
            'owner_id' => $user->owner()->id,
        ]);
        $link->addCollection($collection, by: $user);

        $response = $this->apiRun('DELETE', "/api/v1/links/{$link->id}/collections/{$collection->id}");

        $this->assertResponseCode($response, 401);
        $this->assertTrue($collection->hasLink($link));
        $this->assertApiResponse($response, [
            'error' => 'The request is not authenticated.',
        ]);
    }
}
