<?php

namespace App\models;

use App\models;
use tests\factories\CollectionFactory;
use tests\factories\FeedFactory;
use tests\factories\LinkFactory;
use tests\factories\UserFactory;

class CollectionTest extends \PHPUnit\Framework\TestCase
{
    use \Minz\Tests\InitializerHelper;

    public function testListByLink(): void
    {
        $user = UserFactory::create();
        $collection_1 = CollectionFactory::create([
            'owner_id' => $user->owner()->id,
        ]);
        $collection_2 = CollectionFactory::create([
            'owner_id' => $user->owner()->id,
        ]);
        $link = LinkFactory::create(['owner_id' => $user->owner()->id]);
        $link->addCollections([$collection_1, $collection_2], by: $user);

        $collections = models\Collection::listByLink($link);

        $collection_ids = array_column($collections, 'id');
        sort($collection_ids);
        $expected_ids = [$collection_1->id, $collection_2->id];
        sort($expected_ids);
        $this->assertSame($expected_ids, $collection_ids);
    }

    public function testListByLinkDoesNotReturnFeeds(): void
    {
        $user = UserFactory::create();
        $feed = FeedFactory::create();
        $link = LinkFactory::create(['owner_id' => $user->owner()->id]);
        $feed->addLinks([$link], by: null);

        $collections = models\Collection::listByLink($link);

        $this->assertSame([], $collections);
    }

    public function testListByLinkReturnsNothingWhenTheLinkHasNoCollection(): void
    {
        $user = UserFactory::create();
        $link = LinkFactory::create(['owner_id' => $user->owner()->id]);

        $collections = models\Collection::listByLink($link);

        $this->assertSame([], $collections);
    }

    public function testListByUser(): void
    {
        $user = UserFactory::create();
        $collection = CollectionFactory::create([
            'owner_id' => $user->owner()->id,
        ]);

        $collections = models\Collection::listByUser($user);

        $this->assertSame(1, count($collections));
        $this->assertSame($collection->id, $collections[0]->id);
    }

    public function testListByUserCanExcludePrivateCollections(): void
    {
        $user = UserFactory::create();
        CollectionFactory::create([
            'owner_id' => $user->owner()->id,
            'is_public' => false,
        ]);

        $collections = models\Collection::listByUser($user, [
            'private' => false,
        ]);

        $this->assertSame(0, count($collections));
    }

    public function testListByUserCanExcludeEmptyCollections(): void
    {
        $user = UserFactory::create();
        CollectionFactory::create([
            'owner_id' => $user->owner()->id,
        ]);

        $collections = models\Collection::listByUser($user, [
            'with_visible_links' => true,
        ]);

        $this->assertSame(0, count($collections));
    }

    public function testListByUserCanExcludeCollectionsWithOnlyHiddenLinks(): void
    {
        $user = UserFactory::create();
        $collection = CollectionFactory::create([
            'owner_id' => $user->owner()->id,
        ]);
        $link = LinkFactory::create([
            'owner_id' => $user->owner()->id,
            'is_hidden' => true,
        ]);
        $collection->addLinks([$link], by: $user);

        $collections = models\Collection::listByUser($user, [
            'with_visible_links' => true,
        ]);

        $this->assertSame(0, count($collections));
    }

    public function testListByUserCanKeepCollectionsWithVisibleLinks(): void
    {
        $user = UserFactory::create();
        $collection = CollectionFactory::create([
            'owner_id' => $user->owner()->id,
        ]);
        $link = LinkFactory::create([
            'owner_id' => $user->owner()->id,
            'is_hidden' => false,
        ]);
        $collection->addLinks([$link], by: $user);

        $collections = models\Collection::listByUser($user, [
            'with_visible_links' => true,
        ]);

        $this->assertSame(1, count($collections));
        $this->assertSame($collection->id, $collections[0]->id);
    }
}
