<?php

namespace App\migrations;

use App\models;
use tests\factories\CollectionFactory;
use tests\factories\LinkFactory;
use tests\factories\NoteFactory;
use tests\factories\UserFactory;

class Migration202612110003MergeDuplicatedLinksTest extends \PHPUnit\Framework\TestCase
{
    use \tests\MigrationsHelper;

    public function testMigrateMergesTheDuplicatedLinks(): void
    {
        $this->migrateUntil(Migration202612110003MergeDuplicatedLinks::class);
        $user = UserFactory::create();
        $url = 'https://example.com/report';
        $kept_link = LinkFactory::create([
            'owner_id' => $user->owner()->id,
            'url' => $url,
            'created_at' => \Minz\Time::ago(2, 'days'),
            'is_hidden' => false,
        ]);
        $duplicated_link = LinkFactory::create([
            'owner_id' => $user->owner()->id,
            'url' => $url,
            'created_at' => \Minz\Time::ago(1, 'day'),
            'is_hidden' => false,
        ]);
        $collection = CollectionFactory::create([
            'owner_id' => $user->owner()->id,
        ]);
        $other_collection = CollectionFactory::create([
            'owner_id' => $user->owner()->id,
        ]);
        $oldest_published_at = \Minz\Time::ago(5, 'days');
        $kept_link->addCollection($collection, by: $user, at: \Minz\Time::ago(1, 'hour'));
        $duplicated_link->addCollection($collection, by: $user, at: $oldest_published_at);
        $duplicated_link->addCollection($other_collection, by: $user, at: \Minz\Time::ago(3, 'days'));
        $note = NoteFactory::create([
            'link_id' => $duplicated_link->id,
            'user_id' => $user->id,
            'content' => 'To read for the #thesis',
        ]);
        $migration = new Migration202612110003MergeDuplicatedLinks();

        $result = $migration->migrate();

        $this->assertTrue($result);
        $this->assertFalse(models\Link::exists($duplicated_link->id));
        $kept_link = $kept_link->reload();
        $this->assertSame(['thesis' => 'thesis'], $kept_link->tags);
        $this->assertSame($kept_link->id, $note->reload()->link_id);
        $link_to_collection = models\LinkToList::requireBy([
            'link_id' => $kept_link->id,
            'collection_id' => $collection->id,
        ]);
        $this->assertSame(
            $oldest_published_at->getTimestamp(),
            $link_to_collection->created_at->getTimestamp(),
        );
        $this->assertTrue(models\LinkToList::existsBy([
            'link_id' => $kept_link->id,
            'collection_id' => $other_collection->id,
        ]));
    }

    public function testMigrateHidesTheMergedLinkIfADuplicateWasHidden(): void
    {
        $this->migrateUntil(Migration202612110003MergeDuplicatedLinks::class);
        $user = UserFactory::create();
        $url = 'https://example.com/report';
        $kept_link = LinkFactory::create([
            'owner_id' => $user->owner()->id,
            'url' => $url,
            'created_at' => \Minz\Time::ago(2, 'days'),
            'is_hidden' => false,
        ]);
        LinkFactory::create([
            'owner_id' => $user->owner()->id,
            'url' => $url,
            'created_at' => \Minz\Time::ago(1, 'day'),
            'is_hidden' => true,
        ]);
        $migration = new Migration202612110003MergeDuplicatedLinks();

        $result = $migration->migrate();

        $this->assertTrue($result);
        $this->assertTrue($kept_link->reload()->is_hidden);
    }
}
