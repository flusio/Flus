<?php

namespace App\migrations;

use App\models;
use tests\factories\CollectionFactory;
use tests\factories\LinkFactory;
use tests\factories\StreamFactory;
use tests\factories\UserFactory;

class Migration202612110001FillOwnerIdsTest extends \PHPUnit\Framework\TestCase
{
    use \tests\MigrationsHelper;

    public function testMigrateSetsTheOwnersOfTheContents(): void
    {
        $this->migrateUntil(Migration202612110001FillOwnerIds::class);
        $user = UserFactory::create();
        $link = LinkFactory::create([
            'owner_id' => $user->owner()->id,
        ]);
        $feed_link = LinkFactory::create([
            'owner_id' => models\SystemOwner::get()->id,
        ]);
        $collection = CollectionFactory::create([
            'owner_id' => $user->owner()->id,
        ]);
        $stream = StreamFactory::create([
            'owner_id' => $user->owner()->id,
        ]);
        $follow = $user->follow($collection);
        // Reproduce the state left by the migration which created the owners:
        // all the contents belong to the system owner, which doesn't exist.
        \Minz\Database::get()->exec(<<<'SQL'
            UPDATE links SET owner_id = 'system';
            UPDATE collections SET owner_id = 'system';
            UPDATE streams SET owner_id = 'system';
            UPDATE followed_collections SET owner_id = 'system';
            DELETE FROM owners;
        SQL);
        $migration = new Migration202612110001FillOwnerIds();

        $result = $migration->migrate();

        $this->assertTrue($result);
        $this->assertTrue(models\Owner::exists(models\SystemOwner::ID));
        $owner = models\UserOwner::requireBy(['user_id' => $user->id]);
        $this->assertSame($owner->id, $link->reload()->owner_id);
        $this->assertSame($owner->id, $collection->reload()->owner_id);
        $this->assertSame($owner->id, $stream->reload()->owner_id);
        $this->assertSame($owner->id, $follow->reload()->owner_id);
        $this->assertSame(models\SystemOwner::ID, $feed_link->reload()->owner_id);
    }
}
