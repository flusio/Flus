<?php

namespace App\models;

use tests\factories\CollectionFactory;
use tests\factories\LinkFactory;
use tests\factories\NoteFactory;
use tests\factories\OrganisationFactory;
use tests\factories\UserFactory;

class ActivityEntryTest extends \PHPUnit\Framework\TestCase
{
    use \Minz\Tests\InitializerHelper;
    use \Minz\Tests\TimeHelper;

    private Team $team;

    private User $member;

    /**
     * Create a team and its member on November 1st. The tests add contents on
     * the following days.
     */
    #[\PHPUnit\Framework\Attributes\Before]
    public function createTeam(): void
    {
        $this->freeze(new \DateTimeImmutable('2026-11-01 08:00'));

        $this->team = OrganisationFactory::create()->defaultTeam();
        $this->member = UserFactory::create();
        $this->team->addMember($this->member, 'member');
    }

    public function testListDaysByTeamReturnsTheDifferentTypesOfAdditions(): void
    {
        $collection = CollectionFactory::create([
            'owner_id' => $this->team->owner()->id,
            'user_id' => $this->member->id,
            'created_at' => new \DateTimeImmutable('2026-11-01 09:00'),
        ]);
        $link = LinkFactory::create([
            'owner_id' => $this->team->owner()->id,
        ]);
        $collection->addLinks([$link], by: $this->member, at: new \DateTimeImmutable('2026-11-01 10:00'));
        $note = NoteFactory::create([
            'link_id' => $link->id,
            'user_id' => $this->member->id,
            'created_at' => new \DateTimeImmutable('2026-11-01 11:00'),
        ]);

        [$entries_by_days, $next_before] = ActivityEntry::listDaysByTeam($this->team);

        $this->assertNull($next_before);
        $this->assertSame(['2026-11-01'], array_keys($entries_by_days));
        $entries = $entries_by_days['2026-11-01'];
        $this->assertSame(
            ['note_added', 'link_added', 'collection_created', 'member_joined'],
            array_column($entries, 'type'),
        );
        $targets = array_column($entries, 'target');
        $this->assertSame(
            [$link->id, $collection->id, $collection->id, $this->member->id],
            array_column($targets, 'id'),
        );
        $this->assertSame([$note->id], array_column($entries[0]->contents, 'id'));
        $this->assertSame([$link->id], array_column($entries[1]->contents, 'id'));
        $this->assertSame([], $entries[2]->contents);
        $this->assertSame([], $entries[3]->contents);
    }

    public function testListDaysByTeamGroupsConsecutiveAdditions(): void
    {
        $collection = CollectionFactory::create([
            'owner_id' => $this->team->owner()->id,
            'user_id' => $this->member->id,
            'created_at' => new \DateTimeImmutable('2026-11-01 09:00'),
        ]);
        $link_1 = LinkFactory::create([
            'owner_id' => $this->team->owner()->id,
        ]);
        $link_2 = LinkFactory::create([
            'owner_id' => $this->team->owner()->id,
        ]);
        $collection->addLinks([$link_1], by: $this->member, at: new \DateTimeImmutable('2026-11-10 10:00'));
        $collection->addLinks([$link_2], by: $this->member, at: new \DateTimeImmutable('2026-11-10 11:00'));

        [$entries_by_days] = ActivityEntry::listDaysByTeam($this->team);

        $entries = $entries_by_days['2026-11-10'];
        $this->assertSame(1, count($entries));
        $this->assertSame($this->member->id, $entries[0]->author?->id);
        $this->assertSame('11:00', $entries[0]->created_at->format('H:i'));
        $this->assertSame(2, $entries[0]->count_additions);
        $this->assertSame([$link_1->id, $link_2->id], array_column($entries[0]->contents, 'id'));
    }

    public function testListDaysByTeamDoesNotGroupAdditionsSeparatedByAnotherOne(): void
    {
        $collection_1 = CollectionFactory::create([
            'owner_id' => $this->team->owner()->id,
            'user_id' => $this->member->id,
            'created_at' => new \DateTimeImmutable('2026-11-01 09:00'),
        ]);
        $collection_2 = CollectionFactory::create([
            'owner_id' => $this->team->owner()->id,
            'user_id' => $this->member->id,
            'created_at' => new \DateTimeImmutable('2026-11-01 09:00'),
        ]);
        $link_1 = LinkFactory::create([
            'owner_id' => $this->team->owner()->id,
        ]);
        $link_2 = LinkFactory::create([
            'owner_id' => $this->team->owner()->id,
        ]);
        $collection_1->addLinks([$link_1], by: $this->member, at: new \DateTimeImmutable('2026-11-10 10:00'));
        $collection_2->addLinks([$link_1], by: $this->member, at: new \DateTimeImmutable('2026-11-10 11:00'));
        $collection_1->addLinks([$link_2], by: $this->member, at: new \DateTimeImmutable('2026-11-10 12:00'));

        [$entries_by_days] = ActivityEntry::listDaysByTeam($this->team);

        $targets = array_column($entries_by_days['2026-11-10'], 'target');
        $this->assertSame(
            [$collection_1->id, $collection_2->id, $collection_1->id],
            array_column($targets, 'id'),
        );
    }

    public function testListDaysByTeamDoesNotGroupAdditionsOfDifferentAuthors(): void
    {
        $other_member = UserFactory::create();
        $this->team->addMember($other_member, 'member');
        $collection = CollectionFactory::create([
            'owner_id' => $this->team->owner()->id,
            'user_id' => $this->member->id,
            'created_at' => new \DateTimeImmutable('2026-11-01 09:00'),
        ]);
        $link_1 = LinkFactory::create([
            'owner_id' => $this->team->owner()->id,
        ]);
        $link_2 = LinkFactory::create([
            'owner_id' => $this->team->owner()->id,
        ]);
        $collection->addLinks([$link_1], by: $this->member, at: new \DateTimeImmutable('2026-11-10 10:00'));
        $collection->addLinks([$link_2], by: $other_member, at: new \DateTimeImmutable('2026-11-10 11:00'));

        [$entries_by_days] = ActivityEntry::listDaysByTeam($this->team);

        $authors = array_column($entries_by_days['2026-11-10'], 'author');
        $this->assertSame([$other_member->id, $this->member->id], array_column($authors, 'id'));
    }

    public function testListDaysByTeamGroupsAdditionsOfFormerMembersWithoutTheirIdentity(): void
    {
        $former_member_1 = UserFactory::create();
        $former_member_2 = UserFactory::create();
        $collection = CollectionFactory::create([
            'owner_id' => $this->team->owner()->id,
            'user_id' => $this->member->id,
            'created_at' => new \DateTimeImmutable('2026-11-01 09:00'),
        ]);
        $link_1 = LinkFactory::create([
            'owner_id' => $this->team->owner()->id,
        ]);
        $link_2 = LinkFactory::create([
            'owner_id' => $this->team->owner()->id,
        ]);
        $collection->addLinks([$link_1], by: $former_member_1, at: new \DateTimeImmutable('2026-11-10 10:00'));
        $collection->addLinks([$link_2], by: $former_member_2, at: new \DateTimeImmutable('2026-11-10 11:00'));

        [$entries_by_days] = ActivityEntry::listDaysByTeam($this->team);

        $entries = $entries_by_days['2026-11-10'];
        $this->assertSame(1, count($entries));
        $this->assertNull($entries[0]->author);
        $this->assertSame(2, $entries[0]->count_additions);
    }

    public function testListDaysByTeamSeparatesTheDaysInTheTimezoneOfTheApplication(): void
    {
        // The timezone of the tests is UTC, as the one of the database: it has
        // to be changed to check that the days don't depend on the latter.
        $initial_timezone = date_default_timezone_get();
        date_default_timezone_set('Europe/Paris');

        try {
            $collection = CollectionFactory::create([
                'owner_id' => $this->team->owner()->id,
                'user_id' => $this->member->id,
                'created_at' => new \DateTimeImmutable('2026-11-01 09:00'),
            ]);
            $link_1 = LinkFactory::create([
                'owner_id' => $this->team->owner()->id,
            ]);
            $link_2 = LinkFactory::create([
                'owner_id' => $this->team->owner()->id,
            ]);
            $collection->addLinks([$link_1], by: $this->member, at: new \DateTimeImmutable('2026-11-09 23:30'));
            $collection->addLinks([$link_2], by: $this->member, at: new \DateTimeImmutable('2026-11-10 00:30'));

            [$entries_by_days] = ActivityEntry::listDaysByTeam($this->team);

            $this->assertSame(['2026-11-10', '2026-11-09', '2026-11-01'], array_keys($entries_by_days));
        } finally {
            date_default_timezone_set($initial_timezone);
        }
    }

    public function testListDaysByTeamLimitsTheContentsToTheOldestOnes(): void
    {
        $link = LinkFactory::create([
            'owner_id' => $this->team->owner()->id,
        ]);
        $notes = [];
        foreach (range(10, 10 + ActivityEntry::MAX_CONTENTS) as $minute) {
            $notes[] = NoteFactory::create([
                'link_id' => $link->id,
                'user_id' => $this->member->id,
                'created_at' => new \DateTimeImmutable("2026-11-10 10:{$minute}"),
            ]);
        }

        [$entries_by_days] = ActivityEntry::listDaysByTeam($this->team);

        $entry = $entries_by_days['2026-11-10'][0];
        $expected_notes = array_slice($notes, 0, ActivityEntry::MAX_CONTENTS);
        $this->assertSame(array_column($expected_notes, 'id'), array_column($entry->contents, 'id'));
        $this->assertSame(ActivityEntry::MAX_CONTENTS + 1, $entry->count_additions);
        $this->assertSame(1, $entry->countOtherContents());
    }

    public function testListDaysByTeamReturnsWholeDaysAndTheDateOfTheNextBatch(): void
    {
        $link = LinkFactory::create([
            'owner_id' => $this->team->owner()->id,
        ]);
        foreach (range(1, ActivityEntry::BATCH_SIZE - 1) as $number) {
            NoteFactory::create([
                'link_id' => $link->id,
                'user_id' => $this->member->id,
                'created_at' => new \DateTimeImmutable('2026-11-10 10:00'),
            ]);
        }
        CollectionFactory::create([
            'owner_id' => $this->team->owner()->id,
            'user_id' => $this->member->id,
            'created_at' => new \DateTimeImmutable('2026-11-09 10:00'),
        ]);
        CollectionFactory::create([
            'owner_id' => $this->team->owner()->id,
            'user_id' => $this->member->id,
            'created_at' => new \DateTimeImmutable('2026-11-09 11:00'),
        ]);

        [$entries_by_days, $next_before] = ActivityEntry::listDaysByTeam($this->team);

        $this->assertSame(['2026-11-10', '2026-11-09'], array_keys($entries_by_days));
        $this->assertSame(2, count($entries_by_days['2026-11-09']));
        $this->assertSame('2026-11-09', $next_before?->format('Y-m-d'));
    }

    public function testListDaysByTeamReturnsOnlyTheDaysBeforeTheGivenDate(): void
    {
        CollectionFactory::create([
            'owner_id' => $this->team->owner()->id,
            'user_id' => $this->member->id,
            'created_at' => new \DateTimeImmutable('2026-11-09 00:00'),
        ]);
        CollectionFactory::create([
            'owner_id' => $this->team->owner()->id,
            'user_id' => $this->member->id,
            'created_at' => new \DateTimeImmutable('2026-11-08 23:59'),
        ]);

        [$entries_by_days, $next_before] = ActivityEntry::listDaysByTeam(
            $this->team,
            new \DateTimeImmutable('2026-11-09'),
        );

        $this->assertSame(['2026-11-08', '2026-11-01'], array_keys($entries_by_days));
        $this->assertNull($next_before);
    }

    public function testListDaysByTeamReturnsNothingIfThereIsNoActivityBeforeTheGivenDate(): void
    {
        [$entries_by_days, $next_before] = ActivityEntry::listDaysByTeam(
            $this->team,
            new \DateTimeImmutable('2026-11-01'),
        );

        $this->assertSame([], $entries_by_days);
        $this->assertNull($next_before);
    }
}
