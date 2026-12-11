<?php

namespace App\migrations;

use App\models;
use tests\factories\LinkFactory;
use tests\factories\UserFactory;

class Migration202612110007MergeDuplicatedJournalsTest extends \PHPUnit\Framework\TestCase
{
    use \tests\MigrationsHelper;

    public function testMigrateMergesTheJournalsOfAUser(): void
    {
        $this->migrateUntil(Migration202612110007MergeDuplicatedJournals::class);
        $user = UserFactory::create();
        $kept_journal = new models\Journal($user);
        $kept_journal->created_at = \Minz\Time::ago(2, 'days');
        $kept_journal->save();
        $duplicated_journal = new models\Journal($user);
        $duplicated_journal->created_at = \Minz\Time::ago(1, 'day');
        $duplicated_journal->save();
        $link = LinkFactory::create();
        $other_link = LinkFactory::create();
        $oldest_published_at = \Minz\Time::ago(5, 'days');
        $kept_journal->addLinks([$link], by: $user, at: \Minz\Time::ago(1, 'hour'));
        $duplicated_journal->addLinks([$link], by: $user, at: $oldest_published_at);
        $duplicated_journal->addLinks([$other_link], by: $user, at: \Minz\Time::ago(3, 'days'));
        $migration = new Migration202612110007MergeDuplicatedJournals();

        $result = $migration->migrate();

        $this->assertTrue($result);
        $this->assertFalse(models\Journal::exists($duplicated_journal->id));
        $this->assertTrue($kept_journal->hasLink($other_link));
        $link_to_journal = models\LinkToList::requireBy([
            'link_id' => $link->id,
            'collection_id' => $kept_journal->id,
        ]);
        $this->assertSame(
            $oldest_published_at->getTimestamp(),
            $link_to_journal->created_at->getTimestamp(),
        );
    }
}
