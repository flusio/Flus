<?php

namespace App\models\links;

use App\models;
use tests\factories\CollectionFactory;
use tests\factories\CollectionShareFactory;
use tests\factories\LinkFactory;
use tests\factories\NoteFactory;
use tests\factories\UserFactory;

class AddedByUserTest extends \PHPUnit\Framework\TestCase
{
    use \Minz\Tests\InitializerHelper;
    use \tests\FakerHelper;

    public function testBulkInsert(): void
    {
        $user = UserFactory::create();
        /** @var string */
        $link_url_1 = $this->fake('url');
        /** @var string */
        $link_url_2 = $this->fake('url');
        /** @var string */
        $link_url_3 = $this->fake('url');
        $link_1 = new models\Link($link_url_1, $user->owner(), by: $user);
        $link_1->is_hidden = true;
        $link_2 = new models\Link($link_url_2, $user->owner(), by: $user);
        $link_2->is_hidden = true;
        $link_3 = new models\Link($link_url_3, $user->owner(), by: $user);
        $link_3->is_hidden = false;
        /** @var \DateTimeImmutable */
        $created_at = $this->fake('dateTime');
        $link_1->created_at = $created_at;
        /** @var \DateTimeImmutable */
        $created_at = $this->fake('dateTime');
        $link_2->created_at = $created_at;
        /** @var \DateTimeImmutable */
        $created_at = $this->fake('dateTime');
        $link_3->created_at = $created_at;

        $this->assertSame(0, models\Link::count());

        $result = models\Link::bulkInsert([$link_1, $link_2, $link_3]);

        $this->assertTrue($result);
        $this->assertSame(3, models\Link::count());
        $this->assertTrue(models\Link::exists($link_1->id));
        $this->assertTrue(models\Link::exists($link_2->id));
        $this->assertTrue(models\Link::exists($link_3->id));
    }

    public function testCopyKeepsUrlEvenIfNotSanitized(): void
    {
        $user = UserFactory::create();
        // The URL is not sanitized with the current rules (the scheme should
        // be lowercased).
        $url = 'HTTPS://example.org/report';
        $link = LinkFactory::create([
            'owner_id' => UserFactory::create()->owner()->id,
            'url' => $url,
        ]);

        $copied_link = models\Link::copy($link, $user->owner(), by: $user);

        $this->assertSame($url, $copied_link->url);
        $this->assertSame($link->url_hash, $copied_link->url_hash);
        $this->assertSame($user->id, $copied_link->user_id);
    }

    public function testListByUser(): void
    {
        $user = UserFactory::create();
        /** @var \DateTimeImmutable */
        $published_at = $this->fake('dateTime');
        $link = LinkFactory::create([
            'owner_id' => $user->owner()->id,
            'created_at' => $published_at,
        ]);

        $links = models\Link::listByUser($user);

        $this->assertSame(1, count($links));
        $this->assertSame($link->id, $links[0]->id);
        $this->assertEquals($published_at, $links[0]->published_at);
    }

    public function testListByUserConsidersPublishedAtWhenUnsharedIsFalse(): void
    {
        $user = UserFactory::create();
        /** @var \DateTimeImmutable */
        $published_at = $this->fake('dateTime');
        $link = LinkFactory::create([
            'owner_id' => $user->owner()->id,
            'is_hidden' => false,
        ]);
        $collection = CollectionFactory::create([
            'owner_id' => $user->owner()->id,
            'is_public' => true,
        ]);
        $collection->addLinks([$link], by: $user, at: $published_at);

        $links = models\Link::listByUser($user, [
            'unshared' => false,
        ]);

        $this->assertSame(1, count($links));
        $this->assertEquals($published_at, $links[0]->published_at);
    }

    public function testListByUserCanListSharedOnly(): void
    {
        $user = UserFactory::create();
        LinkFactory::create([
            'owner_id' => $user->owner()->id,
            'is_hidden' => false,
        ]);
        $unshared_link_2 = LinkFactory::create([
            'owner_id' => $user->owner()->id,
            'is_hidden' => true,
        ]);
        $unshared_link_3 = LinkFactory::create([
            'owner_id' => $user->owner()->id,
            'is_hidden' => false,
        ]);
        $shared_link = LinkFactory::create([
            'owner_id' => $user->owner()->id,
            'is_hidden' => false,
        ]);
        $private_collection = CollectionFactory::create([
            'owner_id' => $user->owner()->id,
            'is_public' => false,
        ]);
        $public_collection = CollectionFactory::create([
            'owner_id' => $user->owner()->id,
            'is_public' => true,
        ]);
        $public_collection->addLinks([$unshared_link_2], by: $user);
        $private_collection->addLinks([$unshared_link_3], by: $user);
        $public_collection->addLinks([$shared_link], by: $user);

        $links = models\Link::listByUser($user, [
            'unshared' => false,
        ]);

        $this->assertSame(1, count($links));
        $this->assertSame($shared_link->id, $links[0]->id);
    }

    public function testListByUserCanLimitResults(): void
    {
        $user = UserFactory::create();
        LinkFactory::create([
            'owner_id' => $user->owner()->id,
            'created_at' => \Minz\Time::ago(3, 'days'),
        ]);
        $link_2 = LinkFactory::create([
            'owner_id' => $user->owner()->id,
            'created_at' => \Minz\Time::ago(2, 'days'),
        ]);
        $link_3 = LinkFactory::create([
            'owner_id' => $user->owner()->id,
            'created_at' => \Minz\Time::ago(1, 'days'),
        ]);

        $links = models\Link::listByUser($user, [
            'limit' => 2,
        ]);

        $this->assertSame(2, count($links));
        $this->assertSame($link_3->id, $links[0]->id);
        $this->assertSame($link_2->id, $links[1]->id);
    }

    public function testListByUserCanOffsetResults(): void
    {
        $user = UserFactory::create();
        $link_1 = LinkFactory::create([
            'owner_id' => $user->owner()->id,
            'created_at' => \Minz\Time::ago(3, 'days'),
        ]);
        $link_2 = LinkFactory::create([
            'owner_id' => $user->owner()->id,
            'created_at' => \Minz\Time::ago(2, 'days'),
        ]);
        LinkFactory::create([
            'owner_id' => $user->owner()->id,
            'created_at' => \Minz\Time::ago(1, 'days'),
        ]);

        $links = models\Link::listByUser($user, [
            'offset' => 1,
        ]);

        $this->assertSame(2, count($links));
        $this->assertSame($link_2->id, $links[0]->id);
        $this->assertSame($link_1->id, $links[1]->id);
    }

    public function testListByUserDoesNotDuplicateLinks(): void
    {
        $user = UserFactory::create();
        $today = \Minz\Time::relative('today');
        $yesterday = \Minz\Time::relative('today -1 day');
        $link = LinkFactory::create([
            'owner_id' => $user->owner()->id,
            'is_hidden' => false,
        ]);
        $public_collection_1 = CollectionFactory::create([
            'owner_id' => $user->owner()->id,
            'is_public' => true,
        ]);
        $public_collection_2 = CollectionFactory::create([
            'owner_id' => $user->owner()->id,
            'is_public' => true,
        ]);
        $public_collection_1->addLinks([$link], by: $user, at: $today);
        $public_collection_2->addLinks([$link], by: $user, at: $yesterday);

        $links = models\Link::listByUser($user, [
            'unshared' => false,
        ]);

        $this->assertSame(1, count($links));
        $this->assertEquals($today, $links[0]->published_at);
    }

    public function testListByUserLimitsResultsAfterDeduplication(): void
    {
        $user = UserFactory::create();
        $today = \Minz\Time::relative('today');
        $yesterday = \Minz\Time::relative('today -1 day');
        $two_days_ago = \Minz\Time::relative('today -2 days');
        $three_days_ago = \Minz\Time::relative('today -3 days');
        $link_1 = LinkFactory::create([
            'owner_id' => $user->owner()->id,
            'is_hidden' => false,
        ]);
        $link_2 = LinkFactory::create([
            'owner_id' => $user->owner()->id,
            'is_hidden' => false,
        ]);
        $link_3 = LinkFactory::create([
            'owner_id' => $user->owner()->id,
            'is_hidden' => false,
        ]);
        $public_collection_1 = CollectionFactory::create([
            'owner_id' => $user->owner()->id,
            'is_public' => true,
        ]);
        $public_collection_2 = CollectionFactory::create([
            'owner_id' => $user->owner()->id,
            'is_public' => true,
        ]);
        $public_collection_2->addLinks([$link_1], by: $user, at: $three_days_ago);
        $public_collection_1->addLinks([$link_2], by: $user, at: $two_days_ago);
        $public_collection_1->addLinks([$link_3], by: $user, at: $yesterday);
        $public_collection_1->addLinks([$link_1], by: $user, at: $today);

        $links = models\Link::listByUser($user, [
            'unshared' => false,
            'limit' => 2,
        ]);

        $this->assertSame(2, count($links));
        $this->assertEquals($link_1->id, $links[0]->id);
        $this->assertEquals($link_3->id, $links[1]->id);
    }

    public function testListSuggestedForWithLinkInOwnedCollection(): void
    {
        $url = 'https://flus.fr';
        $user = UserFactory::create();
        $link = LinkFactory::create([
            'owner_id' => $user->owner()->id,
            'url' => $url,
        ]);
        $other_user = UserFactory::create();
        $other_link = LinkFactory::create([
            'owner_id' => $other_user->owner()->id,
            'url' => $url,
        ]);
        NoteFactory::create([
            'user_id' => $other_user->id,
            'link_id' => $other_link->id,
        ]);
        $collection = CollectionFactory::create([
            'owner_id' => $user->owner()->id,
        ]);
        $collection->addLinks([$other_link], by: $other_user);

        $links = models\Link::listSuggestedFor($user, $link);

        $this->assertSame(1, count($links));
        $this->assertSame($other_link->id, $links[0]->id);
    }

    public function testListSuggestedForWithLinkInSharedCollection(): void
    {
        $url = 'https://flus.fr';
        $user = UserFactory::create();
        $link = LinkFactory::create([
            'owner_id' => $user->owner()->id,
            'url' => $url,
        ]);
        $other_user = UserFactory::create();
        $other_link = LinkFactory::create([
            'owner_id' => $other_user->owner()->id,
            'url' => $url,
        ]);
        NoteFactory::create([
            'user_id' => $other_user->id,
            'link_id' => $other_link->id,
        ]);
        $collection = CollectionFactory::create([
            'owner_id' => $other_user->owner()->id,
        ]);
        $collection->addLinks([$other_link], by: $other_user);
        CollectionShareFactory::create([
            'user_id' => $user->id,
            'collection_id' => $collection->id,
        ]);

        $links = models\Link::listSuggestedFor($user, $link);

        $this->assertSame(1, count($links));
        $this->assertSame($other_link->id, $links[0]->id);
    }

    public function testListSuggestedForDoesNotReturnLinksNotRelatedToUser(): void
    {
        $url = 'https://flus.fr';
        $user = UserFactory::create();
        $link = LinkFactory::create([
            'owner_id' => $user->owner()->id,
            'url' => $url,
        ]);
        $other_user = UserFactory::create();
        $other_link = LinkFactory::create([
            'owner_id' => $other_user->owner()->id,
            'url' => $url,
        ]);
        NoteFactory::create([
            'user_id' => $other_user->id,
            'link_id' => $other_link->id,
        ]);

        $links = models\Link::listSuggestedFor($user, $link);

        $this->assertSame(0, count($links));
    }

    public function testListSuggestedForDoesNotReturnLinksWithoutNotes(): void
    {
        $url = 'https://flus.fr';
        $user = UserFactory::create();
        $link = LinkFactory::create([
            'owner_id' => $user->owner()->id,
            'url' => $url,
        ]);
        $other_user = UserFactory::create();
        $other_link = LinkFactory::create([
            'owner_id' => $other_user->owner()->id,
            'url' => $url,
        ]);
        $collection = CollectionFactory::create([
            'owner_id' => $user->owner()->id,
        ]);
        $collection->addLinks([$other_link], by: $other_user);

        $links = models\Link::listSuggestedFor($user, $link);

        $this->assertSame(0, count($links));
    }

    public function testListToFetchWithSerie(): void
    {
        $link1 = LinkFactory::create([
            'id' => '42',
            'fetched_at' => null,
        ]);
        $link2 = LinkFactory::create([
            'id' => '43',
            'fetched_at' => null,
        ]);
        $link3 = LinkFactory::create([
            'id' => '44',
            'fetched_at' => null,
        ]);

        $serie = ['total' => 3, 'number' => 0];
        $links = models\Link::listToFetch(serie: $serie);
        $this->assertSame(1, count($links));
        $this->assertSame($link1->id, $links[0]->id);

        $serie = ['total' => 3, 'number' => 1];
        $links = models\Link::listToFetch(serie: $serie);
        $this->assertSame(1, count($links));
        $this->assertSame($link2->id, $links[0]->id);

        $serie = ['total' => 3, 'number' => 2];
        $links = models\Link::listToFetch(serie: $serie);
        $this->assertSame(1, count($links));
        $this->assertSame($link3->id, $links[0]->id);
    }
}
