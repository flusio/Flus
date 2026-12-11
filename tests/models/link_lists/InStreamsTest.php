<?php

namespace App\models\link_lists;

use App\models;
use tests\factories\CollectionFactory;
use tests\factories\StreamFactory;
use tests\factories\UserFactory;

class InStreamsTest extends \PHPUnit\Framework\TestCase
{
    use \Minz\Tests\InitializerHelper;

    public function testListByStreamOnlyListsThePublicSourcesIfNoContextUser(): void
    {
        $user = UserFactory::create();
        $stream = StreamFactory::create([
            'owner_id' => $user->owner()->id,
        ]);
        $public_collection = CollectionFactory::create([
            'is_public' => true,
        ]);
        $private_collection = CollectionFactory::create([
            'owner_id' => $user->owner()->id,
            'is_public' => false,
        ]);
        $stream->addSource($public_collection);
        $stream->addSource($private_collection);

        $sources = models\Source::listByStream($stream);

        $this->assertSame(1, count($sources));
        $this->assertSame($public_collection->id, $sources[0]->id);
    }

    public function testListByStreamExcludesTheCollectionsTheContextUserCannotView(): void
    {
        $user = UserFactory::create();
        $other_user = UserFactory::create();
        $stream = StreamFactory::create([
            'owner_id' => $user->owner()->id,
        ]);
        $public_collection = CollectionFactory::create([
            'is_public' => true,
        ]);
        $private_collection = CollectionFactory::create([
            'owner_id' => $other_user->owner()->id,
            'is_public' => false,
        ]);
        $stream->addSource($public_collection);
        $stream->addSource($private_collection);

        $sources = models\Source::listByStream($stream, [
            'context_user' => $user,
        ]);

        $this->assertSame(1, count($sources));
        $this->assertSame($public_collection->id, $sources[0]->id);
    }

    public function testListByStreamKeepsThePrivateCollectionsOfTheContextUser(): void
    {
        $user = UserFactory::create();
        $stream = StreamFactory::create([
            'owner_id' => $user->owner()->id,
        ]);
        $private_collection = CollectionFactory::create([
            'owner_id' => $user->owner()->id,
            'is_public' => false,
        ]);
        $stream->addSource($private_collection);

        $sources = models\Source::listByStream($stream, [
            'context_user' => $user,
        ]);

        $this->assertSame(1, count($sources));
        $this->assertSame($private_collection->id, $sources[0]->id);
    }
}
