<?php

namespace App\models\links;

use App\models;
use tests\factories\CollectionFactory;
use tests\factories\FeedFactory;
use tests\factories\LinkFactory;
use tests\factories\OrganisationFactory;
use tests\factories\UserFactory;

/**
 * The preloaded values are indistinguishable from the ones the per-link methods
 * would load by themselves: that is the point of the Preloader. So, to prove
 * that a value really comes from the memoizer cache, these tests delete the
 * data from the database after the preloading. A method that would still query
 * the database then returns nothing, and the test fails.
 */
class PreloaderTest extends \PHPUnit\Framework\TestCase
{
    use \Minz\Tests\InitializerHelper;

    public function testSourcesPreloadsTheSourceOfTheLinks(): void
    {
        $source = CollectionFactory::create();
        $link = LinkFactory::create([
            'source_id' => $source->id,
        ]);

        Preloader::for([$link])->sources();

        $source->remove();

        $this->assertSame($source->id, $link->source()?->id);
    }

    public function testSourcesPreloadsAFeedSource(): void
    {
        $source = FeedFactory::create();
        $link = LinkFactory::create([
            'source_id' => $source->id,
        ]);

        Preloader::for([$link])->sources();

        $source->remove();

        $this->assertSame($source->id, $link->source()?->id);
    }

    public function testSourcesPreloadsNullWhenTheLinkHasNoSource(): void
    {
        $link = LinkFactory::create([
            'source_id' => null,
        ]);

        Preloader::for([$link])->sources();

        $this->assertNull($link->source());
    }

    public function testSourcesPreloadsNullWhenTheSourceIsDeleted(): void
    {
        $source = CollectionFactory::create();
        $link = LinkFactory::create([
            'source_id' => $source->id,
        ]);
        // Here the source is deleted *before* the preloading: the link keeps
        // its id in memory, while the column is set to null in database.
        $source->remove();

        Preloader::for([$link])->sources();

        $this->assertNull($link->source());
    }

    public function testSourcesSharesTheSourceBetweenTheLinks(): void
    {
        $source = CollectionFactory::create();
        $link_1 = LinkFactory::create([
            'source_id' => $source->id,
        ]);
        $link_2 = LinkFactory::create([
            'source_id' => $source->id,
        ]);

        Preloader::for([$link_1, $link_2])->sources();

        // Without the preloading, each link would load its own instance.
        $this->assertSame($link_1->source(), $link_2->source());
    }

    public function testCollectionsForPreloadsTheCollectionsOfTheLinks(): void
    {
        $user = UserFactory::create();
        $collection_1 = CollectionFactory::create([
            'owner_id' => $user->owner()->id,
        ]);
        $collection_2 = CollectionFactory::create([
            'owner_id' => $user->owner()->id,
        ]);
        // Only the "collection" type is preloaded, as collectionsFor() does.
        $feed = FeedFactory::create();
        $link_in_two_collections = LinkFactory::create(['owner_id' => $user->owner()->id]);
        $link_in_no_collection = LinkFactory::create(['owner_id' => $user->owner()->id]);
        $link_in_two_collections->addCollections([$collection_1, $collection_2], by: $user);
        $feed->addLinks([$link_in_two_collections], by: null);

        Preloader::for([$link_in_two_collections, $link_in_no_collection])->collectionsFor($user);

        $collection_1->remove();
        $collection_2->remove();
        $feed->remove();

        $expected_ids = [$collection_1->id, $collection_2->id];
        sort($expected_ids);
        $this->assertSame($expected_ids, $this->sortedCollectionIds($link_in_two_collections, $user));
        $this->assertSame([], $link_in_no_collection->collectionsFor($user));
    }

    public function testCollectionsForSharesTheCollectionsBetweenTheLinks(): void
    {
        $user = UserFactory::create();
        $collection = CollectionFactory::create([
            'owner_id' => $user->owner()->id,
        ]);
        $link_1 = LinkFactory::create(['owner_id' => $user->owner()->id]);
        $link_2 = LinkFactory::create(['owner_id' => $user->owner()->id]);
        $link_1->addCollection($collection, by: $user);
        $link_2->addCollection($collection, by: $user);

        Preloader::for([$link_1, $link_2])->collectionsFor($user);

        // Without the preloading, each link would load its own instance.
        $this->assertSame($link_1->collectionsFor($user)[0], $link_2->collectionsFor($user)[0]);
    }

    public function testUrlStatusesForPreloadsTheStatusesOfTheUser(): void
    {
        $user = UserFactory::create();
        $read_link = LinkFactory::create([
            'url' => 'https://example.com/1',
            'owner_id' => $user->owner()->id,
        ]);
        $read_later_link = LinkFactory::create([
            'url' => 'https://example.com/2',
            'owner_id' => $user->owner()->id,
        ]);
        $dismissed_link = LinkFactory::create([
            'url' => 'https://example.com/3',
            'owner_id' => $user->owner()->id,
        ]);
        $unknown_link = LinkFactory::create([
            'url' => 'https://example.com/4',
            'owner_id' => $user->owner()->id,
        ]);
        $user->markAsRead($read_link);
        $user->markAsReadLater($read_later_link);
        $user->markAsDismissed($dismissed_link);

        $links = [$read_link, $read_later_link, $dismissed_link, $unknown_link];
        // The statuses must be read from a user that never looked at them, so
        // that the preloaded values are the ones under test.
        $context_user = $user->reload();
        Preloader::for($links)->urlStatusesFor($context_user);

        models\UrlStatus::deleteBy(['user_id' => $user->id]);

        $this->assertTrue($context_user->hasRead($read_link));
        $this->assertTrue($context_user->hasReadLater($read_later_link));
        $this->assertTrue($context_user->hasDismissed($dismissed_link));
        $this->assertFalse($context_user->hasRead($unknown_link));
        $this->assertFalse($context_user->hasReadLater($unknown_link));
        $this->assertFalse($context_user->hasDismissed($unknown_link));
    }

    public function testUrlStatusesForIgnoresTheStatusesOfOtherUsers(): void
    {
        $user = UserFactory::create();
        $other_user = UserFactory::create();
        $other_link = LinkFactory::create(['owner_id' => $other_user->owner()->id]);
        $other_user->markAsRead($other_link);
        // The link of the user has the same URL as the one read by the other.
        $link = LinkFactory::create([
            'owner_id' => $user->owner()->id,
            'url' => $other_link->url,
        ]);

        Preloader::for([$link])->urlStatusesFor($user);

        $this->assertFalse($user->hasRead($link));
    }

    public function testNumberCollectionsForPreloadsTheNumbersForUser(): void
    {
        $user = UserFactory::create();
        $collection_1 = CollectionFactory::create([
            'owner_id' => $user->owner()->id,
        ]);
        $collection_2 = CollectionFactory::create([
            'owner_id' => $user->owner()->id,
        ]);
        $link_in_two_collections = LinkFactory::create([
            'url' => 'https://example.com/1',
            'owner_id' => $user->owner()->id,
        ]);
        $link_in_one_collection = LinkFactory::create([
            'url' => 'https://example.com/2',
            'owner_id' => $user->owner()->id,
        ]);
        $link_in_no_collection = LinkFactory::create([
            'url' => 'https://example.com/3',
            'owner_id' => $user->owner()->id,
        ]);
        $link_in_two_collections->addCollections([$collection_1, $collection_2], by: $user);
        $link_in_one_collection->addCollection($collection_1, by: $user);

        $links = [$link_in_two_collections, $link_in_one_collection, $link_in_no_collection];
        Preloader::for($links)->numberCollectionsFor($user);

        $collection_1->remove();
        $collection_2->remove();

        $this->assertSame(2, $link_in_two_collections->numberCollectionsForUser($user));
        $this->assertSame(1, $link_in_one_collection->numberCollectionsForUser($user));
        $this->assertSame(0, $link_in_no_collection->numberCollectionsForUser($user));
    }

    public function testNumberCollectionsForAddsUpTheCollectionsOfOrganisations(): void
    {
        $url = 'https://example.org/report';
        $user = UserFactory::create();
        $member = UserFactory::create();
        $organisation = OrganisationFactory::create();
        $organisation->addMember($user, 'member', 'support');
        $team_owner = $organisation->defaultTeam()->owner();
        $other_organisation = OrganisationFactory::create();
        $other_organisation->addMember($member, 'member', 'support');
        $other_team_owner = $other_organisation->defaultTeam()->owner();
        $link = LinkFactory::create([
            'url' => $url,
            'owner_id' => $user->owner()->id,
        ]);
        $team_link = LinkFactory::create([
            'url' => $url,
            'owner_id' => $team_owner->id,
        ]);
        $other_team_link = LinkFactory::create([
            'url' => $url,
            'owner_id' => $other_team_owner->id,
        ]);
        $collection = CollectionFactory::create([
            'owner_id' => $user->owner()->id,
        ]);
        $team_collection_1 = CollectionFactory::create([
            'owner_id' => $team_owner->id,
        ]);
        $team_collection_2 = CollectionFactory::create([
            'owner_id' => $team_owner->id,
        ]);
        $other_team_collection = CollectionFactory::create([
            'owner_id' => $other_team_owner->id,
        ]);
        $link->addCollection($collection, by: $user);
        $team_link->addCollections([$team_collection_1, $team_collection_2], by: $user);
        // The user is not a member of this organisation
        $other_team_link->addCollection($other_team_collection, by: $member);

        Preloader::for([$link])->numberCollectionsFor($user);

        $this->assertSame(3, $link->numberCollectionsForUser($user));
    }

    public function testNumberCollectionsForIgnoresTheCollectionsOfOtherUsers(): void
    {
        $user = UserFactory::create();
        $other_user = UserFactory::create();
        $other_collection = CollectionFactory::create([
            'owner_id' => $other_user->owner()->id,
        ]);
        $other_link = LinkFactory::create([
            'owner_id' => $other_user->owner()->id,
        ]);
        $other_link->addCollection($other_collection, by: $other_user);
        // The link of the user has the same URL, but is not in any collection.
        // url_hash is a generated column, so it is derived from the URL.
        $link = LinkFactory::create([
            'owner_id' => $user->owner()->id,
            'url' => $other_link->url,
        ]);

        Preloader::for([$link])->numberCollectionsFor($user);

        $this->assertSame(0, $link->numberCollectionsForUser($user));
    }

    public function testNumberNotesPreloadsTheNumbersOfNotes(): void
    {
        $user = UserFactory::create();
        $link_with_two_notes = LinkFactory::create(['owner_id' => $user->owner()->id]);
        $link_with_one_note = LinkFactory::create(['owner_id' => $user->owner()->id]);
        $link_without_note = LinkFactory::create(['owner_id' => $user->owner()->id]);
        $link_with_two_notes->addNote(new models\Note($user, 'First note'));
        $link_with_two_notes->addNote(new models\Note($user, 'Second note'));
        $link_with_one_note->addNote(new models\Note($user, 'A note'));

        $links = [$link_with_two_notes, $link_with_one_note, $link_without_note];
        Preloader::for($links)->numberNotes();

        models\Note::deleteBy(['user_id' => $user->id]);

        $this->assertSame(2, $link_with_two_notes->numberNotes());
        $this->assertSame(1, $link_with_one_note->numberNotes());
        $this->assertSame(0, $link_without_note->numberNotes());
    }

    public function testPreloadingAcceptsAnEmptyListOfLinks(): void
    {
        $user = UserFactory::create();

        $preloader = Preloader::for([])
            ->sources()
            ->collectionsFor($user)
            ->urlStatusesFor($user)
            ->numberCollectionsFor($user)
            ->numberNotes();

        $this->assertInstanceOf(Preloader::class, $preloader);
    }

    public function testPreloadingAcceptsANullUser(): void
    {
        $link = LinkFactory::create();

        $preloader = Preloader::for([$link])
            ->collectionsFor(null)
            ->urlStatusesFor(null)
            ->numberCollectionsFor(null);

        $this->assertInstanceOf(Preloader::class, $preloader);
    }

    /**
     * @return string[]
     */
    private function sortedCollectionIds(models\Link $link, models\User $user): array
    {
        $collection_ids = array_column($link->collectionsFor($user), 'id');
        sort($collection_ids);
        return $collection_ids;
    }
}
