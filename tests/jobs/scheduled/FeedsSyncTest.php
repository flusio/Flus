<?php

namespace App\jobs\scheduled;

use App\http;
use App\models;
use Minz\Database;
use tests\factories\FeedFactory;
use tests\factories\FeedLinkFactory;
use tests\factories\FetchLogFactory;
use tests\factories\UserFactory;

class FeedsSyncTest extends \PHPUnit\Framework\TestCase
{
    use \Minz\Tests\InitializerHelper;
    use \Minz\Tests\TimeHelper;
    use \tests\FakerHelper;
    use \tests\FilesystemHelper;
    use \tests\HttpHelper;

    public function testQueue(): void
    {
        $feeds_sync_job = new FeedsSync();

        $this->assertSame('fetchers', $feeds_sync_job->queue);
    }

    public function testSchedule(): void
    {
        /** @var \DateTimeImmutable */
        $now = $this->fake('dateTime');
        $this->freeze($now);

        $feeds_sync_job = new FeedsSync();

        $this->assertSame('+15 seconds', $feeds_sync_job->frequency);
    }

    public function testInstallWithJobsToCreate(): void
    {
        \App\Configuration::$application['job_feeds_sync_count'] = 2;
        \App\Configuration::$jobs_adapter = 'database';

        $this->assertSame(0, \Minz\Job::count());

        FeedsSync::install();

        \App\Configuration::$application['job_feeds_sync_count'] = 1;
        \App\Configuration::$jobs_adapter = 'test';

        $this->assertSame(2, \Minz\Job::count());
    }

    public function testInstallWithJobsToDelete(): void
    {
        \App\Configuration::$jobs_adapter = 'database';
        $feeds_sync_job = new FeedsSync();
        $feeds_sync_job->performAsap();
        $feeds_sync_job = new FeedsSync();
        $feeds_sync_job->performAsap();

        $this->assertSame(2, \Minz\Job::count());

        FeedsSync::install();

        \App\Configuration::$jobs_adapter = 'test';

        $this->assertSame(1, \Minz\Job::count());
    }

    public function testPerform(): void
    {
        $this->freeze();

        /** @var string */
        $old_name = $this->fake('sentence');
        $url = 'https://flus.fr/carnet/';
        $card_url = 'https://flus.fr/carnet/card.png';
        $feed_url = 'https://flus.fr/carnet/feeds/all.atom.xml';
        $this->mockHttpWithFixture($url, 'responses/flus.fr_carnet_index.html');
        $this->mockHttpWithFile($card_url, 'public/static/og-card.png');
        $this->mockHttpWithFixture($feed_url, 'responses/flus.fr_carnet_feeds_all.atom.xml');
        $feed = FeedFactory::create([
            'name' => $old_name,
            'feed_url' => $feed_url,
            'feed_fetched_next_at' => \Minz\Time::now(),
        ]);
        $user = UserFactory::create([
            'validated_at' => \Minz\Time::now(),
        ]);
        $user->follow($feed);
        $feeds_sync_job = new FeedsSync();

        $this->assertSame(0, http\FetchLog::count());

        $feeds_sync_job->perform();

        $feed = $feed->reload();
        $this->assertSame('Carnet de Flus', $feed->name);
        $this->assertSame('atom', $feed->feed_type);
        $this->assertGreaterThanOrEqual(
            \Minz\Time::fromNow(1, 'hour')->getTimestamp(),
            $feed->feed_fetched_next_at?->getTimestamp(),
        );
        $this->assertNotNull($feed->image_fetched_at);
        $this->assertNotEmpty($feed->image_filename);
        $this->assertNull($feed->locked_at);
        $links = $feed->links();
        $this->assertSame(3, count($links));
        $this->assertSame(models\SystemOwner::ID, $links[0]->owner_id);
        $this->assertSame(models\SystemOwner::ID, $links[1]->owner_id);
        $this->assertSame(models\SystemOwner::ID, $links[2]->owner_id);

        $this->assertSame(3, http\FetchLog::count());
        $fetch_log1 = http\FetchLog::take(0);
        $fetch_log2 = http\FetchLog::take(1);
        $fetch_log3 = http\FetchLog::take(2);
        $this->assertNotNull($fetch_log1);
        $this->assertNotNull($fetch_log2);
        $this->assertNotNull($fetch_log3);
        $this->assertSame($feed_url, $fetch_log1->url);
        $this->assertSame('flus.fr', $fetch_log1->host);
        $this->assertSame($url, $fetch_log2->url);
        $this->assertSame('flus.fr', $fetch_log2->host);
        $this->assertSame($card_url, $fetch_log3->url);
        $this->assertSame('flus.fr', $fetch_log3->host);
    }

    public function testPerformSavesResponseInCache(): void
    {
        /** @var string */
        $old_name = $this->fake('sentence');
        $feed_url = 'https://flus.fr/carnet/feeds/all.atom.xml';
        $this->mockHttpWithFixture($feed_url, 'responses/flus.fr_carnet_feeds_all.atom.xml');
        $feed = FeedFactory::create([
            'name' => $old_name,
            'feed_url' => $feed_url,
            'feed_fetched_next_at' => \Minz\Time::now(),
        ]);
        $user = UserFactory::create([
            'validated_at' => \Minz\Time::now(),
        ]);
        $user->follow($feed);
        $feeds_sync_job = new FeedsSync();

        $feeds_sync_job->perform();

        $this->assertTrue(self::$http_cache->hasItem($feed_url));
    }

    public function testPerformUsesCache(): void
    {
        $feed_url = 'https://flus.fr/carnet/feeds/all.atom.xml';
        /** @var string */
        $old_name = $this->fake('sentence');
        /** @var string */
        $expected_name = $this->fakeUnique('sentence');
        /** @var string */
        $expected_title = $this->fakeUnique('sentence');
        $feed = FeedFactory::create([
            'name' => $old_name,
            'feed_url' => $feed_url,
            'feed_fetched_next_at' => \Minz\Time::now(),
        ]);
        $user = UserFactory::create([
            'validated_at' => \Minz\Time::now(),
        ]);
        $user->follow($feed);
        $this->mockHttpWithFixture('https://flus.fr/carnet/', 'responses/flus.fr_carnet_index.html');
        $this->cacheHttpResponse($feed_url, <<<TEXT
            HTTP/2 200 OK
            Content-Type: application/xml

            <?xml version='1.0' encoding='UTF-8'?>
            <feed xmlns="http://www.w3.org/2005/Atom">
                <title>{$expected_name}</title>
                <link href="https://flus.fr/carnet/feeds/all.atom.xml" rel="self" type="application/atom+xml" />
                <link href="https://flus.fr/carnet/" rel="alternate" type="text/html" />
                <id>urn:uuid:4c04fe8e-c966-5b7e-af89-74d092a6ccb0</id>
                <updated>2021-03-30T11:26:00+02:00</updated>
                <entry>
                    <title>{$expected_title}</title>
                    <id>urn:uuid:027e66f5-8137-5040-919d-6377c478ae9d</id>
                    <author><name>Marien</name></author>
                    <link href="https://flus.fr/carnet/nouveautes-mars-2021.html" rel="alternate" type="text/html" />
                    <published>2021-03-30T11:26:00+02:00</published>
                    <updated>2021-03-30T11:26:00+02:00</updated>
                    <content type="html"></content>
                </entry>
            </feed>
            TEXT);
        $feeds_sync_job = new FeedsSync();

        $feeds_sync_job->perform();

        $feed = $feed->reload();
        $this->assertSame($expected_name, $feed->name);
        $link = $feed->links()[0];
        $this->assertSame($expected_title, $link->title);
    }

    public function testPerformSavesPublishedDate(): void
    {
        $feed_url = 'https://flus.fr/carnet/feeds/all.atom.xml';
        /** @var string */
        $old_name = $this->fakeUnique('sentence');
        $feed = FeedFactory::create([
            'name' => $old_name,
            'feed_url' => $feed_url,
            'feed_fetched_next_at' => \Minz\Time::now(),
        ]);
        $user = UserFactory::create([
            'validated_at' => \Minz\Time::now(),
        ]);
        $user->follow($feed);
        $this->mockHttpWithFixture('https://flus.fr/carnet/', 'responses/flus.fr_carnet_index.html');
        $this->cacheHttpResponse($feed_url, <<<TEXT
            HTTP/2 200 OK
            Content-Type: application/xml

            <?xml version='1.0' encoding='UTF-8'?>
            <feed xmlns="http://www.w3.org/2005/Atom">
                <title>Carnet de Flus</title>
                <link href="https://flus.fr/carnet/feeds/all.atom.xml" rel="self" type="application/atom+xml" />
                <link href="https://flus.fr/carnet/" rel="alternate" type="text/html" />
                <id>urn:uuid:4c04fe8e-c966-5b7e-af89-74d092a6ccb0</id>
                <updated>2021-03-30T11:26:00+02:00</updated>
                <entry>
                    <title>Les nouveautés de mars 2021</title>
                    <id>urn:uuid:027e66f5-8137-5040-919d-6377c478ae9d</id>
                    <author><name>Marien</name></author>
                    <link href="https://flus.fr/carnet/nouveautes-mars-2021.html" rel="alternate" type="text/html" />
                    <published>2021-03-30T11:26:00+02:00</published>
                    <updated>2021-03-30T11:26:00+02:00</updated>
                    <content type="html"></content>
                </entry>
            </feed>
            TEXT);
        $feeds_sync_job = new FeedsSync();

        $feeds_sync_job->perform();

        $link_to_list = models\LinkToList::take();
        $this->assertNotNull($link_to_list);
        $this->assertSame(1617096360, $link_to_list->created_at->getTimestamp());
    }

    public function testPerformIgnoresFeedNotYetToFetch(): void
    {
        $feed_url = 'https://flus.fr/carnet/feeds/all.atom.xml';
        /** @var string */
        $expected_name = $this->fake('sentence');
        $feed = FeedFactory::create([
            'name' => $expected_name,
            'feed_url' => $feed_url,
            'feed_fetched_next_at' => \Minz\Time::fromNow(5, 'minutes'),
        ]);
        $user = UserFactory::create([
            'validated_at' => \Minz\Time::now(),
        ]);
        $user->follow($feed);
        $feeds_sync_job = new FeedsSync();

        $feeds_sync_job->perform();

        $feed = $feed->reload();
        $this->assertSame($expected_name, $feed->name);
        $links_number = count($feed->links());
        $this->assertSame(0, $links_number);
    }

    public function testPerformIgnoresFeedThatDidNotChange(): void
    {
        $feed_url = 'https://flus.fr/carnet/feeds/all.atom.xml';
        /** @var string */
        $expected_name = $this->fakeUnique('sentence');
        // The trick of this test is to create the collection with the hash of
        // the feed that will be fetched. In real life, the hash of the
        // collection would be different. To do so, the feed can’t contain
        // random content (or we would have to calcule the feed hash, which is
        // a bit tedious here).
        $feed_hash = '38f9e30ef7c4b63def59105bc58d363b5147373beeffd9677a0f9e9d22edaebd';
        $feed = FeedFactory::create([
            'name' => $expected_name,
            'feed_url' => $feed_url,
            'feed_fetched_next_at' => \Minz\Time::now(),
            'feed_last_hash' => $feed_hash,
        ]);
        $user = UserFactory::create([
            'validated_at' => \Minz\Time::now(),
        ]);
        $user->follow($feed);
        $this->cacheHttpResponse($feed_url, <<<TEXT
            HTTP/2 200 OK
            Content-Type: application/xml

            <?xml version='1.0' encoding='UTF-8'?>
            <feed xmlns="http://www.w3.org/2005/Atom">
                <title>carnet de flus</title>
                <link href="https://flus.fr/carnet/feeds/all.atom.xml" rel="self" type="application/atom+xml" />
                <link href="https://flus.fr/carnet/" rel="alternate" type="text/html" />
                <id>urn:uuid:4c04fe8e-c966-5b7e-af89-74d092a6ccb0</id>
                <updated>2021-03-30T11:26:00+02:00</updated>
                <entry>
                    <title>Les nouveautés de mars 2021</title>
                    <id>urn:uuid:027e66f5-8137-5040-919d-6377c478ae9d</id>
                    <author><name>Marien</name></author>
                    <link href="https://flus.fr/carnet/nouveautes-mars-2021.html" rel="alternate" type="text/html" />
                    <published>2021-03-30T11:26:00+02:00</published>
                    <updated>2021-03-30T11:26:00+02:00</updated>
                    <content type="html"></content>
                </entry>
            </feed>
            TEXT);
        $feeds_sync_job = new FeedsSync();

        $feeds_sync_job->perform();

        $feed = $feed->reload();
        $this->assertSame($feed_hash, $feed->feed_last_hash);
        $this->assertSame($expected_name, $feed->name);
    }

    public function testPerformImportsEntriesAgainIfTheyCouldNotBeSaved(): void
    {
        $feed_url = 'https://flus.fr/carnet/feeds/all.atom.xml';
        $entry_url = 'https://flus.fr/carnet/nouveautes-mars-2021.html';
        $this->cacheHttpResponse($feed_url, <<<TEXT
            HTTP/2 200 OK
            Content-Type: application/xml

            <?xml version='1.0' encoding='UTF-8'?>
            <feed xmlns="http://www.w3.org/2005/Atom">
                <title>carnet de flus</title>
                <link href="https://flus.fr/carnet/" rel="alternate" type="text/html" />
                <id>urn:uuid:4c04fe8e-c966-5b7e-af89-74d092a6ccb0</id>
                <entry>
                    <title>Les nouveautés de mars 2021</title>
                    <id>urn:uuid:027e66f5-8137-5040-919d-6377c478ae9d</id>
                    <link href="{$entry_url}" rel="alternate" type="text/html" />
                    <published>2021-03-30T11:26:00+02:00</published>
                </entry>
            </feed>
            TEXT);
        $feeds_sync_job = new FeedsSync();
        // The test must run out of a transaction, as PostgreSQL refuses any
        // query after an error.
        $database = Database::get();
        $database->commit();

        try {
            $feed = FeedFactory::create([
                'feed_url' => $feed_url,
                'feed_fetched_next_at' => \Minz\Time::now(),
                'feed_last_hash' => null,
            ]);

            $database->exec('ALTER TABLE links ADD CONSTRAINT refuse_all CHECK (false)');
            $feeds_sync_job->perform();
            $database->exec('ALTER TABLE links DROP CONSTRAINT refuse_all');

            $this->assertSame(0, models\Link::count());

            models\Feed::update($feed->id, ['feed_fetched_next_at' => \Minz\Time::now()]);
            $feeds_sync_job->perform();

            $this->assertTrue(models\Link::existsBy(['url' => $entry_url]));
        } finally {
            $database->exec('ALTER TABLE links DROP CONSTRAINT IF EXISTS refuse_all');
            models\Link::deleteAll();
            models\Feed::deleteAll();
            models\User::deleteAll();
            http\FetchLog::deleteAll();
            $database->beginTransaction();
        }
    }

    public function testPerformDuplicatesLinkUrlIfNotInCollection(): void
    {
        $feed_url = 'https://flus.fr/carnet/feeds/all.atom.xml';
        $feed = FeedFactory::create([
            'feed_url' => $feed_url,
            'feed_fetched_next_at' => \Minz\Time::now(),
        ]);
        $user = UserFactory::create([
            'validated_at' => \Minz\Time::now(),
        ]);
        $user->follow($feed);
        $link_url = 'https://flus.fr/carnet/nouveautes-mars-2021.html';
        $link_entry_id = 'urn:uuid:027e66f5-8137-5040-919d-6377c478ae9d';
        $link_published = '2021-03-30T09:26:00+00:00';
        $original_link = FeedLinkFactory::create([
            'url' => $link_url,
            'feed_entry_id' => null,
            'created_at' => \Minz\Time::now(),
        ]);
        $this->mockHttpWithFixture('https://flus.fr/carnet/', 'responses/flus.fr_carnet_index.html');
        $this->cacheHttpResponse($feed_url, <<<TEXT
            HTTP/2 200 OK
            Content-Type: application/xml

            <?xml version='1.0' encoding='UTF-8'?>
            <feed xmlns="http://www.w3.org/2005/Atom">
                <title>carnet de flus</title>
                <link href="https://flus.fr/carnet/feeds/all.atom.xml" rel="self" type="application/atom+xml" />
                <link href="https://flus.fr/carnet/" rel="alternate" type="text/html" />
                <id>urn:uuid:4c04fe8e-c966-5b7e-af89-74d092a6ccb0</id>
                <updated>2021-03-30T11:26:00+02:00</updated>
                <entry>
                    <title>Les nouveautés de mars 2021</title>
                    <id>{$link_entry_id}</id>
                    <author><name>Marien</name></author>
                    <link href="{$link_url}" rel="alternate" type="text/html" />
                    <published>{$link_published}</published>
                    <updated>2021-03-30T11:26:00+02:00</updated>
                    <content type="html"></content>
                </entry>
            </feed>
            TEXT);
        $feeds_sync_job = new FeedsSync();

        $this->assertSame(1, models\Link::count());

        $feeds_sync_job->perform();

        $this->assertSame(2, models\Link::count());
        $link = models\Link::take(1);
        $this->assertNotNull($link);
        $this->assertNotSame($original_link->id, $link->id);
    }

    public function testPerformSkipsFetchIfReachedRateLimit(): void
    {
        /** @var \DateTimeImmutable */
        $now = $this->fake('dateTime');
        $this->freeze($now);
        $feed_url = 'https://flus.fr/carnet/feeds/all.atom.xml';
        $host = 'flus.fr';
        foreach (range(1, 25) as $i) {
            /** @var int */
            $seconds = $this->fake('numberBetween', 0, 60);
            $created_at = \Minz\Time::ago($seconds, 'seconds');
            FetchLogFactory::create([
                'created_at' => $created_at,
                'url' => $feed_url,
                'host' => $host,
            ]);
        }
        $feed = FeedFactory::create([
            'name' => $feed_url,
            'feed_url' => $feed_url,
            'feed_fetched_next_at' => \Minz\Time::now(),
            'feed_fetched_at' => null,
            'feed_fetched_code' => 0,
        ]);
        $user = UserFactory::create([
            'validated_at' => \Minz\Time::now(),
        ]);
        $user->follow($feed);
        $feeds_sync_job = new FeedsSync();

        $feeds_sync_job->perform();

        $feed = $feed->reload();
        $this->assertSame($feed_url, $feed->name);
        $this->assertSame(0, $feed->feed_fetched_code);
        $this->assertNull($feed->feed_fetched_at);
    }

    public function testPerformUsesIdAsLinkIfEntryHasNoLink(): void
    {
        $feed_url = 'https://flus.fr/carnet/feeds/all.atom.xml';
        $link_url = 'https://flus.fr/carnet/nouveautes-mars-2021.html';
        /** @var string */
        $old_name = $this->fakeUnique('sentence');
        $feed = FeedFactory::create([
            'name' => $old_name,
            'feed_url' => $feed_url,
            'feed_fetched_next_at' => \Minz\Time::now(),
        ]);
        $user = UserFactory::create([
            'validated_at' => \Minz\Time::now(),
        ]);
        $user->follow($feed);
        $this->mockHttpWithFixture('https://flus.fr/carnet/', 'responses/flus.fr_carnet_index.html');
        $this->cacheHttpResponse($feed_url, <<<TEXT
            HTTP/2 200 OK
            Content-Type: application/xml

            <?xml version='1.0' encoding='UTF-8'?>
            <feed xmlns="http://www.w3.org/2005/Atom">
                <title>carnet de flus</title>
                <link href="https://flus.fr/carnet/feeds/all.atom.xml" rel="self" type="application/atom+xml" />
                <link href="https://flus.fr/carnet/" rel="alternate" type="text/html" />
                <id>urn:uuid:4c04fe8e-c966-5b7e-af89-74d092a6ccb0</id>
                <updated>2021-03-30T11:26:00+02:00</updated>
                <entry>
                    <title>Les nouveautés de mars 2021</title>
                    <id>{$link_url}</id>
                    <author><name>Marien</name></author>
                    <published>2021-03-30T11:26:00+02:00</published>
                    <updated>2021-03-30T11:26:00+02:00</updated>
                    <content type="html"></content>
                </entry>
            </feed>
            TEXT);
        $feeds_sync_job = new FeedsSync();

        $feeds_sync_job->perform();

        $this->assertSame(1, models\Link::count());
        $link = models\Link::take();
        $this->assertNotNull($link);
        $this->assertSame($link_url, $link->url);
    }

    public function testPerformIgnoresEntriesWithNoLink(): void
    {
        $feed_url = 'https://flus.fr/carnet/feeds/all.atom.xml';
        /** @var string */
        $old_name = $this->fakeUnique('sentence');
        $feed = FeedFactory::create([
            'name' => $old_name,
            'feed_url' => $feed_url,
            'feed_fetched_next_at' => \Minz\Time::now(),
        ]);
        $user = UserFactory::create([
            'validated_at' => \Minz\Time::now(),
        ]);
        $user->follow($feed);
        $this->mockHttpWithFixture('https://flus.fr/carnet/', 'responses/flus.fr_carnet_index.html');
        $this->cacheHttpResponse($feed_url, <<<TEXT
            HTTP/2 200 OK
            Content-Type: application/xml

            <?xml version='1.0' encoding='UTF-8'?>
            <feed xmlns="http://www.w3.org/2005/Atom">
                <title>carnet de flus</title>
                <link href="https://flus.fr/carnet/feeds/all.atom.xml" rel="self" type="application/atom+xml" />
                <link href="https://flus.fr/carnet/" rel="alternate" type="text/html" />
                <id>urn:uuid:4c04fe8e-c966-5b7e-af89-74d092a6ccb0</id>
                <updated>2021-03-30T11:26:00+02:00</updated>
                <entry>
                    <title>Les nouveautés de mars 2021</title>
                    <id>urn:uuid:027e66f5-8137-5040-919d-6377c478ae9d</id>
                    <author><name>Marien</name></author>
                    <published>2021-03-30T11:26:00+02:00</published>
                    <updated>2021-03-30T11:26:00+02:00</updated>
                    <content type="html"></content>
                </entry>
            </feed>
            TEXT);
        $feeds_sync_job = new FeedsSync();

        $feeds_sync_job->perform();

        $feed = $feed->reload();
        $this->assertEmpty($feed->links());
    }

    public function testPerformIgnoresEntriesWithInvalidUrl(): void
    {
        $feed_url = 'https://flus.fr/carnet/feeds/all.atom.xml';
        $feed = FeedFactory::create([
            'feed_url' => $feed_url,
            'feed_fetched_next_at' => \Minz\Time::now(),
        ]);
        $user = UserFactory::create([
            'validated_at' => \Minz\Time::now(),
        ]);
        $user->follow($feed);
        $link_url = 'invalid://example.com';
        $this->mockHttpWithFixture('https://flus.fr/carnet/', 'responses/flus.fr_carnet_index.html');
        $this->cacheHttpResponse($feed_url, <<<TEXT
            HTTP/2 200 OK
            Content-Type: application/xml

            <?xml version='1.0' encoding='UTF-8'?>
            <feed xmlns="http://www.w3.org/2005/Atom">
                <title>carnet de flus</title>
                <link href="https://flus.fr/carnet/feeds/all.atom.xml" rel="self" type="application/atom+xml" />
                <link href="https://flus.fr/carnet/" rel="alternate" type="text/html" />
                <id>urn:uuid:4c04fe8e-c966-5b7e-af89-74d092a6ccb0</id>
                <updated>2021-03-30T11:26:00+02:00</updated>
                <entry>
                    <title>Les nouveautés de mars 2021</title>
                    <id>urn:uuid:027e66f5-8137-5040-919d-6377c478ae9d</id>
                    <author><name>Marien</name></author>
                    <link href="{$link_url}" rel="alternate" type="text/html" />
                    <published>2021-03-30T11:26:00+02:00</published>
                    <updated>2021-03-30T11:26:00+02:00</updated>
                    <content type="html"></content>
                </entry>
            </feed>
            TEXT);
        $feeds_sync_job = new FeedsSync();

        $feeds_sync_job->perform();

        $feed = $feed->reload();
        $this->assertEmpty($feed->links());
    }

    public function testPerformIgnoresEntriesIfUrlExistsInCollection(): void
    {
        $feed_url = 'https://flus.fr/carnet/feeds/all.atom.xml';
        $feed = FeedFactory::create([
            'feed_url' => $feed_url,
            'feed_fetched_next_at' => \Minz\Time::now(),
        ]);
        $user = UserFactory::create([
            'validated_at' => \Minz\Time::now(),
        ]);
        $user->follow($feed);
        $link_url = 'https://flus.fr/carnet/nouveautes-mars-2021.html';
        $link_entry_id = 'urn:uuid:027e66f5-8137-5040-919d-6377c478ae9d';
        $link_published = '2021-03-30T09:26:00+00:00';
        $link = FeedLinkFactory::create([
            'url' => $link_url,
            'feed_entry_id' => null,
            'created_at' => \Minz\Time::now(),
        ]);
        $feed->addLinks([$link], by: null);
        $this->mockHttpWithFixture('https://flus.fr/carnet/', 'responses/flus.fr_carnet_index.html');
        $this->cacheHttpResponse($feed_url, <<<TEXT
            HTTP/2 200 OK
            Content-Type: application/xml

            <?xml version='1.0' encoding='UTF-8'?>
            <feed xmlns="http://www.w3.org/2005/Atom">
                <title>carnet de flus</title>
                <link href="https://flus.fr/carnet/feeds/all.atom.xml" rel="self" type="application/atom+xml" />
                <link href="https://flus.fr/carnet/" rel="alternate" type="text/html" />
                <id>urn:uuid:4c04fe8e-c966-5b7e-af89-74d092a6ccb0</id>
                <updated>2021-03-30T11:26:00+02:00</updated>
                <entry>
                    <title>Les nouveautés de mars 2021</title>
                    <id>{$link_entry_id}</id>
                    <author><name>Marien</name></author>
                    <link href="{$link_url}" rel="alternate" type="text/html" />
                    <published>{$link_published}</published>
                    <updated>2021-03-30T11:26:00+02:00</updated>
                    <content type="html"></content>
                </entry>
            </feed>
            TEXT);
        $feeds_sync_job = new FeedsSync();

        $feeds_sync_job->perform();

        $link = $link->reload();
        $this->assertNull($link->feed_entry_id);
        $this->assertNotSame($link_published, $link->created_at->format(\DateTimeInterface::ATOM));
    }

    public function testPerformIgnoresEntriesIfOverKeepMaximum(): void
    {
        \App\Configuration::$application['feeds_links_keep_maximum'] = 1;

        /** @var \DateTimeImmutable */
        $now = $this->fake('dateTime');
        $this->freeze($now);
        $feed_url = 'https://flus.fr/carnet/feeds/all.atom.xml';
        $published_at_1 = \Minz\Time::ago(1, 'months');
        $published_at_2 = \Minz\Time::ago(2, 'months');
        $feed = FeedFactory::create([
            'feed_url' => $feed_url,
            'feed_fetched_next_at' => \Minz\Time::now(),
        ]);
        UserFactory::create()->follow($feed);
        $this->mockHttpWithFixture('https://flus.fr/carnet/', 'responses/flus.fr_carnet_index.html');
        $this->cacheHttpResponse($feed_url, <<<TEXT
            HTTP/2 200 OK
            Content-Type: application/xml

            <?xml version='1.0' encoding='UTF-8'?>
            <feed xmlns="http://www.w3.org/2005/Atom">
                <title>carnet de flus</title>
                <link href="https://flus.fr/carnet/feeds/all.atom.xml" rel="self" type="application/atom+xml" />
                <link href="https://flus.fr/carnet/" rel="alternate" type="text/html" />
                <id>urn:uuid:4c04fe8e-c966-5b7e-af89-74d092a6ccb0</id>
                <updated>2021-03-30T11:26:00+02:00</updated>
                <entry>
                    <title>Les nouveautés de mars 2021</title>
                    <id>urn:uuid:027e66f5-8137-5040-919d-6377c478ae9d</id>
                    <author><name>Marien</name></author>
                    <link href="https://flus.fr/carnet/nouveautes-mars-2021.html" rel="alternate" type="text/html"/>
                    <published>{$published_at_1->format(DATE_ATOM)}</published>
                    <updated>2021-03-30T11:26:00+02:00</updated>
                    <content type="html"></content>
                </entry>
                <entry>
                    <title>Bilan 2021</title>
                    <id>urn:uuid:d4281ca0-f103-529b-9a47-adee05477c31</id>
                    <author><name>Marien</name></author>
                    <link href="https://flus.fr/carnet/bilan-2021.html" rel="alternate" type="text/html" />
                    <published>{$published_at_2->format(DATE_ATOM)}</published>
                    <updated>2022-01-05T17:30:00+01:00</updated>
                    <content type="html"></content>
                </entry>
            </feed>
            TEXT);
        $feeds_sync_job = new FeedsSync();

        $feeds_sync_job->perform();

        \App\Configuration::$application['feeds_links_keep_maximum'] = 0;

        $this->assertSame(1, models\Link::count());
        $feed = $feed->reload();
        $links = $feed->links();
        $this->assertSame(1, count($links));
        $this->assertSame('Les nouveautés de mars 2021', $links[0]->title);
    }

    public function testPerformDoesNotRecreateEntriesIfOverKeepMaximum(): void
    {
        \App\Configuration::$application['feeds_links_keep_maximum'] = 1;

        /** @var \DateTimeImmutable */
        $now = $this->fake('dateTime');
        $this->freeze($now);
        $feed_url = 'https://flus.fr/carnet/feeds/all.atom.xml';
        $published_at_1 = \Minz\Time::ago(1, 'months');
        $published_at_2 = \Minz\Time::ago(2, 'months');
        $feed = FeedFactory::create([
            'feed_url' => $feed_url,
            'feed_fetched_next_at' => \Minz\Time::now(),
        ]);
        // Only the newest entry is in the collection: the oldest one has been
        // deleted by the Cleaner.
        $link = FeedLinkFactory::create([
            'url' => 'https://flus.fr/carnet/nouveautes-mars-2021.html',
        ]);
        $feed->addLinks([$link], by: null);
        UserFactory::create()->follow($feed);
        $this->mockHttpWithFixture('https://flus.fr/carnet/', 'responses/flus.fr_carnet_index.html');
        $this->cacheHttpResponse($feed_url, <<<TEXT
            HTTP/2 200 OK
            Content-Type: application/xml

            <?xml version='1.0' encoding='UTF-8'?>
            <feed xmlns="http://www.w3.org/2005/Atom">
                <title>carnet de flus</title>
                <link href="https://flus.fr/carnet/feeds/all.atom.xml" rel="self" type="application/atom+xml" />
                <link href="https://flus.fr/carnet/" rel="alternate" type="text/html" />
                <id>urn:uuid:4c04fe8e-c966-5b7e-af89-74d092a6ccb0</id>
                <updated>2021-03-30T11:26:00+02:00</updated>
                <entry>
                    <title>Les nouveautés de mars 2021</title>
                    <id>urn:uuid:027e66f5-8137-5040-919d-6377c478ae9d</id>
                    <author><name>Marien</name></author>
                    <link href="https://flus.fr/carnet/nouveautes-mars-2021.html" rel="alternate" type="text/html"/>
                    <published>{$published_at_1->format(DATE_ATOM)}</published>
                    <updated>2021-03-30T11:26:00+02:00</updated>
                    <content type="html"></content>
                </entry>
                <entry>
                    <title>Bilan 2021</title>
                    <id>urn:uuid:d4281ca0-f103-529b-9a47-adee05477c31</id>
                    <author><name>Marien</name></author>
                    <link href="https://flus.fr/carnet/bilan-2021.html" rel="alternate" type="text/html" />
                    <published>{$published_at_2->format(DATE_ATOM)}</published>
                    <updated>2022-01-05T17:30:00+01:00</updated>
                    <content type="html"></content>
                </entry>
            </feed>
            TEXT);
        $feeds_sync_job = new FeedsSync();

        $feeds_sync_job->perform();

        \App\Configuration::$application['feeds_links_keep_maximum'] = 0;

        $this->assertSame(1, models\Link::count());
        $feed = $feed->reload();
        $links = $feed->links();
        $this->assertSame(1, count($links));
        $this->assertSame($link->id, $links[0]->id);
    }

    public function testPerformIgnoresEntriesIfOlderThanKeepPeriod(): void
    {
        \App\Configuration::$application['feeds_links_keep_period'] = 6;

        /** @var \DateTimeImmutable */
        $now = $this->fake('dateTime');
        $this->freeze($now);
        $feed_url = 'https://flus.fr/carnet/feeds/all.atom.xml';
        /** @var int */
        $months = $this->fake('numberBetween', 7, 100);
        $published_at = \Minz\Time::ago($months, 'months');
        $feed = FeedFactory::create([
            'feed_url' => $feed_url,
            'feed_fetched_next_at' => \Minz\Time::now(),
        ]);
        UserFactory::create()->follow($feed);
        $this->mockHttpWithFixture('https://flus.fr/carnet/', 'responses/flus.fr_carnet_index.html');
        $this->cacheHttpResponse($feed_url, <<<TEXT
            HTTP/2 200 OK
            Content-Type: application/xml

            <?xml version='1.0' encoding='UTF-8'?>
            <feed xmlns="http://www.w3.org/2005/Atom">
                <title>carnet de flus</title>
                <link href="https://flus.fr/carnet/feeds/all.atom.xml" rel="self" type="application/atom+xml" />
                <link href="https://flus.fr/carnet/" rel="alternate" type="text/html" />
                <id>urn:uuid:4c04fe8e-c966-5b7e-af89-74d092a6ccb0</id>
                <updated>2021-03-30T11:26:00+02:00</updated>
                <entry>
                    <title>Les nouveautés de mars 2021</title>
                    <id>urn:uuid:027e66f5-8137-5040-919d-6377c478ae9d</id>
                    <author><name>Marien</name></author>
                    <link href="https://flus.fr/carnet/nouveautes-mars-2021.html" rel="alternate" type="text/html"/>
                    <published>{$published_at->format(DATE_ATOM)}</published>
                    <updated>2021-03-30T11:26:00+02:00</updated>
                    <content type="html"></content>
                </entry>
            </feed>
            TEXT);
        $feeds_sync_job = new FeedsSync();

        $feeds_sync_job->perform();

        \App\Configuration::$application['feeds_links_keep_period'] = 0;

        $this->assertSame(0, models\Link::count());
    }

    public function testPerformTakesEntriesIfRecentEnoughWhenKeepPeriodIsSet(): void
    {
        \App\Configuration::$application['feeds_links_keep_period'] = 6;

        /** @var \DateTimeImmutable */
        $now = $this->fake('dateTime');
        $this->freeze($now);
        $feed_url = 'https://flus.fr/carnet/feeds/all.atom.xml';
        /** @var int */
        $months = $this->fake('numberBetween', 0, 6);
        $published_at = \Minz\Time::ago($months, 'months');
        $feed = FeedFactory::create([
            'feed_url' => $feed_url,
            'feed_fetched_next_at' => \Minz\Time::now(),
        ]);
        UserFactory::create()->follow($feed);
        $this->mockHttpWithFixture('https://flus.fr/carnet/', 'responses/flus.fr_carnet_index.html');
        $this->cacheHttpResponse($feed_url, <<<TEXT
            HTTP/2 200 OK
            Content-Type: application/xml

            <?xml version='1.0' encoding='UTF-8'?>
            <feed xmlns="http://www.w3.org/2005/Atom">
                <title>carnet de flus</title>
                <link href="https://flus.fr/carnet/feeds/all.atom.xml" rel="self" type="application/atom+xml" />
                <link href="https://flus.fr/carnet/" rel="alternate" type="text/html" />
                <id>urn:uuid:4c04fe8e-c966-5b7e-af89-74d092a6ccb0</id>
                <updated>2021-03-30T11:26:00+02:00</updated>
                <entry>
                    <title>Les nouveautés de mars 2021</title>
                    <id>urn:uuid:027e66f5-8137-5040-919d-6377c478ae9d</id>
                    <author><name>Marien</name></author>
                    <link href="https://flus.fr/carnet/nouveautes-mars-2021.html" rel="alternate" type="text/html"/>
                    <published>{$published_at->format(DATE_ATOM)}</published>
                    <updated>2021-03-30T11:26:00+02:00</updated>
                    <content type="html"></content>
                </entry>
            </feed>
            TEXT);
        $feeds_sync_job = new FeedsSync();

        $feeds_sync_job->perform();

        \App\Configuration::$application['feeds_links_keep_period'] = 0;

        $this->assertSame(1, models\Link::count());
        $feed = $feed->reload();
        $links = $feed->links();
        $this->assertSame(1, count($links));
        $this->assertSame('Les nouveautés de mars 2021', $links[0]->title);
    }

    public function testPerformTakesEntriesIfOlderThanKeepPeriodUntilMinimum(): void
    {
        \App\Configuration::$application['feeds_links_keep_period'] = 6;
        \App\Configuration::$application['feeds_links_keep_minimum'] = 1;

        /** @var \DateTimeImmutable */
        $now = $this->fake('dateTime');
        $this->freeze($now);
        $feed_url = 'https://flus.fr/carnet/feeds/all.atom.xml';
        /** @var int */
        $months = $this->fake('numberBetween', 7, 100);
        $published_at_old = \Minz\Time::ago($months, 'months');
        $published_at_older = \Minz\Time::ago($months + 1, 'months');
        $feed = FeedFactory::create([
            'feed_url' => $feed_url,
            'feed_fetched_next_at' => \Minz\Time::now(),
        ]);
        UserFactory::create()->follow($feed);
        $this->mockHttpWithFixture('https://flus.fr/carnet/', 'responses/flus.fr_carnet_index.html');
        $this->cacheHttpResponse($feed_url, <<<TEXT
            HTTP/2 200 OK
            Content-Type: application/xml

            <?xml version='1.0' encoding='UTF-8'?>
            <feed xmlns="http://www.w3.org/2005/Atom">
                <title>carnet de flus</title>
                <link href="https://flus.fr/carnet/feeds/all.atom.xml" rel="self" type="application/atom+xml" />
                <link href="https://flus.fr/carnet/" rel="alternate" type="text/html" />
                <id>urn:uuid:4c04fe8e-c966-5b7e-af89-74d092a6ccb0</id>
                <updated>2021-03-30T11:26:00+02:00</updated>
                <entry>
                    <title>Les nouveautés de mars 2021</title>
                    <id>urn:uuid:027e66f5-8137-5040-919d-6377c478ae9d</id>
                    <author><name>Marien</name></author>
                    <link href="https://flus.fr/carnet/nouveautes-mars-2021.html" rel="alternate" type="text/html"/>
                    <published>{$published_at_old->format(DATE_ATOM)}</published>
                    <updated>2021-03-30T11:26:00+02:00</updated>
                    <content type="html"></content>
                </entry>
                <entry>
                    <title>Bilan 2021</title>
                    <id>urn:uuid:d4281ca0-f103-529b-9a47-adee05477c31</id>
                    <author><name>Marien</name></author>
                    <link href="https://flus.fr/carnet/bilan-2021.html" rel="alternate" type="text/html" />
                    <published>{$published_at_older->format(DATE_ATOM)}</published>
                    <updated>2022-01-05T17:30:00+01:00</updated>
                    <content type="html"></content>
                </entry>
            </feed>
            TEXT);
        $feeds_sync_job = new FeedsSync();

        $feeds_sync_job->perform();

        \App\Configuration::$application['feeds_links_keep_period'] = 0;
        \App\Configuration::$application['feeds_links_keep_minimum'] = 0;

        $feed = $feed->reload();
        $links = $feed->links();
        $this->assertSame(1, count($links));
        $this->assertSame('Les nouveautés de mars 2021', $links[0]->title);
    }

    public function testPerformForcesEntryIdIfMissing(): void
    {
        $feed_url = 'https://flus.fr/carnet/feeds/all.atom.xml';
        /** @var string */
        $old_name = $this->fakeUnique('sentence');
        $feed = FeedFactory::create([
            'name' => $old_name,
            'feed_url' => $feed_url,
            'feed_fetched_next_at' => \Minz\Time::now(),
        ]);
        $user = UserFactory::create([
            'validated_at' => \Minz\Time::now(),
        ]);
        $user->follow($feed);
        $this->mockHttpWithFixture('https://flus.fr/carnet/', 'responses/flus.fr_carnet_index.html');
        $this->cacheHttpResponse($feed_url, <<<TEXT
            HTTP/2 200 OK
            Content-Type: application/xml

            <?xml version='1.0' encoding='UTF-8'?>
            <feed xmlns="http://www.w3.org/2005/Atom">
                <title>carnet de flus</title>
                <link href="https://flus.fr/carnet/feeds/all.atom.xml" rel="self" type="application/atom+xml" />
                <link href="https://flus.fr/carnet/" rel="alternate" type="text/html" />
                <id>urn:uuid:4c04fe8e-c966-5b7e-af89-74d092a6ccb0</id>
                <updated>2021-03-30T11:26:00+02:00</updated>
                <entry>
                    <title>Les nouveautés de mars 2021</title>
                    <link href="https://flus.fr/carnet/nouveautes-mars-2021.html" rel="alternate" type="text/html" />
                    <author><name>Marien</name></author>
                    <published>2021-03-30T11:26:00+02:00</published>
                    <updated>2021-03-30T11:26:00+02:00</updated>
                    <content type="html"></content>
                </entry>
            </feed>
            TEXT);
        $feeds_sync_job = new FeedsSync();

        $feeds_sync_job->perform();

        $feed = $feed->reload();
        $link = $feed->links()[0];
        $this->assertSame($link->url, $link->feed_entry_id);
    }

    public function testPerformUpdatesUrlIfEntryIdIsIdentical(): void
    {
        $feed_url = 'https://flus.fr/carnet/feeds/all.atom.xml';
        /** @var string */
        $old_url = $this->fakeUnique('url');
        /** @var string */
        $new_url = $this->fakeUnique('url');
        /** @var string */
        $uuid = $this->fake('uuid');
        $entry_id = 'urn:uuid: ' . $uuid;
        $feed = FeedFactory::create([
            'feed_url' => $feed_url,
            'feed_fetched_next_at' => \Minz\Time::now(),
        ]);
        $link = FeedLinkFactory::create([
            'url' => $old_url,
            'feed_entry_id' => $entry_id,
        ]);
        $feed->addLinks([$link], by: null);
        $user = UserFactory::create([
            'validated_at' => \Minz\Time::now(),
        ]);
        $user->follow($feed);
        $this->mockHttpWithFixture('https://flus.fr/carnet/', 'responses/flus.fr_carnet_index.html');
        $this->cacheHttpResponse($feed_url, <<<TEXT
            HTTP/2 200 OK
            Content-Type: application/xml

            <?xml version='1.0' encoding='UTF-8'?>
            <feed xmlns="http://www.w3.org/2005/Atom">
                <title>carnet de flus</title>
                <link href="https://flus.fr/carnet/feeds/all.atom.xml" rel="self" type="application/atom+xml" />
                <link href="https://flus.fr/carnet/" rel="alternate" type="text/html" />
                <id>urn:uuid:4c04fe8e-c966-5b7e-af89-74d092a6ccb0</id>
                <updated>2021-03-30T11:26:00+02:00</updated>
                <entry>
                    <title>Les nouveautés de mars 2021</title>
                    <link href="{$new_url}" rel="alternate" type="text/html" />
                    <id>{$entry_id}</id>
                    <author><name>Marien</name></author>
                    <published>2021-03-30T11:26:00+02:00</published>
                    <updated>2021-03-30T11:26:00+02:00</updated>
                    <content type="html"></content>
                </entry>
            </feed>
            TEXT);
        $feeds_sync_job = new FeedsSync();

        $feeds_sync_job->perform();

        $link = $link->reload();
        $this->assertSame($new_url, $link->url);
        $this->assertSame($new_url, $link->title);
        $this->assertNull($link->fetched_at);
        $link_to_list = models\LinkToList::findBy([
            'link_id' => $link->id,
            'collection_id' => $feed->id,
        ]);
        $this->assertNotNull($link_to_list);
        $this->assertSame(1617096360, $link_to_list->created_at->getTimestamp());
    }

    public function testPerformAbsolutizesLinks(): void
    {
        $feed_url = 'https://flus.fr/carnet/feeds/all.atom.xml';
        $feed = FeedFactory::create([
            'feed_url' => $feed_url,
            'feed_fetched_next_at' => \Minz\Time::now(),
        ]);
        $user = UserFactory::create([
            'validated_at' => \Minz\Time::now(),
        ]);
        $user->follow($feed);
        $this->mockHttpWithFixture('https://flus.fr/carnet/', 'responses/flus.fr_carnet_index.html');
        $this->cacheHttpResponse($feed_url, <<<TEXT
            HTTP/2 200 OK
            Content-Type: application/xml

            <?xml version='1.0' encoding='UTF-8'?>
            <feed xmlns="http://www.w3.org/2005/Atom">
                <title>carnet de flus</title>
                <link href="https://flus.fr/carnet/feeds/all.atom.xml" rel="self" type="application/atom+xml" />
                <link href="/carnet/" rel="alternate" type="text/html" />
                <id>urn:uuid:4c04fe8e-c966-5b7e-af89-74d092a6ccb0</id>
                <updated>2021-03-30T11:26:00+02:00</updated>
                <entry>
                    <title>Les nouveautés de mars 2021</title>
                    <id>urn:uuid:027e66f5-8137-5040-919d-6377c478ae9d</id>
                    <link href="/carnet/nouveautes-mars-2021.html" rel="alternate" type="text/html" />
                    <author><name>Marien</name></author>
                    <published>2021-03-30T11:26:00+02:00</published>
                    <updated>2021-03-30T11:26:00+02:00</updated>
                    <content type="html"></content>
                </entry>
            </feed>

            TEXT);
        $feeds_sync_job = new FeedsSync();

        $feeds_sync_job->perform();

        $feed = $feed->reload();
        $this->assertSame('https://flus.fr/carnet/', $feed->feed_site_url);
        $link = $feed->links()[0];
        $this->assertSame('https://flus.fr/carnet/nouveautes-mars-2021.html', $link->url);
    }

    public function testPerformUsesFeedUrlIfSiteUrlIsMissing(): void
    {
        $feed_url = 'https://flus.fr/carnet/feeds/all.atom.xml';
        $feed = FeedFactory::create([
            'feed_url' => $feed_url,
            'feed_fetched_next_at' => \Minz\Time::now(),
        ]);
        $user = UserFactory::create([
            'validated_at' => \Minz\Time::now(),
        ]);
        $user->follow($feed);
        $this->cacheHttpResponse($feed_url, <<<TEXT
            HTTP/2 200 OK
            Content-Type: application/xml

            <?xml version='1.0' encoding='UTF-8'?>
            <feed xmlns="http://www.w3.org/2005/Atom">
                <title>carnet de flus</title>
                <link href="https://flus.fr/carnet/feeds/all.atom.xml" rel="self" type="application/atom+xml" />
                <id>urn:uuid:4c04fe8e-c966-5b7e-af89-74d092a6ccb0</id>
                <updated>2021-03-30T11:26:00+02:00</updated>
                <entry>
                    <title>Les nouveautés de mars 2021</title>
                    <id>urn:uuid:027e66f5-8137-5040-919d-6377c478ae9d</id>
                    <link href="https://flus.fr/carnet/nouveautes-mars-2021.html" rel="alternate" type="text/html" />
                    <author><name>Marien</name></author>
                    <published>2021-03-30T11:26:00+02:00</published>
                    <updated>2021-03-30T11:26:00+02:00</updated>
                    <content type="html"></content>
                </entry>
            </feed>

            TEXT);
        $feeds_sync_job = new FeedsSync();

        $feeds_sync_job->perform();

        $feed = $feed->reload();
        $this->assertSame($feed_url, $feed->feed_site_url);
    }

    public function testPerformUsesFeedUrlIfSiteUrlIsInvalid(): void
    {
        $feed_url = 'https://flus.fr/carnet/feeds/all.atom.xml';
        $feed = FeedFactory::create([
            'feed_url' => $feed_url,
            'feed_fetched_next_at' => \Minz\Time::now(),
        ]);
        $user = UserFactory::create([
            'validated_at' => \Minz\Time::now(),
        ]);
        $user->follow($feed);
        $this->cacheHttpResponse($feed_url, <<<TEXT
            HTTP/2 200 OK
            Content-Type: application/xml

            <?xml version='1.0' encoding='UTF-8'?>
            <feed xmlns="http://www.w3.org/2005/Atom">
                <title>carnet de flus</title>
                <link href="https://flus.fr/carnet/feeds/all.atom.xml" rel="self" type="application/atom+xml" />
                <link href="javascript://x/%0Aalert(document.cookie)" rel="alternate" type="text/html" />
                <id>urn:uuid:4c04fe8e-c966-5b7e-af89-74d092a6ccb0</id>
                <updated>2021-03-30T11:26:00+02:00</updated>
                <entry>
                    <title>Les nouveautés de mars 2021</title>
                    <id>urn:uuid:027e66f5-8137-5040-919d-6377c478ae9d</id>
                    <link href="https://flus.fr/carnet/nouveautes-mars-2021.html" rel="alternate" type="text/html" />
                    <author><name>Marien</name></author>
                    <published>2021-03-30T11:26:00+02:00</published>
                    <updated>2021-03-30T11:26:00+02:00</updated>
                    <content type="html"></content>
                </entry>
            </feed>

            TEXT);
        $feeds_sync_job = new FeedsSync();

        $feeds_sync_job->perform();

        $feed = $feed->reload();
        $this->assertSame($feed_url, $feed->feed_site_url);
    }

    public function testPerformHandlesLongMultiByteFeedTitle(): void
    {
        // In a first version of the code, titles were trimed with `substr`
        // which should be used only on single-byte encodings. Otherwise, it
        // can cut the strings between the bytes. This led to the database
        // rejecting invalid strings.
        // In this example, Unicode codepoint U+0800 is encoded on 3-bytes, so
        // substr would cut between bytes (3 not being a multiple of 100),
        // while mb_substr handles the size correctly.
        $title = str_repeat("\u{0800}", models\Collection::NAME_MAX_LENGTH);
        $feed_url = 'https://flus.fr/carnet/feeds/all.atom.xml';
        $feed = FeedFactory::create([
            'feed_url' => $feed_url,
            'feed_fetched_next_at' => \Minz\Time::now(),
        ]);
        $user = UserFactory::create([
            'validated_at' => \Minz\Time::now(),
        ]);
        $user->follow($feed);
        $this->mockHttpWithFixture('https://flus.fr/carnet/', 'responses/flus.fr_carnet_index.html');
        $this->cacheHttpResponse($feed_url, <<<TEXT
            HTTP/2 200 OK
            Content-Type: application/xml

            <?xml version='1.0' encoding='UTF-8'?>
            <feed xmlns="http://www.w3.org/2005/Atom">
                <title>{$title}</title>
                <link href="https://flus.fr/carnet/feeds/all.atom.xml" rel="self" type="application/atom+xml" />
                <link href="https://flus.fr/carnet/" rel="alternate" type="text/html" />
                <id>urn:uuid:4c04fe8e-c966-5b7e-af89-74d092a6ccb0</id>
                <updated>2021-03-30T11:26:00+02:00</updated>
            </feed>

            TEXT);
        $feeds_sync_job = new FeedsSync();

        $feeds_sync_job->perform();

        $feed = $feed->reload();
        $this->assertSame($title, $feed->name);
    }

    public function testPerformSavesTheLinksUrlReplies(): void
    {
        $feed_url = 'https://flus.fr/carnet/feeds/all.atom.xml';
        $feed = FeedFactory::create([
            'feed_url' => $feed_url,
            'feed_fetched_next_at' => \Minz\Time::now(),
        ]);
        $user = UserFactory::create([
            'validated_at' => \Minz\Time::now(),
        ]);
        $user->follow($feed);
        $this->mockHttpWithFixture('https://flus.fr/carnet/', 'responses/flus.fr_carnet_index.html');
        $this->cacheHttpResponse($feed_url, <<<TEXT
            HTTP/2 200 OK
            Content-Type: application/xml

            <?xml version='1.0' encoding='UTF-8'?>
            <feed xmlns="http://www.w3.org/2005/Atom">
                <title>Carnet de Flus</title>
                <link href="https://flus.fr/carnet/feeds/all.atom.xml" rel="self" type="application/atom+xml" />
                <link href="https://flus.fr/carnet/" rel="alternate" type="text/html" />
                <id>urn:uuid:4c04fe8e-c966-5b7e-af89-74d092a6ccb0</id>
                <updated>2021-03-30T11:26:00+02:00</updated>
                <entry>
                    <title>Les nouveautés de mars 2021</title>
                    <id>urn:uuid:027e66f5-8137-5040-919d-6377c478ae9d</id>
                    <author><name>Marien</name></author>
                    <link href="https://flus.fr/carnet/nouveautes-2021.html" rel="alternate" type="text/html" />
                    <link href="https://flus.fr/carnet/nouveautes-2021.html#comments" rel="replies" type="text/html" />
                    <published>2021-03-30T11:26:00+02:00</published>
                    <updated>2021-03-30T11:26:00+02:00</updated>
                    <content type="html"></content>
                </entry>
            </feed>

            TEXT);
        $feeds_sync_job = new FeedsSync();

        $feeds_sync_job->perform();

        $feed = $feed->reload();
        $link = $feed->links()[0];
        $this->assertSame('https://flus.fr/carnet/nouveautes-2021.html#comments', $link->url_replies);
    }

    public function testPerformDoesNotFetchFeedIfLockedDuringLastHour(): void
    {
        /** @var \DateTimeImmutable */
        $now = $this->fake('dateTime');
        $this->freeze($now);
        /** @var int */
        $minutes = $this->fake('numberBetween', 0, 59);
        $locked_at = \Minz\Time::ago($minutes, 'minutes');
        $feed_url = 'https://flus.fr/carnet/feeds/all.atom.xml';
        /** @var string */
        $name = $this->fakeUnique('sentence');
        /** @var string */
        $old_name = $this->fakeUnique('sentence');
        /** @var string */
        $title = $this->fakeUnique('sentence');
        $feed = FeedFactory::create([
            'name' => $old_name,
            'feed_url' => $feed_url,
            'feed_fetched_next_at' => \Minz\Time::now(),
            'locked_at' => $locked_at,
        ]);
        $user = UserFactory::create([
            'validated_at' => \Minz\Time::now(),
        ]);
        $user->follow($feed);
        $this->cacheHttpResponse($feed_url, <<<TEXT
            HTTP/2 200 OK
            Content-Type: application/xml

            <?xml version='1.0' encoding='UTF-8'?>
            <feed xmlns="http://www.w3.org/2005/Atom">
                <title>{$name}</title>
                <link href="https://flus.fr/carnet/feeds/all.atom.xml" rel="self" type="application/atom+xml" />
                <link href="https://flus.fr/carnet/" rel="alternate" type="text/html" />
                <id>urn:uuid:4c04fe8e-c966-5b7e-af89-74d092a6ccb0</id>
                <updated>2021-03-30T11:26:00+02:00</updated>
                <entry>
                    <title>{$title}</title>
                    <id>urn:uuid:027e66f5-8137-5040-919d-6377c478ae9d</id>
                    <author><name>Marien</name></author>
                    <link href="https://flus.fr/carnet/nouveautes-mars-2021.html" rel="alternate" type="text/html" />
                    <published>2021-03-30T11:26:00+02:00</published>
                    <updated>2021-03-30T11:26:00+02:00</updated>
                    <content type="html"></content>
                </entry>
            </feed>
            TEXT);
        $feeds_sync_job = new FeedsSync();

        $feeds_sync_job->perform();

        $feed = $feed->reload();
        $this->assertNotSame($name, $feed->name);
        $this->assertEmpty($feed->links());
    }

    public function testPerformFetchesFeedIfLockedAfterAnHour(): void
    {
        /** @var \DateTimeImmutable */
        $now = $this->fake('dateTime');
        $this->freeze($now);
        /** @var int */
        $minutes = $this->fake('numberBetween', 60, 1000);
        $locked_at = \Minz\Time::ago($minutes, 'minutes');
        $feed_url = 'https://flus.fr/carnet/feeds/all.atom.xml';
        /** @var string */
        $old_name = $this->fakeUnique('sentence');
        /** @var string */
        $expected_name = $this->fakeUnique('sentence');
        /** @var string */
        $expected_title = $this->fakeUnique('sentence');
        $feed = FeedFactory::create([
            'name' => $old_name,
            'feed_url' => $feed_url,
            'feed_fetched_next_at' => \Minz\Time::now(),
            'locked_at' => $locked_at,
        ]);
        $user = UserFactory::create([
            'validated_at' => \Minz\Time::now(),
        ]);
        $user->follow($feed);
        $this->mockHttpWithFixture('https://flus.fr/carnet/', 'responses/flus.fr_carnet_index.html');
        $this->cacheHttpResponse($feed_url, <<<TEXT
            HTTP/2 200 OK
            Content-Type: application/xml

            <?xml version='1.0' encoding='UTF-8'?>
            <feed xmlns="http://www.w3.org/2005/Atom">
                <title>{$expected_name}</title>
                <link href="https://flus.fr/carnet/feeds/all.atom.xml" rel="self" type="application/atom+xml" />
                <link href="https://flus.fr/carnet/" rel="alternate" type="text/html" />
                <id>urn:uuid:4c04fe8e-c966-5b7e-af89-74d092a6ccb0</id>
                <updated>2021-03-30T11:26:00+02:00</updated>
                <entry>
                    <title>{$expected_title}</title>
                    <id>urn:uuid:027e66f5-8137-5040-919d-6377c478ae9d</id>
                    <author><name>Marien</name></author>
                    <link href="https://flus.fr/carnet/nouveautes-mars-2021.html" rel="alternate" type="text/html" />
                    <published>2021-03-30T11:26:00+02:00</published>
                    <updated>2021-03-30T11:26:00+02:00</updated>
                    <content type="html"></content>
                </entry>
            </feed>
            TEXT);
        $feeds_sync_job = new FeedsSync();

        $feeds_sync_job->perform();

        $feed = $feed->reload();
        $this->assertSame($expected_name, $feed->name);
        $link = $feed->links()[0];
        $this->assertSame($expected_title, $link->title);
    }

    public function testPerformHandlesWrongEncoding(): void
    {
        // Create a XML string declaring encoding UTF-8
        $xml_feed = <<<XML
            <?xml version="1.0" encoding="UTF-8"?>
            <rss version="2.0">
                <channel>
                    <title>My feed with an àccent</title>
                    <link>https://flus.fr/carnet</link>
                </channel>
            </rss>
            XML;
        // … but its real encoding is ISO-8859-1!
        $xml_feed = mb_convert_encoding($xml_feed, 'ISO-8859-1', 'UTF-8');

        // Setup the feed
        $feed_url = 'https://flus.fr/carnet/feeds/all.atom.xml';
        $feed = FeedFactory::create([
            'feed_url' => $feed_url,
            'feed_fetched_next_at' => \Minz\Time::now(),
        ]);
        $user = UserFactory::create([
            'validated_at' => \Minz\Time::now(),
        ]);
        $user->follow($feed);
        $this->mockHttpWithFixture('https://flus.fr/carnet/', 'responses/flus.fr_carnet_index.html');
        $this->cacheHttpResponse($feed_url, <<<TEXT
            HTTP/2 200 OK
            Content-Type: application/xml

            {$xml_feed}
            TEXT);
        $feeds_sync_job = new FeedsSync();

        $feeds_sync_job->perform();

        $feed = $feed->reload();
        $this->assertSame('My feed with an ?ccent', $feed->name);
    }

    public function testPerformSendsAcceptHeader(): void
    {
        $feed_url = 'https://flus.fr/carnet/feeds/all.atom.xml';
        $this->mockHttpWithEcho($feed_url);
        $feed = FeedFactory::create([
            'feed_url' => $feed_url,
            'feed_fetched_next_at' => \Minz\Time::now(),
        ]);
        $user = UserFactory::create([
            'validated_at' => \Minz\Time::now(),
        ]);
        $user->follow($feed);
        $feeds_sync_job = new FeedsSync();

        $feeds_sync_job->perform();

        $response = self::$http_cache->getResponse($feed_url);
        $this->assertNotNull($response);
        $data = json_decode($response->data, true);
        $this->assertIsArray($data);
        $this->assertArrayHasKey('headers', $data);
        $headers = $data['headers'];
        $this->assertIsArray($headers);
        $this->assertArrayHasKey('HTTP_ACCEPT', $headers);
        $accept = $headers['HTTP_ACCEPT'];
        $expected_accept = 'application/atom+xml,application/rss+xml,application/xml';
        $this->assertSame($expected_accept, $accept);
    }

    public function testPerformEndsTheFailuresOnSuccess(): void
    {
        $this->freeze();
        $feed_url = 'https://flus.fr/carnet/feeds/all.atom.xml';
        $this->mockHttpWithFixture('https://flus.fr/carnet/', 'responses/flus.fr_carnet_index.html');
        $this->mockHttpWithFixture($feed_url, 'responses/flus.fr_carnet_feeds_all.atom.xml');
        $feed = FeedFactory::create([
            'feed_url' => $feed_url,
            'feed_fetched_next_at' => \Minz\Time::now(),
            'feed_fetched_failures_count' => 3,
            'feed_fetched_failing_since' => \Minz\Time::ago(7, 'days'),
        ]);
        $feeds_sync_job = new FeedsSync();

        $feeds_sync_job->perform();

        $feed = $feed->reload();
        $this->assertSame(200, $feed->feed_fetched_code);
        $this->assertSame(0, $feed->feed_fetched_failures_count);
        $this->assertNull($feed->feed_fetched_failing_since);
        $this->assertLessThanOrEqual(
            \Minz\Time::fromNow(1, 'day')->getTimestamp(),
            $feed->feed_fetched_next_at?->getTimestamp(),
        );
    }

    public function testPerformKeepsTheUsualDelayOnFirstFailure(): void
    {
        $this->freeze();
        $feed_url = 'https://flus.fr/carnet/feeds/all.atom.xml';
        $this->mockHttpWithResponse($feed_url, <<<TEXT
            HTTP/2 404
            Content-type: text/plain

            Not found
            TEXT);
        $feed = FeedFactory::create([
            'feed_url' => $feed_url,
            'feed_fetched_next_at' => \Minz\Time::now(),
            'feed_fetched_failures_count' => 0,
            'feed_fetched_failing_since' => null,
        ]);
        $feeds_sync_job = new FeedsSync();

        $feeds_sync_job->perform();

        $feed = $feed->reload();
        $this->assertSame(404, $feed->feed_fetched_code);
        $this->assertSame(1, $feed->feed_fetched_failures_count);
        $this->assertSame(
            \Minz\Time::now()->getTimestamp(),
            $feed->feed_fetched_failing_since?->getTimestamp(),
        );
        $this->assertGreaterThanOrEqual(
            \Minz\Time::fromNow(1, 'hour')->getTimestamp(),
            $feed->feed_fetched_next_at?->getTimestamp(),
        );
        $this->assertLessThanOrEqual(
            \Minz\Time::fromNow(24, 'hours')->getTimestamp(),
            $feed->feed_fetched_next_at?->getTimestamp(),
        );
    }

    public function testPerformDelaysTheNextFetchOnConsecutiveFailures(): void
    {
        $this->freeze();
        $feed_url = 'https://flus.fr/carnet/feeds/all.atom.xml';
        $this->mockHttpWithResponse($feed_url, <<<TEXT
            HTTP/2 404
            Content-type: text/plain

            Not found
            TEXT);
        $failing_since = \Minz\Time::ago(1, 'day');
        $feed = FeedFactory::create([
            'feed_url' => $feed_url,
            'feed_fetched_next_at' => \Minz\Time::now(),
            'feed_fetched_failures_count' => 1,
            'feed_fetched_failing_since' => $failing_since,
        ]);
        $feeds_sync_job = new FeedsSync();

        $feeds_sync_job->perform();

        $feed = $feed->reload();
        $this->assertSame(2, $feed->feed_fetched_failures_count);
        $this->assertSame(
            $failing_since->getTimestamp(),
            $feed->feed_fetched_failing_since?->getTimestamp(),
        );
        $this->assertGreaterThanOrEqual(
            \Minz\Time::fromNow(24, 'hours')->getTimestamp(),
            $feed->feed_fetched_next_at?->getTimestamp(),
        );
        $this->assertLessThanOrEqual(
            \Minz\Time::fromNow(36, 'hours')->getTimestamp(),
            $feed->feed_fetched_next_at?->getTimestamp(),
        );
    }

    public function testPerformDelaysTheNextFetchByOneWeekAtMostOnFailure(): void
    {
        $this->freeze();
        $feed_url = 'https://flus.fr/carnet/feeds/all.atom.xml';
        $this->mockHttpWithResponse($feed_url, <<<TEXT
            HTTP/2 404
            Content-type: text/plain

            Not found
            TEXT);
        $feed = FeedFactory::create([
            'feed_url' => $feed_url,
            'feed_fetched_next_at' => \Minz\Time::now(),
            'feed_fetched_failures_count' => 5,
            'feed_fetched_failing_since' => \Minz\Time::ago(21, 'days'),
        ]);
        $feeds_sync_job = new FeedsSync();

        $feeds_sync_job->perform();

        $feed = $feed->reload();
        $this->assertSame(6, $feed->feed_fetched_failures_count);
        $this->assertFalse($feed->isStopped());
        $this->assertGreaterThanOrEqual(
            \Minz\Time::fromNow(7 * 24, 'hours')->getTimestamp(),
            $feed->feed_fetched_next_at?->getTimestamp(),
        );
        $this->assertLessThanOrEqual(
            \Minz\Time::fromNow(7 * 24 + 12, 'hours')->getTimestamp(),
            $feed->feed_fetched_next_at?->getTimestamp(),
        );
    }

    public function testPerformWaitsForRetryAfterOnFailure(): void
    {
        $this->freeze();
        $feed_url = 'https://flus.fr/carnet/feeds/all.atom.xml';
        $retry_after = 60 * 60 * 24 * 3;
        $this->mockHttpWithResponse($feed_url, <<<TEXT
            HTTP/2 503
            Content-type: text/plain
            Cache-Control: no-store
            Retry-After: {$retry_after}

            Service unavailable
            TEXT);
        $feed = FeedFactory::create([
            'feed_url' => $feed_url,
            'feed_fetched_next_at' => \Minz\Time::now(),
            'feed_fetched_failures_count' => 0,
            'feed_fetched_failing_since' => null,
        ]);
        $feeds_sync_job = new FeedsSync();

        $feeds_sync_job->perform();

        $feed = $feed->reload();
        $this->assertSame(503, $feed->feed_fetched_code);
        $this->assertSame(1, $feed->feed_fetched_failures_count);
        $this->assertSame(
            \Minz\Time::fromNow(3, 'days')->getTimestamp(),
            $feed->feed_fetched_next_at?->getTimestamp(),
        );
    }

    public function testPerformWaitsForRetryAfterByOneWeekAtMostOnFailure(): void
    {
        $this->freeze();
        $feed_url = 'https://flus.fr/carnet/feeds/all.atom.xml';
        $retry_after = 60 * 60 * 24 * 30;
        $this->mockHttpWithResponse($feed_url, <<<TEXT
            HTTP/2 503
            Content-type: text/plain
            Retry-After: {$retry_after}

            Service unavailable
            TEXT);
        $feed = FeedFactory::create([
            'feed_url' => $feed_url,
            'feed_fetched_next_at' => \Minz\Time::now(),
            'feed_fetched_failures_count' => 0,
            'feed_fetched_failing_since' => null,
        ]);
        $feeds_sync_job = new FeedsSync();

        $feeds_sync_job->perform();

        $feed = $feed->reload();
        $this->assertSame(
            \Minz\Time::fromNow(7, 'days')->getTimestamp(),
            $feed->feed_fetched_next_at?->getTimestamp(),
        );
    }

    public function testPerformStopsFeedIfGone(): void
    {
        $feed_url = 'https://flus.fr/carnet/feeds/all.atom.xml';
        $this->mockHttpWithResponse($feed_url, <<<TEXT
            HTTP/2 410
            Content-type: text/plain

            Gone
            TEXT);
        $feed = FeedFactory::create([
            'feed_url' => $feed_url,
            'feed_fetched_next_at' => \Minz\Time::now(),
            'feed_fetched_failures_count' => 0,
            'feed_fetched_failing_since' => null,
            'feed_fetched_stopped_at' => null,
        ]);
        $feeds_sync_job = new FeedsSync();

        $feeds_sync_job->perform();

        $feed = $feed->reload();
        $this->assertSame(410, $feed->feed_fetched_code);
        $this->assertTrue($feed->isStopped());
    }

    public function testPerformStopsFeedIfFailingForAMonth(): void
    {
        $this->freeze();
        $feed_url = 'https://flus.fr/carnet/feeds/all.atom.xml';
        $this->mockHttpWithResponse($feed_url, <<<TEXT
            HTTP/2 404
            Content-type: text/plain

            Not found
            TEXT);
        $feed = FeedFactory::create([
            'feed_url' => $feed_url,
            'feed_fetched_next_at' => \Minz\Time::now(),
            'feed_fetched_failures_count' => 7,
            'feed_fetched_failing_since' => \Minz\Time::ago(1, 'month'),
            'feed_fetched_stopped_at' => null,
        ]);
        $feeds_sync_job = new FeedsSync();

        $feeds_sync_job->perform();

        $feed = $feed->reload();
        $this->assertSame(404, $feed->feed_fetched_code);
        $this->assertTrue($feed->isStopped());
    }

    public function testPerformDoesNotStopFeedIfItFailedTooFewTimes(): void
    {
        $this->freeze();
        $feed_url = 'https://flus.fr/carnet/feeds/all.atom.xml';
        $this->mockHttpWithResponse($feed_url, <<<TEXT
            HTTP/2 404
            Content-type: text/plain

            Not found
            TEXT);
        $feed = FeedFactory::create([
            'feed_url' => $feed_url,
            'feed_fetched_next_at' => \Minz\Time::now(),
            'feed_fetched_failures_count' => 1,
            'feed_fetched_failing_since' => \Minz\Time::ago(2, 'months'),
            'feed_fetched_stopped_at' => null,
        ]);
        $feeds_sync_job = new FeedsSync();

        $feeds_sync_job->perform();

        $feed = $feed->reload();
        $this->assertSame(2, $feed->feed_fetched_failures_count);
        $this->assertFalse($feed->isStopped());
    }

    public function testPerformIgnoresStoppedFeed(): void
    {
        $this->freeze();
        $feed_url = 'https://flus.fr/carnet/feeds/all.atom.xml';
        $this->mockHttpWithFixture($feed_url, 'responses/flus.fr_carnet_feeds_all.atom.xml');
        $fetched_at = \Minz\Time::ago(7, 'days');
        $feed = FeedFactory::create([
            'feed_url' => $feed_url,
            'feed_fetched_at' => $fetched_at,
            'feed_fetched_next_at' => \Minz\Time::now(),
            'feed_fetched_stopped_at' => \Minz\Time::ago(7, 'days'),
        ]);
        $feeds_sync_job = new FeedsSync();

        $feeds_sync_job->perform();

        $feed = $feed->reload();
        $this->assertSame(
            $fetched_at->getTimestamp(),
            $feed->feed_fetched_at?->getTimestamp(),
        );
        $this->assertTrue($feed->isStopped());
    }
}
