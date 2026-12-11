<?php

namespace App\controllers\api\v1\journal;

use tests\factories\CollectionFactory;
use tests\factories\LinkFactory;
use tests\factories\UserFactory;

class LaterTest extends \PHPUnit\Framework\TestCase
{
    use \Minz\Tests\InitializerHelper;
    use \tests\ApiHelper;

    public function testCreateMarksTheLinksOfTheJournalAsReadLater(): void
    {
        $user = $this->login();
        $journal = $user->journal();
        $link1 = LinkFactory::create([
            'owner_id' => $user->owner()->id,
        ]);
        $link2 = LinkFactory::create([
            'owner_id' => $user->owner()->id,
        ]);
        $journal->addLinks([$link1, $link2], by: $user);

        $this->assertFalse($user->hasReadLater($link1));
        $this->assertFalse($user->hasReadLater($link2));

        $response = $this->apiRun('POST', '/api/v1/journal/later');

        $this->assertResponseCode($response, 200);
        $this->assertTrue($user->hasReadLater($link1));
        $this->assertTrue($user->hasReadLater($link2));
    }

    public function testCreateCanMakAsReadLaterByDate(): void
    {
        $user = $this->login();
        $journal = $user->journal();
        $link1 = LinkFactory::create([
            'url' => 'https://example.com/1',
            'owner_id' => $user->owner()->id,
        ]);
        $link2 = LinkFactory::create([
            'url' => 'https://example.com/2',
            'owner_id' => $user->owner()->id,
        ]);
        $journal->addLinks([$link1], by: $user, at: new \DateTimeImmutable('2025-08-22'));
        $journal->addLinks([$link2], by: $user, at: new \DateTimeImmutable('2025-08-23'));

        $this->assertFalse($user->hasReadLater($link1));
        $this->assertFalse($user->hasReadLater($link2));

        $response = $this->apiRun('POST', '/api/v1/journal/later', [
            'date' => '2025-08-22'
        ]);

        $this->assertResponseCode($response, 200);
        $this->assertTrue($user->hasReadLater($link1));
        $this->assertFalse($user->hasReadLater($link2));
    }

    public function testCreateCanMakAsReadLaterByOrigin(): void
    {
        $user = $this->login();
        $journal = $user->journal();
        $collection = CollectionFactory::create();
        $link1 = LinkFactory::create([
            'url' => 'https://example.com/1',
            'owner_id' => $user->owner()->id,
            'source_id' => $collection->id,
        ]);
        $link2 = LinkFactory::create([
            'url' => 'https://example.com/2',
            'owner_id' => $user->owner()->id,
        ]);
        $journal->addLinks([$link1, $link2], by: $user);

        $this->assertFalse($user->hasReadLater($link1));
        $this->assertFalse($user->hasReadLater($link2));

        $response = $this->apiRun('POST', '/api/v1/journal/later', [
            'source' => $collection->id,
        ]);

        $this->assertResponseCode($response, 200);
        $this->assertTrue($user->hasReadLater($link1));
        $this->assertFalse($user->hasReadLater($link2));
    }

    public function testCreateFailsIfNotConnected(): void
    {
        $user = UserFactory::create();
        $journal = $user->journal();
        $link1 = LinkFactory::create([
            'owner_id' => $user->owner()->id,
        ]);
        $link2 = LinkFactory::create([
            'owner_id' => $user->owner()->id,
        ]);
        $journal->addLinks([$link1, $link2], by: $user);

        $this->assertFalse($user->hasReadLater($link1));
        $this->assertFalse($user->hasReadLater($link2));

        $response = $this->apiRun('POST', '/api/v1/journal/read');

        $this->assertResponseCode($response, 401);
        $this->assertFalse($user->hasReadLater($link1));
        $this->assertFalse($user->hasReadLater($link2));
        $this->assertApiResponse($response, [
            'error' => 'The request is not authenticated.',
        ]);
    }
}
