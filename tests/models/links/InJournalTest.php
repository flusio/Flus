<?php

namespace App\models\links;

use App\models;
use tests\factories\CollectionFactory;
use tests\factories\CollectionShareFactory;
use tests\factories\FeedFactory;
use tests\factories\FeedLinkFactory;
use tests\factories\LinkFactory;
use tests\factories\UserFactory;

class InJournalTest extends \PHPUnit\Framework\TestCase
{
    use \Minz\Tests\ApplicationHelper;
    use \Minz\Tests\InitializerHelper;
    use \Minz\Tests\TimeHelper;
    use \tests\FakerHelper;

    private models\User $user;
    private models\User $other_user;

    #[\PHPUnit\Framework\Attributes\Before]
    public function setUsers(): void
    {
        $this->user = UserFactory::create();
        $this->other_user = UserFactory::create();
    }

    public function testListCandidatesForJournalSelectsFromFollowed(): void
    {
        /** @var \DateTimeImmutable */
        $now = $this->fake('dateTime');
        $this->freeze($now);
        $published_at1 = \Minz\Time::ago(3, 'days');
        $published_at2 = \Minz\Time::ago(1, 'days');
        $link1 = LinkFactory::create([
            'url' => 'https://example.com/1',
            'owner_id' => $this->other_user->owner()->id,
            'is_hidden' => false,
        ]);
        $link2 = LinkFactory::create([
            'url' => 'https://example.com/2',
            'owner_id' => $this->other_user->owner()->id,
            'is_hidden' => false,
        ]);
        $collection = CollectionFactory::create([
            'owner_id' => $this->other_user->owner()->id,
            'is_public' => true,
        ]);
        $collection->addLinks([$link1], by: $this->other_user, at: $published_at1);
        $collection->addLinks([$link2], by: $this->other_user, at: $published_at2);
        $this->user->follow($collection);

        $links = models\Link::listCandidatesForJournal($this->user->journal(), max: 50);

        $this->assertSame(2, count($links));
        $this->assertSame($link2->id, $links[0]->id);
        $this->assertSame($collection->id, $links[0]->source_id);
        $this->assertSame($link1->id, $links[1]->id);
        $this->assertSame($collection->id, $links[1]->source_id);
    }

    public function testListCandidatesForJournalSelectsHiddenLinkIfCollectionIsShared(): void
    {
        /** @var \DateTimeImmutable */
        $now = $this->fake('dateTime');
        $this->freeze($now);
        /** @var int */
        $days_ago = $this->fake('numberBetween', 0, 7);
        $published_at = \Minz\Time::ago($days_ago, 'days');
        $link = LinkFactory::create([
            'owner_id' => $this->other_user->owner()->id,
            'is_hidden' => true,
        ]);
        $collection = CollectionFactory::create([
            'owner_id' => $this->other_user->owner()->id,
            'is_public' => true,
        ]);
        $collection->addLinks([$link], by: $this->other_user, at: $published_at);
        $this->user->follow($collection);
        CollectionShareFactory::create([
            'user_id' => $this->user->id,
            'collection_id' => $collection->id,
        ]);

        $links = models\Link::listCandidatesForJournal($this->user->journal(), max: 50);

        $this->assertSame(1, count($links));
        $this->assertSame($link->id, $links[0]->id);
        $this->assertSame($collection->id, $links[0]->source_id);
    }

    public function testListCandidatesForJournalSelectsFromPrivateCollectionIfShared(): void
    {
        /** @var \DateTimeImmutable */
        $now = $this->fake('dateTime');
        $this->freeze($now);
        /** @var int */
        $days_ago = $this->fake('numberBetween', 0, 7);
        $published_at = \Minz\Time::ago($days_ago, 'days');
        $link = LinkFactory::create([
            'owner_id' => $this->other_user->owner()->id,
            'is_hidden' => false,
        ]);
        $collection = CollectionFactory::create([
            'owner_id' => $this->other_user->owner()->id,
            'is_public' => false,
        ]);
        $collection->addLinks([$link], by: $this->other_user, at: $published_at);
        $this->user->follow($collection);
        CollectionShareFactory::create([
            'user_id' => $this->user->id,
            'collection_id' => $collection->id,
        ]);

        $links = models\Link::listCandidatesForJournal($this->user->journal(), max: 50);

        $this->assertSame(1, count($links));
        $this->assertSame($link->id, $links[0]->id);
        $this->assertSame($collection->id, $links[0]->source_id);
    }

    public function testListCandidatesForJournalRespectsFromFollowedIfOldLinksButWithTimeFilterAll(): void
    {
        /** @var \DateTimeImmutable */
        $now = $this->fake('dateTime');
        $this->freeze($now);
        /** @var int */
        $days_ago = $this->fake('numberBetween', 8, 180);
        $published_at = \Minz\Time::ago($days_ago, 'days');
        // time_filter 'all' will search links until 7 days before the date
        // when the user started to follow the collection
        /** @var int */
        $delta_followed_days = $this->fake('numberBetween', 0, 7);
        $followed_at = \Minz\Time::ago($days_ago - $delta_followed_days, 'days');
        $link = LinkFactory::create([
            'owner_id' => $this->other_user->owner()->id,
            'is_hidden' => false,
        ]);
        $collection = CollectionFactory::create([
            'owner_id' => $this->other_user->owner()->id,
            'is_public' => true,
        ]);
        $collection->addLinks([$link], by: $this->other_user, at: $published_at);
        $follow = $this->user->follow($collection, time_filter: 'all');
        $follow->created_at = $followed_at;
        $follow->save();

        $links = models\Link::listCandidatesForJournal($this->user->journal(), max: 50);

        $this->assertSame(1, count($links));
        $this->assertSame($link->id, $links[0]->id);
        $this->assertSame($collection->id, $links[0]->source_id);
    }

    public function testListCandidatesForJournalConsidersLinksFromFeeds(): void
    {
        /** @var \DateTimeImmutable */
        $now = $this->fake('dateTime');
        $this->freeze($now);
        $published_at1 = \Minz\Time::ago(3, 'days');
        $published_at2 = \Minz\Time::ago(1, 'days');
        $link1 = FeedLinkFactory::create([
            'url' => 'https://example.com/1',
        ]);
        $link2 = FeedLinkFactory::create([
            'url' => 'https://example.com/2',
        ]);
        $feed = FeedFactory::create([
            'is_public' => true,
        ]);
        $feed->addLinks([$link1], by: null, at: $published_at1);
        $feed->addLinks([$link2], by: null, at: $published_at2);
        $this->user->follow($feed);

        $links = models\Link::listCandidatesForJournal($this->user->journal(), max: 50);

        $this->assertSame(2, count($links));
        $this->assertSame($link2->id, $links[0]->id);
        $this->assertSame($feed->id, $links[0]->source_id);
        $this->assertSame($link1->id, $links[1]->id);
        $this->assertSame($feed->id, $links[1]->source_id);
    }

    public function testListCandidatesForJournalDoesNotPickFromFollowedIfTooOld(): void
    {
        /** @var \DateTimeImmutable */
        $now = $this->fake('dateTime');
        $this->freeze($now);
        /** @var int */
        $days_ago = $this->fake('numberBetween', 8, 180);
        $published_at = \Minz\Time::ago($days_ago, 'days');
        $link = LinkFactory::create([
            'owner_id' => $this->other_user->owner()->id,
            'is_hidden' => false,
        ]);
        $collection = CollectionFactory::create([
            'owner_id' => $this->other_user->owner()->id,
            'is_public' => true,
        ]);
        $collection->addLinks([$link], by: $this->other_user, at: $published_at);
        $this->user->follow($collection);

        $links = models\Link::listCandidatesForJournal($this->user->journal(), max: 50);

        $this->assertSame(0, count($links));
    }

    public function testListCandidatesForJournalDoesNotSelectFromFollowedIfTooOldWithTimeFilterStrict(): void
    {
        /** @var \DateTimeImmutable */
        $now = $this->fake('dateTime');
        $this->freeze($now);
        /** @var int */
        $hours_ago = $this->fake('numberBetween', 25, 72);
        $published_at = \Minz\Time::ago($hours_ago, 'hours');
        $link = LinkFactory::create([
            'owner_id' => $this->other_user->owner()->id,
            'is_hidden' => false,
        ]);
        $collection = CollectionFactory::create([
            'owner_id' => $this->other_user->owner()->id,
            'is_public' => true,
        ]);
        $collection->addLinks([$link], by: $this->other_user, at: $published_at);
        $this->user->follow($collection, time_filter: 'strict');

        $links = models\Link::listCandidatesForJournal($this->user->journal(), max: 50);

        $this->assertSame(0, count($links));
    }

    public function testListCandidatesForJournalDoesNotSelectFromFollowedIfTimeFilterNone(): void
    {
        /** @var \DateTimeImmutable */
        $now = $this->fake('dateTime');
        $this->freeze($now);
        // The link is recent enough to be selected with any other time filter.
        $published_at = \Minz\Time::ago(1, 'hour');
        $link = LinkFactory::create([
            'owner_id' => $this->other_user->owner()->id,
            'is_hidden' => false,
        ]);
        $collection = CollectionFactory::create([
            'owner_id' => $this->other_user->owner()->id,
            'is_public' => true,
        ]);
        $collection->addLinks([$link], by: $this->other_user, at: $published_at);
        $this->user->follow($collection, time_filter: 'none');

        $links = models\Link::listCandidatesForJournal($this->user->journal(), max: 50);

        $this->assertSame(0, count($links));
    }

    public function testListCandidatesForJournalDoesNotSelectFromFollowedIfLinkIsHidden(): void
    {
        /** @var \DateTimeImmutable */
        $now = $this->fake('dateTime');
        $this->freeze($now);
        /** @var int */
        $days_ago = $this->fake('numberBetween', 0, 7);
        $published_at = \Minz\Time::ago($days_ago, 'days');
        $link = LinkFactory::create([
            'owner_id' => $this->other_user->owner()->id,
            'is_hidden' => true,
        ]);
        $collection = CollectionFactory::create([
            'owner_id' => $this->other_user->owner()->id,
            'is_public' => true,
        ]);
        $collection->addLinks([$link], by: $this->other_user, at: $published_at);
        $this->user->follow($collection);

        $links = models\Link::listCandidatesForJournal($this->user->journal(), max: 50);

        $this->assertSame(0, count($links));
    }

    public function testListCandidatesForJournalDoesNotSelectFromFollowedIfCollectionIsPrivate(): void
    {
        /** @var \DateTimeImmutable */
        $now = $this->fake('dateTime');
        $this->freeze($now);
        /** @var int */
        $days_ago = $this->fake('numberBetween', 0, 7);
        $published_at = \Minz\Time::ago($days_ago, 'days');
        $link = LinkFactory::create([
            'owner_id' => $this->other_user->owner()->id,
            'is_hidden' => false,
        ]);
        $collection = CollectionFactory::create([
            'owner_id' => $this->other_user->owner()->id,
            'is_public' => false,
        ]);
        $collection->addLinks([$link], by: $this->other_user, at: $published_at);
        $this->user->follow($collection);

        $links = models\Link::listCandidatesForJournal($this->user->journal(), max: 50);

        $this->assertSame(0, count($links));
    }

    public function testListCandidatesForJournalDoesNotSelectFromFollowedIfUrlIsToReadLater(): void
    {
        /** @var \DateTimeImmutable */
        $now = $this->fake('dateTime');
        $this->freeze($now);
        /** @var int */
        $days_ago = $this->fake('numberBetween', 0, 7);
        $published_at = \Minz\Time::ago($days_ago, 'days');
        /** @var string */
        $url = $this->fake('url');
        $link = LinkFactory::create([
            'owner_id' => $this->other_user->owner()->id,
            'url' => $url,
            'is_hidden' => false,
        ]);
        $collection = CollectionFactory::create([
            'owner_id' => $this->other_user->owner()->id,
            'is_public' => true,
        ]);
        $collection->addLinks([$link], by: $this->other_user, at: $published_at);
        // This is only required while "read later" is handled via collections.
        $owned_link = $this->user->obtainLink($link);
        $owned_link->save();
        $this->user->markAsReadLater($owned_link);
        $this->user->follow($collection);

        $links = models\Link::listCandidatesForJournal($this->user->journal(), max: 50);

        $this->assertSame(0, count($links));
    }

    public function testListCandidatesForJournalDoesNotSelectFromFollowedIfUrlIsRead(): void
    {
        /** @var \DateTimeImmutable */
        $now = $this->fake('dateTime');
        $this->freeze($now);
        /** @var int */
        $days_ago = $this->fake('numberBetween', 0, 7);
        $published_at = \Minz\Time::ago($days_ago, 'days');
        /** @var string */
        $url = $this->fake('url');
        $link = LinkFactory::create([
            'owner_id' => $this->other_user->owner()->id,
            'url' => $url,
            'is_hidden' => false,
        ]);
        $collection = CollectionFactory::create([
            'owner_id' => $this->other_user->owner()->id,
            'is_public' => true,
        ]);
        $collection->addLinks([$link], by: $this->other_user, at: $published_at);
        // This is only required while "read later" is handled via collections.
        $owned_link = $this->user->obtainLink($link);
        $owned_link->save();
        $this->user->markAsRead($owned_link);
        $this->user->follow($collection);

        $links = models\Link::listCandidatesForJournal($this->user->journal(), max: 50);

        $this->assertSame(0, count($links));
    }

    public function testListCandidatesForJournalDoesNotSelectFromFollowedIfUrlIsDismissed(): void
    {
        /** @var \DateTimeImmutable */
        $now = $this->fake('dateTime');
        $this->freeze($now);
        /** @var int */
        $days_ago = $this->fake('numberBetween', 0, 7);
        $published_at = \Minz\Time::ago($days_ago, 'days');
        /** @var string */
        $url = $this->fake('url');
        $link = LinkFactory::create([
            'owner_id' => $this->other_user->owner()->id,
            'url' => $url,
            'is_hidden' => false,
        ]);
        $collection = CollectionFactory::create([
            'owner_id' => $this->other_user->owner()->id,
            'is_public' => true,
        ]);
        $collection->addLinks([$link], by: $this->other_user, at: $published_at);
        // This is only required while "read later" is handled via collections.
        $owned_link = $this->user->obtainLink($link);
        $owned_link->save();
        $this->user->markAsDismissed($owned_link);
        $this->user->follow($collection);

        $links = models\Link::listCandidatesForJournal($this->user->journal(), max: 50);

        $this->assertSame(0, count($links));
    }

    public function testListCandidatesForJournalDoesNotSelectFromFollowedIfLinkIsOwned(): void
    {
        // This is a very particular use case where the user got write access
        // to a collection while he was following it (or followed it
        // afterwards). This link should not appear in the journal.
        // We don't create a CollectionShare because it doesn't matter whether
        // the permission still exists or not.
        /** @var \DateTimeImmutable */
        $now = $this->fake('dateTime');
        $this->freeze($now);
        /** @var int */
        $days_ago = $this->fake('numberBetween', 0, 7);
        $published_at = \Minz\Time::ago($days_ago, 'days');
        $link = LinkFactory::create([
            'owner_id' => $this->user->owner()->id,
            'is_hidden' => false,
        ]);
        $collection = CollectionFactory::create([
            'owner_id' => $this->other_user->owner()->id,
            'is_public' => true,
        ]);
        $collection->addLinks([$link], by: $this->user, at: $published_at);
        $this->user->follow($collection);

        $links = models\Link::listCandidatesForJournal($this->user->journal(), max: 50);

        $this->assertSame(0, count($links));
    }

    public function testAnyCandidateForJournalCanReturnTrue(): void
    {
        $published_at = \Minz\Time::ago(1, 'day');
        $link = LinkFactory::create([
            'owner_id' => $this->other_user->owner()->id,
            'is_hidden' => false,
        ]);
        $collection = CollectionFactory::create([
            'owner_id' => $this->other_user->owner()->id,
            'is_public' => true,
        ]);
        $collection->addLinks([$link], by: $this->other_user, at: $published_at);
        $this->user->follow($collection);

        $result = models\Link::anyCandidateForJournal($this->user->journal());

        $this->assertTrue($result);
    }

    public function testAnyCandidateForJournalCanReturnFalse(): void
    {
        $published_at = \Minz\Time::ago(1, 'day');
        $link = LinkFactory::create([
            'owner_id' => $this->other_user->owner()->id,
            'is_hidden' => true, // Note the link is hidden
        ]);
        $collection = CollectionFactory::create([
            'owner_id' => $this->other_user->owner()->id,
            'is_public' => true,
        ]);
        $collection->addLinks([$link], by: $this->other_user, at: $published_at);
        $this->user->follow($collection);

        $result = models\Link::anyCandidateForJournal($this->user->journal());

        $this->assertFalse($result);
    }

    public function testAnyCandidateForJournalCanReturnFalseIfTimeFilterNone(): void
    {
        $published_at = \Minz\Time::ago(1, 'day');
        $link = LinkFactory::create([
            'owner_id' => $this->other_user->owner()->id,
            'is_hidden' => false,
        ]);
        $collection = CollectionFactory::create([
            'owner_id' => $this->other_user->owner()->id,
            'is_public' => true,
        ]);
        $collection->addLinks([$link], by: $this->other_user, at: $published_at);
        $this->user->follow($collection, time_filter: 'none');

        $result = models\Link::anyCandidateForJournal($this->user->journal());

        $this->assertFalse($result);
    }

    public function testAnyFromFollowedFeedsCanReturnTrue(): void
    {
        $published_at = \Minz\Time::ago(1, 'day');
        $link = FeedLinkFactory::create();
        $feed = FeedFactory::create([
            'is_public' => true,
        ]);
        $feed->addLinks([$link], by: null, at: $published_at);
        $this->user->follow($feed);

        $result = models\Link::anyCandidateForJournal($this->user->journal());

        $this->assertTrue($result);
    }

    public function testAnyFromFollowedFeedsCanReturnFalse(): void
    {
        $published_at = \Minz\Time::ago(1, 'day');
        $link = FeedLinkFactory::create([
            'is_hidden' => true,
        ]);
        $feed = FeedFactory::create([
            'is_public' => true,
        ]);
        $feed->addLinks([$link], by: null, at: $published_at);
        $this->user->follow($feed);

        $result = models\Link::anyCandidateForJournal($this->user->journal());

        $this->assertFalse($result);
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('candidatePublicationDates')]
    public function testAnyCandidateForJournalMustBeNewerThanLatestEntry(int $days, bool $expected): void
    {
        $this->freeze(\Minz\Time::now());
        $journal = $this->user->journal();
        $current = LinkFactory::create(['owner_id' => $this->user->owner()->id]);
        $journal->addLinks([$current], by: $this->user, at: \Minz\Time::ago(2, 'days'));
        $older = LinkFactory::create(['owner_id' => $this->user->owner()->id]);
        $journal->addLinks([$older], by: $this->user, at: \Minz\Time::ago(4, 'days'));
        $collection = CollectionFactory::create([
            'owner_id' => $this->other_user->owner()->id,
            'is_public' => true,
        ]);
        $link = LinkFactory::create([
            'owner_id' => $this->other_user->owner()->id,
            'is_hidden' => false,
        ]);
        $collection->addLinks([$link], by: $this->other_user, at: \Minz\Time::ago($days, 'days'));
        $this->user->follow($collection);

        $this->assertSame($expected, models\Link::anyCandidateForJournal($journal));
    }

    /**
     * @return array<string, array{int, bool}>
     */
    public static function candidatePublicationDates(): array
    {
        return [
            'newer' => [1, true],
            'same date' => [2, false],
            'older than latest, newer than oldest' => [3, false],
        ];
    }

    public function testAnyCandidateForJournalIgnoresCurrentEntries(): void
    {
        $collection = CollectionFactory::create([
            'owner_id' => $this->other_user->owner()->id,
            'is_public' => true,
        ]);
        $link = LinkFactory::create([
            'owner_id' => $this->other_user->owner()->id,
            'is_hidden' => false,
        ]);
        $collection->addLinks([$link], by: $this->other_user, at: \Minz\Time::ago(1, 'day'));
        $this->user->follow($collection);
        $journal = $this->user->journal();
        $journal->fill(max: 50);

        $this->assertFalse(models\Link::anyCandidateForJournal($journal));
    }

    public function testAnyCandidateForJournalIgnoresNewerReadLinks(): void
    {
        $collection = CollectionFactory::create([
            'owner_id' => $this->other_user->owner()->id,
            'is_public' => true,
        ]);
        $link = LinkFactory::create([
            'owner_id' => $this->other_user->owner()->id,
            'is_hidden' => false,
        ]);
        $collection->addLinks([$link], by: $this->other_user, at: \Minz\Time::ago(1, 'day'));
        $this->user->follow($collection);
        models\UrlStatus::markAsRead($this->user, $link);
        $journal = $this->user->journal();
        $current = LinkFactory::create(['owner_id' => $this->user->owner()->id]);
        $journal->addLinks([$current], by: $this->user, at: \Minz\Time::ago(2, 'days'));

        $this->assertFalse(models\Link::anyCandidateForJournal($journal));
    }
}
