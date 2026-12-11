<?php

namespace App\models\link_lists;

use App\models;
use tests\factories\CollectionFactory;
use tests\factories\LinkFactory;
use tests\factories\UserFactory;

class PublishingTest extends \PHPUnit\Framework\TestCase
{
    use \Minz\Tests\InitializerHelper;

    public function testSyncPublicationFrequencyPerYear(): void
    {
        $collection = CollectionFactory::create();
        $link = LinkFactory::create([
            'owner_id' => $collection->owner_id,
        ]);
        $collection->addLinks([$link], by: $collection->user(), at: \Minz\Time::ago(11, 'months'));

        $collection->syncPublicationFrequencyPerYear();

        $this->assertSame(1, $collection->publication_frequency_per_year);
    }

    public function testSyncPublicationFrequencyPerYearWithSeveralPublicationsOverTheYear(): void
    {
        $collection = CollectionFactory::create();
        $link_1 = LinkFactory::create([
            'owner_id' => $collection->owner_id,
        ]);
        $link_2 = LinkFactory::create([
            'owner_id' => $collection->owner_id,
        ]);
        $link_3 = LinkFactory::create([
            'owner_id' => $collection->owner_id,
        ]);
        $link_4 = LinkFactory::create([
            'owner_id' => $collection->owner_id,
        ]);
        $link_5 = LinkFactory::create([
            'owner_id' => $collection->owner_id,
        ]);
        $link_6 = LinkFactory::create([
            'owner_id' => $collection->owner_id,
        ]);
        $collection->addLinks([$link_1], by: $collection->user(), at: \Minz\Time::ago(1, 'month'));
        $collection->addLinks([$link_2], by: $collection->user(), at: \Minz\Time::ago(2, 'months'));
        $collection->addLinks([$link_3], by: $collection->user(), at: \Minz\Time::ago(3, 'months'));
        $collection->addLinks([$link_4], by: $collection->user(), at: \Minz\Time::ago(4, 'months'));
        $collection->addLinks([$link_5], by: $collection->user(), at: \Minz\Time::ago(5, 'months'));
        $collection->addLinks([$link_6], by: $collection->user(), at: \Minz\Time::ago(6, 'months'));

        $collection->syncPublicationFrequencyPerYear();

        $this->assertSame(12, $collection->publication_frequency_per_year);
    }

    public function testSyncPublicationFrequencyPerYearWithOnePublicationRightNow(): void
    {
        $collection = CollectionFactory::create();
        $link = LinkFactory::create([
            'owner_id' => $collection->owner_id,
        ]);
        $collection->addLinks([$link], by: $collection->user(), at: \Minz\Time::now());

        $collection->syncPublicationFrequencyPerYear();

        $this->assertSame(365, $collection->publication_frequency_per_year);
    }

    public function testSyncPublicationFrequencyPerYearWithNoPublications(): void
    {
        $collection = CollectionFactory::create();

        $collection->syncPublicationFrequencyPerYear();

        $this->assertSame(0, $collection->publication_frequency_per_year);
    }

    public function testSyncPublicationFrequencyPerYearWithNoPublicationsOverTheYear(): void
    {
        $collection = CollectionFactory::create();
        $link = LinkFactory::create([
            'owner_id' => $collection->owner_id,
        ]);
        $collection->addLinks([$link], by: $collection->user(), at: \Minz\Time::ago(13, 'months'));

        $collection->syncPublicationFrequencyPerYear();

        $this->assertSame(0, $collection->publication_frequency_per_year);
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('suggestedTimeFiltersProvider')]
    public function testSuggestedTimeFilter(int $frequency_per_year, string $expected_time_filter): void
    {
        $collection = CollectionFactory::create([
            'publication_frequency_per_year' => $frequency_per_year,
        ]);

        $time_filter = $collection->suggestedTimeFilter();

        $this->assertSame($expected_time_filter, $time_filter);
    }

    /**
     * @return array<array{int, string}>
     */
    public static function suggestedTimeFiltersProvider(): array
    {
        return [
            // At least three links per day.
            [18250, 'none'],
            [1095, 'none'],
            // At least one link per day, but less than three.
            [1094, 'strict'],
            [365, 'strict'],
            // At least one link per week, but less than one per day.
            [364, 'normal'],
            [52, 'normal'],
            // Less than one link per week ("all" could theoretically be
            // suggested, but it would flood the journal too easily then).
            [51, 'normal'],
            [1, 'normal'],
            [0, 'normal'],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('publicationFrequencyGroupsProvider')]
    public function testPublicationFrequencyGroup(int $frequency_per_year, string $expected_group): void
    {
        $collection = CollectionFactory::create([
            'publication_frequency_per_year' => $frequency_per_year,
        ]);

        $group = $collection->publicationFrequencyGroup();

        $this->assertSame($expected_group, $group);
    }

    /**
     * @return array<array{int, string}>
     */
    public static function publicationFrequencyGroupsProvider(): array
    {
        return [
            [0, 'inactive'],
            [1, 'weekly'],
            [51, 'weekly'],
            [52, 'weekly'],
            [364, 'weekly'],
            [365, 'daily'],
            [1094, 'daily'],
            [1095, 'prolific'],
            [18250, 'prolific'],
        ];
    }
}
