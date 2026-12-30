<?php

namespace App\controllers\api\v1;

use App\auth;
use App\models;
use tests\factories\CollectionFactory;
use tests\factories\LinkFactory;
use tests\factories\OrganisationFactory;
use tests\factories\UserFactory;

class LinksTest extends \PHPUnit\Framework\TestCase
{
    use \Minz\Tests\InitializerHelper;
    use \Minz\Tests\TimeHelper;
    use \tests\ApiHelper;

    public function testIndexReturnsTheLinksOfTheCollection(): void
    {
        $this->freeze();
        $user = $this->login();
        $collection = CollectionFactory::create([
            'owner_id' => $user->owner()->id,
        ]);
        $link1 = LinkFactory::create([
            'owner_id' => $user->owner()->id,
            'is_hidden' => true,
        ]);
        $link2 = LinkFactory::create([
            'owner_id' => $user->owner()->id,
            'is_hidden' => false,
        ]);
        $link1->addCollection($collection, by: $user, at: \Minz\Time::ago(5, 'minutes'));
        $link2->addCollection($collection, by: $user, at: \Minz\Time::ago(10, 'minutes'));

        $response = $this->apiRun('GET', "/api/v1/links?collection={$collection->id}");

        $this->assertResponseCode($response, 200);
        $link1->published_at = \Minz\Time::ago(5, 'minutes');
        $link2->published_at = \Minz\Time::ago(10, 'minutes');
        $this->assertApiResponse($response, [
            $link1->toJson($user),
            $link2->toJson($user),
        ]);
    }

    public function testIndexReturnsTheHiddenLinksOfCollectionsOfOrganisationToMembers(): void
    {
        $this->freeze();
        $user = $this->login();
        $organisation = OrganisationFactory::create();
        $organisation->addMember($user, 'member', 'support');
        $team_owner = $organisation->defaultTeam()->owner();
        $collection = CollectionFactory::create([
            'owner_id' => $team_owner->id,
            'is_public' => false,
        ]);
        $link = LinkFactory::create([
            'owner_id' => $team_owner->id,
            'is_hidden' => true,
        ]);
        $link->addCollection($collection, by: $user, at: \Minz\Time::ago(5, 'minutes'));

        $response = $this->apiRun('GET', "/api/v1/links?collection={$collection->id}");

        $this->assertResponseCode($response, 200);
        $link->published_at = \Minz\Time::ago(5, 'minutes');
        $this->assertApiResponse($response, [
            $link->toJson($user),
        ]);
    }

    public function testIndexCanReturnTheReadLinks(): void
    {
        $this->freeze();
        $user = $this->login();
        $link1 = LinkFactory::create([
            'url' => 'https://example.com/1',
            'owner_id' => $user->owner()->id,
        ]);
        LinkFactory::create([
            'url' => 'https://example.com/2',
            'owner_id' => $user->owner()->id,
        ]);
        $user->markAsRead($link1);

        $response = $this->apiRun('GET', "/api/v1/links?collection=read");

        $this->assertResponseCode($response, 200);
        $link1->published_at = \Minz\Time::now();
        $this->assertApiResponse($response, [
            $link1->toJson($user),
        ]);
    }

    public function testIndexCanReturnTheLinksToRead(): void
    {
        $this->freeze();
        $user = $this->login();
        $link1 = LinkFactory::create([
            'url' => 'https://example.com/1',
            'owner_id' => $user->owner()->id,
        ]);
        LinkFactory::create([
            'url' => 'https://example.com/2',
            'owner_id' => $user->owner()->id,
        ]);
        $user->markAsReadLater($link1);

        $response = $this->apiRun('GET', "/api/v1/links?collection=to-read");

        $this->assertResponseCode($response, 200);
        $link1->published_at = \Minz\Time::now();
        $this->assertApiResponse($response, [
            $link1->toJson($user),
        ]);
    }

    public function testIndexPaginatesTheLinks(): void
    {
        $this->freeze();
        $user = $this->login();
        $collection = CollectionFactory::create([
            'owner_id' => $user->owner()->id,
        ]);
        $link1 = LinkFactory::create([
            'owner_id' => $user->owner()->id,
            'is_hidden' => true,
        ]);
        $link2 = LinkFactory::create([
            'owner_id' => $user->owner()->id,
            'is_hidden' => false,
        ]);
        $link1->addCollection($collection, by: $user, at: \Minz\Time::ago(5, 'minutes'));
        $link2->addCollection($collection, by: $user, at: \Minz\Time::ago(10, 'minutes'));

        $response = $this->apiRun('GET', "/api/v1/links?collection={$collection->id}&page=2&per_page=1");

        $this->assertResponseCode($response, 200);
        $link2->published_at = \Minz\Time::ago(10, 'minutes');
        $this->assertApiResponse($response, [
            $link2->toJson($user),
        ]);
    }

    public function testIndexDoesNotReturnHiddenLinksIfAccessIsNotGranted(): void
    {
        $this->freeze();
        $user = $this->login();
        $other_user = UserFactory::create();
        $collection = CollectionFactory::create([
            'owner_id' => $other_user->owner()->id,
            'is_public' => true,
        ]);
        $link1 = LinkFactory::create([
            'owner_id' => $other_user->owner()->id,
            'is_hidden' => true,
        ]);
        $link2 = LinkFactory::create([
            'owner_id' => $other_user->owner()->id,
            'is_hidden' => false,
        ]);
        $link1->addCollection($collection, by: $other_user, at: \Minz\Time::ago(5, 'minutes'));
        $link2->addCollection($collection, by: $other_user, at: \Minz\Time::ago(10, 'minutes'));

        $response = $this->apiRun('GET', "/api/v1/links?collection={$collection->id}");

        $this->assertResponseCode($response, 200);
        $link2->published_at = \Minz\Time::ago(10, 'minutes');
        $this->assertApiResponse($response, [
            $link2->toJson($user),
        ]);
    }

    public function testIndexDoesNotReturnTheCollectionsThatTheUserCannotView(): void
    {
        $this->login();
        $other_user = UserFactory::create();
        $public_collection = CollectionFactory::create([
            'owner_id' => $other_user->owner()->id,
            'is_public' => true,
        ]);
        $private_collection = CollectionFactory::create([
            'owner_id' => $other_user->owner()->id,
            'is_public' => false,
        ]);
        $link = LinkFactory::create([
            'owner_id' => $other_user->owner()->id,
            'is_hidden' => false,
        ]);
        $link->addCollections([$public_collection, $private_collection], by: $other_user);

        $response = $this->apiRun('GET', "/api/v1/links?collection={$public_collection->id}");

        $this->assertResponseCode($response, 200);
        $json = $this->responseToJson($response);
        $this->assertIsArray($json[0]);
        $this->assertSame([$public_collection->id], $json[0]['collections']);
    }

    public function testIndexFailsIfTheCollectionDoesNotExist(): void
    {
        $user = $this->login();
        $collection = CollectionFactory::create([
            'owner_id' => $user->owner()->id,
        ]);
        $link1 = LinkFactory::create([
            'owner_id' => $user->owner()->id,
            'is_hidden' => true,
        ]);
        $link2 = LinkFactory::create([
            'owner_id' => $user->owner()->id,
            'is_hidden' => false,
        ]);
        $link1->addCollection($collection, by: $user, at: \Minz\Time::ago(5, 'minutes'));
        $link2->addCollection($collection, by: $user, at: \Minz\Time::ago(10, 'minutes'));

        $response = $this->apiRun('GET', '/api/v1/links?collection=not-an-id');

        $this->assertResponseCode($response, 404);
        $this->assertApiResponse($response, [
            'error' => 'The collection does not exist.',
        ]);
    }

    public function testIndexFailsIfThePageDoesNotExist(): void
    {
        $user = $this->login();
        $collection = CollectionFactory::create([
            'owner_id' => $user->owner()->id,
        ]);
        $link1 = LinkFactory::create([
            'owner_id' => $user->owner()->id,
            'is_hidden' => true,
        ]);
        $link2 = LinkFactory::create([
            'owner_id' => $user->owner()->id,
            'is_hidden' => false,
        ]);
        $link1->addCollection($collection, by: $user, at: \Minz\Time::ago(5, 'minutes'));
        $link2->addCollection($collection, by: $user, at: \Minz\Time::ago(10, 'minutes'));

        $response = $this->apiRun('GET', "/api/v1/links?collection={$collection->id}&page=3&per_page=1");

        $this->assertResponseCode($response, 404);
        $this->assertApiResponse($response, [
            'error' => 'The page does not exist.',
        ]);
    }

    public function testIndexFailsIfPermissionIsNotGiven(): void
    {
        $this->login();
        $other_user = UserFactory::create();
        $collection = CollectionFactory::create([
            'owner_id' => $other_user->owner()->id,
            'is_public' => false,
        ]);
        $link1 = LinkFactory::create([
            'owner_id' => $other_user->owner()->id,
            'is_hidden' => true,
        ]);
        $link2 = LinkFactory::create([
            'owner_id' => $other_user->owner()->id,
            'is_hidden' => false,
        ]);
        $link1->addCollection($collection, by: $other_user, at: \Minz\Time::ago(5, 'minutes'));
        $link2->addCollection($collection, by: $other_user, at: \Minz\Time::ago(10, 'minutes'));

        $response = $this->apiRun('GET', "/api/v1/links?collection={$collection->id}");

        $this->assertResponseCode($response, 403);
        $this->assertApiResponse($response, [
            'error' => 'You cannot access the collection.',
        ]);
    }

    public function testIndexFailsIfNotConnected(): void
    {
        $user = UserFactory::create();
        $collection = CollectionFactory::create([
            'owner_id' => $user->owner()->id,
        ]);
        $link1 = LinkFactory::create([
            'owner_id' => $user->owner()->id,
            'is_hidden' => true,
        ]);
        $link2 = LinkFactory::create([
            'owner_id' => $user->owner()->id,
            'is_hidden' => false,
        ]);
        $link1->addCollection($collection, by: $user, at: \Minz\Time::ago(5, 'minutes'));
        $link2->addCollection($collection, by: $user, at: \Minz\Time::ago(10, 'minutes'));

        $response = $this->apiRun('GET', "/api/v1/links?collection={$collection->id}");

        $this->assertResponseCode($response, 401);
        $this->assertApiResponse($response, [
            'error' => 'The request is not authenticated.',
        ]);
    }

    public function testShowReturnsTheLink(): void
    {
        $user = $this->login();
        $other_user = UserFactory::create();
        $link = LinkFactory::create([
            'owner_id' => $other_user->owner()->id,
            'is_hidden' => false,
        ]);
        $collection = CollectionFactory::create([
            'owner_id' => $other_user->owner()->id,
            'is_public' => true,
        ]);
        $collection->addLinks([$link], by: $other_user);

        $response = $this->apiRun('GET', "/api/v1/links/{$link->id}");

        $this->assertResponseCode($response, 200);
        $this->assertApiResponse($response, $link->toJson($user));
    }

    public function testShowReturnsThePrivateCollectionsThatTheUserCanView(): void
    {
        $user = $this->login();
        $other_user = UserFactory::create();
        $owned_collection = CollectionFactory::create([
            'owner_id' => $user->owner()->id,
            'is_public' => false,
        ]);
        $shared_collection = CollectionFactory::create([
            'owner_id' => $other_user->owner()->id,
            'is_public' => false,
        ]);
        $shared_collection->shareWith($user, 'write');
        $link = LinkFactory::create([
            'owner_id' => $user->owner()->id,
            'is_hidden' => false,
        ]);
        $link->addCollections([$owned_collection, $shared_collection], by: $user);

        $response = $this->apiRun('GET', "/api/v1/links/{$link->id}");

        $this->assertResponseCode($response, 200);
        $json = $this->responseToJson($response);
        $this->assertIsArray($json['collections']);
        $collection_ids = $json['collections'];
        sort($collection_ids);
        $expected_ids = [$owned_collection->id, $shared_collection->id];
        sort($expected_ids);
        $this->assertSame($expected_ids, $collection_ids);
    }

    public function testShowDoesNotReturnTheCollectionsThatTheUserCannotView(): void
    {
        $this->login();
        $other_user = UserFactory::create();
        $public_collection = CollectionFactory::create([
            'owner_id' => $other_user->owner()->id,
            'is_public' => true,
        ]);
        $private_collection = CollectionFactory::create([
            'owner_id' => $other_user->owner()->id,
            'is_public' => false,
        ]);
        $link = LinkFactory::create([
            'owner_id' => $other_user->owner()->id,
            'is_hidden' => false,
        ]);
        $link->addCollections([$public_collection, $private_collection], by: $other_user);

        $response = $this->apiRun('GET', "/api/v1/links/{$link->id}");

        $this->assertResponseCode($response, 200);
        $json = $this->responseToJson($response);
        $this->assertSame([$public_collection->id], $json['collections']);
    }

    public function testShowFailsIfTheLinkDoesNotExist(): void
    {
        $this->login();
        LinkFactory::create([
            'owner_id' => UserFactory::create()->owner()->id,
            'is_hidden' => false,
        ]);

        $response = $this->apiRun('GET', '/api/v1/links/not-an-id');

        $this->assertResponseCode($response, 404);
        $this->assertApiResponse($response, [
            'error' => 'The link does not exist.',
        ]);
    }

    public function testShowFailsIfPermissionIsNotGiven(): void
    {
        $this->login();
        $link = LinkFactory::create([
            'owner_id' => UserFactory::create()->owner()->id,
            'is_hidden' => true,
        ]);

        $response = $this->apiRun('GET', "/api/v1/links/{$link->id}");

        $this->assertResponseCode($response, 403);
        $this->assertApiResponse($response, [
            'error' => 'You cannot access the link.',
        ]);
    }

    public function testShowFailsIfNotConnected(): void
    {
        $user = UserFactory::create();
        $link = LinkFactory::create([
            'owner_id' => $user->owner()->id,
            'is_hidden' => false,
        ]);

        $response = $this->apiRun('GET', "/api/v1/links/{$link->id}");

        $this->assertResponseCode($response, 401);
        $this->assertApiResponse($response, [
            'error' => 'The request is not authenticated.',
        ]);
    }

    public function testUpdateUpdatesTheLink(): void
    {
        $user = $this->login();
        $old_title = 'My link';
        $old_reading_time = 21;
        $new_title = 'The link';
        $new_reading_time = 42;
        $old_origin = 'Internet';
        $new_origin = 'The Web';
        $old_origin_is_public = false;
        $new_origin_is_public = true;
        $link = LinkFactory::create([
            'owner_id' => $user->owner()->id,
            'title' => $old_title,
            'reading_time' => $old_reading_time,
            'origin' => $old_origin,
            'origin_is_public' => $old_origin_is_public,
        ]);

        $response = $this->apiRun('PATCH', "/api/v1/links/{$link->id}", [
            'title' => $new_title,
            'reading_time' => $new_reading_time,
            'origin' => $new_origin,
            'origin_is_public' => $new_origin_is_public,
        ]);

        $this->assertResponseCode($response, 200);
        $link = $link->reload();
        $this->assertSame($new_title, $link->title);
        $this->assertSame($new_reading_time, $link->reading_time);
        $this->assertSame($new_origin, $link->origin);
        $this->assertSame($new_origin_is_public, $link->origin_is_public);
        $this->assertApiResponse($response, $link->toJson($user));
    }

    public function testUpdateFailsIfNameIsMissing(): void
    {
        $user = $this->login();
        $old_title = 'My link';
        $old_reading_time = 21;
        $new_title = '';
        $new_reading_time = 42;
        $link = LinkFactory::create([
            'owner_id' => $user->owner()->id,
            'title' => $old_title,
            'reading_time' => $old_reading_time,
        ]);

        $response = $this->apiRun('PATCH', "/api/v1/links/{$link->id}", [
            'title' => $new_title,
            'reading_time' => $new_reading_time,
        ]);

        $this->assertResponseCode($response, 400);
        $link = $link->reload();
        $this->assertSame($old_title, $link->title);
        $this->assertSame($old_reading_time, $link->reading_time);
        $this->assertApiError(
            $response,
            'title',
            ['presence', 'The title is required.']
        );
    }

    public function testUpdateFailsIfPermissionIsNotGiven(): void
    {
        $this->login();
        $old_title = 'My link';
        $old_reading_time = 21;
        $new_title = 'The link';
        $new_reading_time = 42;
        $link = LinkFactory::create([
            'owner_id' => UserFactory::create()->owner()->id,
            'title' => $old_title,
            'reading_time' => $old_reading_time,
        ]);

        $response = $this->apiRun('PATCH', "/api/v1/links/{$link->id}", [
            'title' => $new_title,
            'reading_time' => $new_reading_time,
        ]);

        $this->assertResponseCode($response, 403);
        $link = $link->reload();
        $this->assertSame($old_title, $link->title);
        $this->assertSame($old_reading_time, $link->reading_time);
        $this->assertApiResponse($response, [
            'error' => 'You cannot update the link.',
        ]);
    }

    public function testUpdateFailsIfCollectionDoesNotExist(): void
    {
        $user = $this->login();
        $old_title = 'My link';
        $old_reading_time = 21;
        $new_title = 'The link';
        $new_reading_time = 42;
        $link = LinkFactory::create([
            'owner_id' => $user->owner()->id,
            'title' => $old_title,
            'reading_time' => $old_reading_time,
        ]);

        $response = $this->apiRun('PATCH', '/api/v1/links/not-an-id', [
            'title' => $new_title,
            'reading_time' => $new_reading_time,
        ]);

        $this->assertResponseCode($response, 404);
        $link = $link->reload();
        $this->assertSame($old_title, $link->title);
        $this->assertSame($old_reading_time, $link->reading_time);
        $this->assertApiResponse($response, [
            'error' => 'The link does not exist.',
        ]);
    }

    public function testUpdateFailsIfNotConnected(): void
    {
        $user = UserFactory::create();
        $old_title = 'My link';
        $old_reading_time = 21;
        $new_title = 'The link';
        $new_reading_time = 42;
        $link = LinkFactory::create([
            'owner_id' => $user->owner()->id,
            'title' => $old_title,
            'reading_time' => $old_reading_time,
        ]);

        $response = $this->apiRun('PATCH', "/api/v1/links/{$link->id}", [
            'title' => $new_title,
            'reading_time' => $new_reading_time,
        ]);

        $this->assertResponseCode($response, 401);
        $link = $link->reload();
        $this->assertSame($old_title, $link->title);
        $this->assertSame($old_reading_time, $link->reading_time);
        $this->assertApiResponse($response, [
            'error' => 'The request is not authenticated.',
        ]);
    }

    public function testDeleteRemovesTheCollection(): void
    {
        $user = $this->login();
        $link = LinkFactory::create([
            'owner_id' => $user->owner()->id,
        ]);

        $response = $this->apiRun('DELETE', "/api/v1/links/{$link->id}");

        $this->assertResponseCode($response, 200);
        $this->assertFalse(models\Link::exists($link->id));
    }

    public function testDeleteFailsIfPermissionIsNotGiven(): void
    {
        $this->login();
        $link = LinkFactory::create([
            'owner_id' => UserFactory::create()->owner()->id,
        ]);

        $response = $this->apiRun('DELETE', "/api/v1/links/{$link->id}");

        $this->assertResponseCode($response, 403);
        $this->assertApiResponse($response, [
            'error' => 'You cannot delete the link.',
        ]);
        $this->assertTrue(models\Link::exists($link->id));
    }

    public function testDeleteFailsIfTheCollectionDoesNotExist(): void
    {
        $this->login();
        $link = LinkFactory::create([
            'owner_id' => UserFactory::create()->owner()->id,
        ]);

        $response = $this->apiRun('DELETE', '/api/v1/links/not-an-id');

        $this->assertResponseCode($response, 404);
        $this->assertApiResponse($response, [
            'error' => 'The link does not exist.',
        ]);
        $this->assertTrue(models\Link::exists($link->id));
    }

    public function testDeleteFailsIfNotConnected(): void
    {
        $user = UserFactory::create();
        $link = LinkFactory::create([
            'owner_id' => $user->owner()->id,
        ]);

        $response = $this->apiRun('DELETE', "/api/v1/links/{$link->id}");

        $this->assertResponseCode($response, 401);
        $this->assertApiResponse($response, [
            'error' => 'The request is not authenticated.',
        ]);
        $this->assertTrue(models\Link::exists($link->id));
    }
}
