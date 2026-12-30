<?php

namespace App\controllers\links;

use App\forms;
use App\models;
use App\utils;
use tests\factories\CollectionFactory;
use tests\factories\FeedFactory;
use tests\factories\FeedLinkFactory;
use tests\factories\LinkFactory;
use tests\factories\OrganisationFactory;
use tests\factories\StreamFactory;
use tests\factories\UserFactory;

class ReadTest extends \PHPUnit\Framework\TestCase
{
    use \Minz\Tests\ApplicationHelper;
    use \Minz\Tests\CsrfHelper;
    use \Minz\Tests\InitializerHelper;
    use \Minz\Tests\ResponseAsserts;
    use \tests\FakerHelper;
    use \tests\LoginHelper;

    public function testCreateMarksAsRead(): void
    {
        $user = $this->login();
        $journal = $user->journal();
        $link = LinkFactory::create([
            'owner_id' => $user->owner()->id,
        ]);
        $user->markAsReadLater($link);
        $journal->addLinks([$link], by: $user);

        $response = $this->appRun('POST', "/links/{$link->id}/read", [
            'csrf_token' => $this->csrfToken(forms\links\MarkLinkAsRead::class),
        ]);

        $this->assertResponseCode($response, 302, '/');
        $this->assertFalse($user->hasReadLater($link));
        $this->assertTrue($user->hasRead($link));
        $this->assertFalse($journal->hasLink($link));
    }

    public function testCreateWorksIfNotOwnedAndNotHidden(): void
    {
        $user = $this->login();
        $other_user = UserFactory::create();
        $other_collection = CollectionFactory::create([
            'owner_id' => $other_user->owner()->id,
            'is_public' => true,
        ]);
        /** @var string */
        $url = $this->fake('url');
        $link = LinkFactory::create([
            'owner_id' => $other_user->owner()->id,
            'is_hidden' => false,
            'url' => $url,
        ]);
        $other_user->markAsReadLater($link);
        $other_collection->addLinks([$link], by: $other_user);
        $from = \Minz\Url::for('source', ['id' => $other_collection->id]);

        $response = $this->appRun('POST', "/links/{$link->id}/read", [
            'csrf_token' => $this->csrfToken(forms\links\MarkLinkAsRead::class),
        ], headers: [
            'Referer' => $from,
        ]);

        $this->assertResponseCode($response, 302, $from);
        // The read status didn't changed for the other user who owns the link.
        $this->assertTrue($other_user->hasReadLater($link));
        $this->assertFalse($other_user->hasRead($link));
        // But the logged user now has read the link and owns their own copy.
        $this->assertTrue($user->hasRead($link));
        $new_link = models\Link::findBy([
            'user_id' => $user->id,
            'url' => $url,
        ]);
        $this->assertNotNull($new_link);
        $this->assertNotSame($link->id, $new_link->id);
        $origin = \Minz\Url::absoluteFor('source', ['id' => $other_collection->id]);
        $this->assertSame($origin, $new_link->origin);
    }

    public function testCreateCopiesLinksOfOrganisation(): void
    {
        $user = $this->login();
        $organisation = OrganisationFactory::create();
        $organisation->addMember($user, 'member', 'support');
        $team_owner = $organisation->defaultTeam()->owner();
        $team_collection = CollectionFactory::create([
            'owner_id' => $team_owner->id,
            'is_public' => false,
        ]);
        /** @var string */
        $url = $this->fake('url');
        $link = LinkFactory::create([
            'owner_id' => $team_owner->id,
            'is_hidden' => false,
            'url' => $url,
        ]);
        $team_collection->addLinks([$link], by: $user);
        $from = \Minz\Url::for('source', ['id' => $team_collection->id]);

        $response = $this->appRun('POST', "/links/{$link->id}/read", [
            'csrf_token' => $this->csrfToken(forms\links\MarkLinkAsRead::class),
        ], headers: [
            'Referer' => $from,
        ]);

        $this->assertResponseCode($response, 302, $from);
        $this->assertTrue($user->hasRead($link));
        // The link of the organisation still belongs to it, and the user has
        // their own copy.
        $link = $link->reload();
        $this->assertSame($team_owner->id, $link->owner_id);
        $new_link = models\Link::findBy([
            'owner_id' => $user->owner()->id,
            'url' => $url,
        ]);
        $this->assertNotNull($new_link);
        $origin = \Minz\Url::absoluteFor('source', ['id' => $team_collection->id]);
        $this->assertSame($origin, $new_link->origin);
    }

    public function testCreateSetsOriginFromTheSource(): void
    {
        $user = $this->login();
        $stream = StreamFactory::create([
            'owner_id' => $user->owner()->id,
        ]);
        $source = FeedFactory::create([
            'is_public' => true,
        ]);
        /** @var string */
        $url = $this->fake('url');
        $link = FeedLinkFactory::create([
            'url' => $url,
        ]);
        $source->addLinks([$link], by: null);
        $stream->addSource($source);
        $from = \Minz\Url::for('stream', ['id' => $stream->id]);

        $response = $this->appRun('POST', "/links/{$link->id}/read", [
            'csrf_token' => $this->csrfToken(forms\links\MarkLinkAsRead::class),
            'source' => $source->id,
        ], headers: [
            'Referer' => $from,
        ]);

        $this->assertResponseCode($response, 302, $from);
        $new_link = models\Link::findBy([
            'user_id' => $user->id,
            'url' => $url,
        ]);
        $this->assertNotNull($new_link);
        $this->assertSame($source->id, $new_link->source_id);
        $origin = \Minz\Url::absoluteFor('source', ['id' => $source->id]);
        $this->assertSame($origin, $new_link->origin);
    }

    public function testCreateSetsOriginFromTheRefererIfSourceIsNotViewable(): void
    {
        $user = $this->login();
        $other_user = UserFactory::create();
        $source = CollectionFactory::create([
            'owner_id' => $other_user->owner()->id,
            'is_public' => false,
        ]);
        $public_collection = CollectionFactory::create([
            'owner_id' => $other_user->owner()->id,
            'is_public' => true,
        ]);
        /** @var string */
        $url = $this->fake('url');
        $link = LinkFactory::create([
            'owner_id' => $other_user->owner()->id,
            'is_hidden' => false,
            'url' => $url,
        ]);
        $link->addCollections([$source, $public_collection], by: $other_user);
        $from = \Minz\Url::absoluteFor('journal');

        $response = $this->appRun('POST', "/links/{$link->id}/read", [
            'csrf_token' => $this->csrfToken(forms\links\MarkLinkAsRead::class),
            'source' => $source->id,
        ], headers: [
            'Referer' => $from,
        ]);

        $this->assertResponseCode($response, 302, $from);
        $new_link = models\Link::findBy([
            'user_id' => $user->id,
            'url' => $url,
        ]);
        $this->assertNotNull($new_link);
        $this->assertNull($new_link->source_id);
        $this->assertSame($from, $new_link->origin);
    }

    public function testCreateRedirectsToLoginIfNotConnected(): void
    {
        $user = UserFactory::create();
        $journal = $user->journal();
        $link = LinkFactory::create([
            'owner_id' => $user->owner()->id,
        ]);
        $user->markAsReadLater($link);
        $journal->addLinks([$link], by: $user);

        $response = $this->appRun('POST', "/links/{$link->id}/read", [
            'csrf_token' => $this->csrfToken(forms\links\MarkLinkAsRead::class),
        ]);

        $this->assertResponseCode($response, 302, '/login?redirect_to=%2F');
        $this->assertTrue($user->hasReadLater($link));
        $this->assertFalse($user->hasRead($link));
        $this->assertTrue($journal->hasLink($link));
    }

    public function testCreateFailsIfCsrfIsInvalid(): void
    {
        $user = $this->login();
        $journal = $user->journal();
        $link = LinkFactory::create([
            'owner_id' => $user->owner()->id,
        ]);
        $user->markAsReadLater($link);
        $journal->addLinks([$link], by: $user);

        $response = $this->appRun('POST', "/links/{$link->id}/read", [
            'csrf_token' => 'not the token',
        ]);

        $this->assertResponseCode($response, 302, '/');
        $error = utils\Notification::popError();
        $this->assertStringContainsString('A security verification failed', $error);
        $this->assertTrue($user->hasReadLater($link));
        $this->assertFalse($user->hasRead($link));
        $this->assertTrue($journal->hasLink($link));
    }

    public function testCreateFailsIfNotOwnedAndHidden(): void
    {
        $user = $this->login();
        $other_user = UserFactory::create();
        $link = LinkFactory::create([
            'owner_id' => $other_user->owner()->id,
            'is_hidden' => true,
        ]);

        $response = $this->appRun('POST', "/links/{$link->id}/read", [
            'csrf_token' => $this->csrfToken(forms\links\MarkLinkAsRead::class),
        ]);

        $this->assertResponseCode($response, 403);
        $this->assertFalse($user->hasRead($link));
        $this->assertFalse(models\Link::existsBy([
            'user_id' => $user->id,
            'url' => $link->url,
        ]));
    }

    public function testLaterMarksToBeReadLater(): void
    {
        $user = $this->login();
        $journal = $user->journal();
        $link = LinkFactory::create([
            'owner_id' => $user->owner()->id,
        ]);
        $journal->addLinks([$link], by: $user);

        $response = $this->appRun('POST', "/links/{$link->id}/read/later", [
            'csrf_token' => $this->csrfToken(forms\links\MarkLinkAsReadLater::class),
        ]);

        $this->assertResponseCode($response, 302, '/');
        $this->assertTrue($user->hasReadLater($link));
        $this->assertFalse($journal->hasLink($link));
    }

    public function testLaterWorksIfNotOwnedAndNotHidden(): void
    {
        $user = $this->login();
        $other_user = UserFactory::create();
        $other_collection = CollectionFactory::create([
            'owner_id' => $other_user->owner()->id,
            'is_public' => true,
        ]);
        /** @var string */
        $url = $this->fake('url');
        $link = LinkFactory::create([
            'owner_id' => $other_user->owner()->id,
            'is_hidden' => false,
            'url' => $url,
        ]);
        $other_collection->addLinks([$link], by: $other_user);
        $from = \Minz\Url::for('source', ['id' => $other_collection->id]);

        $response = $this->appRun('POST', "/links/{$link->id}/read/later", [
            'csrf_token' => $this->csrfToken(forms\links\MarkLinkAsReadLater::class),
        ], headers: [
            'Referer' => $from,
        ]);

        $this->assertResponseCode($response, 302, $from);
        // The read status didn't changed for the other user who owns the link.
        $this->assertFalse($other_user->hasReadLater($link));
        // But the logged user now has to read the link later and owns their own copy.
        $this->assertTrue($user->hasReadLater($link));
        $new_link = models\Link::findBy([
            'user_id' => $user->id,
            'url' => $url,
        ]);
        $this->assertNotNull($new_link);
        $origin = \Minz\Url::absoluteFor('source', ['id' => $other_collection->id]);
        $this->assertSame($origin, $new_link->origin);
    }

    public function testLaterSetsOriginFromTheSource(): void
    {
        $user = $this->login();
        $stream = StreamFactory::create([
            'owner_id' => $user->owner()->id,
        ]);
        $source = FeedFactory::create([
            'is_public' => true,
        ]);
        /** @var string */
        $url = $this->fake('url');
        $link = FeedLinkFactory::create([
            'url' => $url,
        ]);
        $source->addLinks([$link], by: null);
        $stream->addSource($source);
        $from = \Minz\Url::for('stream', ['id' => $stream->id]);

        $response = $this->appRun('POST', "/links/{$link->id}/read/later", [
            'csrf_token' => $this->csrfToken(forms\links\MarkLinkAsReadLater::class),
            'source' => $source->id,
        ], headers: [
            'Referer' => $from,
        ]);

        $this->assertResponseCode($response, 302, $from);
        $new_link = models\Link::findBy([
            'user_id' => $user->id,
            'url' => $url,
        ]);
        $this->assertNotNull($new_link);
        $this->assertSame($source->id, $new_link->source_id);
        $origin = \Minz\Url::absoluteFor('source', ['id' => $source->id]);
        $this->assertSame($origin, $new_link->origin);
    }

    public function testLaterRedirectsToLoginIfNotConnected(): void
    {
        $user = UserFactory::create();
        $journal = $user->journal();
        $link = LinkFactory::create([
            'owner_id' => $user->owner()->id,
        ]);
        $journal->addLinks([$link], by: $user);

        $response = $this->appRun('POST', "/links/{$link->id}/read/later", [
            'csrf_token' => $this->csrfToken(forms\links\MarkLinkAsReadLater::class),
        ]);

        $this->assertResponseCode($response, 302, '/login?redirect_to=%2F');
        $this->assertFalse($user->hasReadLater($link));
        $this->assertTrue($journal->hasLink($link));
    }

    public function testLaterFailsIfCsrfIsInvalid(): void
    {
        $user = $this->login();
        $journal = $user->journal();
        $link = LinkFactory::create([
            'owner_id' => $user->owner()->id,
        ]);
        $journal->addLinks([$link], by: $user);

        $response = $this->appRun('POST', "/links/{$link->id}/read/later", [
            'csrf_token' => 'not the token',
        ]);

        $this->assertResponseCode($response, 302, '/');
        $error = utils\Notification::popError();
        $this->assertStringContainsString('A security verification failed', $error);
        $this->assertFalse($user->hasReadLater($link));
        $this->assertTrue($journal->hasLink($link));
    }

    public function testLaterFailsIfNotOwnedAndHidden(): void
    {
        $user = $this->login();
        $other_user = UserFactory::create();
        $link = LinkFactory::create([
            'owner_id' => $other_user->owner()->id,
            'is_hidden' => true,
        ]);

        $response = $this->appRun('POST', "/links/{$link->id}/read/later", [
            'csrf_token' => $this->csrfToken(forms\links\MarkLinkAsReadLater::class),
        ]);

        $this->assertResponseCode($response, 403);
        $this->assertFalse($user->hasReadLater($link));
        $this->assertFalse(models\Link::existsBy([
            'user_id' => $user->id,
            'url' => $link->url,
        ]));
    }

    public function testDismissMarksToDismiss(): void
    {
        $user = $this->login();
        $journal = $user->journal();
        $link = LinkFactory::create([
            'owner_id' => $user->owner()->id,
        ]);
        $journal->addLinks([$link], by: $user);

        $response = $this->appRun('POST', "/links/{$link->id}/dismiss", [
            'csrf_token' => $this->csrfToken(forms\links\MarkLinkAsDismissed::class),
        ]);

        $this->assertResponseCode($response, 302, '/');
        $this->assertTrue($user->hasDismissed($link));
        $this->assertFalse($journal->hasLink($link));
    }

    public function testDismissWorksIfNotOwnedAndNotHidden(): void
    {
        $user = $this->login();
        $other_user = UserFactory::create();
        /** @var string */
        $url = $this->fake('url');
        $link = LinkFactory::create([
            'owner_id' => $other_user->owner()->id,
            'url' => $url,
            'is_hidden' => false,
        ]);
        $collection = CollectionFactory::create([
            'owner_id' => $other_user->owner()->id,
            'is_public' => true,
        ]);
        $collection->addLinks([$link], by: $other_user);

        $response = $this->appRun('POST', "/links/{$link->id}/dismiss", [
            'csrf_token' => $this->csrfToken(forms\links\MarkLinkAsDismissed::class),
        ]);

        $this->assertResponseCode($response, 302, '/');
        // The read status didn't changed for the other user who owns the link.
        $this->assertFalse($other_user->hasDismissed($link));
        // But the logged user now dismissed the link.
        $this->assertTrue($user->hasDismissed($link));
        // Link is not copied in case of dismissing.
        $this->assertFalse(models\Link::existsBy([
            'user_id' => $user->id,
            'url' => $url,
        ]));
    }

    public function testDismissRemovesLinkFromJournalByUrl(): void
    {
        $user = $this->login();
        $journal = $user->journal();
        $other_user = UserFactory::create();
        /** @var string */
        $url = $this->fake('url');
        $link = LinkFactory::create([
            'owner_id' => $other_user->owner()->id,
            'url' => $url,
            'is_hidden' => false,
        ]);
        $collection = CollectionFactory::create([
            'owner_id' => $other_user->owner()->id,
            'is_public' => true,
        ]);
        $collection->addLinks([$link], by: $other_user);
        $journal_link = LinkFactory::create([
            'owner_id' => $user->owner()->id,
            'url' => $url,
        ]);
        $journal->addLinks([$journal_link], by: $user);

        $response = $this->appRun('POST', "/links/{$link->id}/dismiss", [
            'csrf_token' => $this->csrfToken(forms\links\MarkLinkAsDismissed::class),
        ]);

        $this->assertResponseCode($response, 302, '/');
        $this->assertTrue($user->hasDismissed($link));
        $this->assertFalse($journal->hasLink($journal_link));
    }

    public function testDismissRedirectsToLoginIfNotConnected(): void
    {
        $user = UserFactory::create();
        $journal = $user->journal();
        $link = LinkFactory::create([
            'owner_id' => $user->owner()->id,
        ]);
        $journal->addLinks([$link], by: $user);

        $response = $this->appRun('POST', "/links/{$link->id}/dismiss", [
            'csrf_token' => $this->csrfToken(forms\links\MarkLinkAsDismissed::class),
        ]);

        $this->assertResponseCode($response, 302, '/login?redirect_to=%2F');
        $this->assertFalse($user->hasDismissed($link));
        $this->assertTrue($journal->hasLink($link));
    }

    public function testDismissFailsIfCsrfIsInvalid(): void
    {
        $user = $this->login();
        $journal = $user->journal();
        $link = LinkFactory::create([
            'owner_id' => $user->owner()->id,
        ]);
        $journal->addLinks([$link], by: $user);

        $response = $this->appRun('POST', "/links/{$link->id}/dismiss", [
            'csrf_token' => 'not the token',
        ]);

        $this->assertResponseCode($response, 302, '/');
        $error = utils\Notification::popError();
        $this->assertStringContainsString('A security verification failed', $error);
        $this->assertFalse($user->hasDismissed($link));
        $this->assertTrue($journal->hasLink($link));
    }

    public function testDismissFailsIfNotOwnedAndHidden(): void
    {
        $user = $this->login();
        $other_user = UserFactory::create();
        /** @var string */
        $url = $this->fake('url');
        $link = LinkFactory::create([
            'owner_id' => $other_user->owner()->id,
            'url' => $url,
            'is_hidden' => true,
        ]);

        $response = $this->appRun('POST', "/links/{$link->id}/dismiss", [
            'csrf_token' => $this->csrfToken(forms\links\MarkLinkAsDismissed::class),
        ]);

        $this->assertResponseCode($response, 403);
        $this->assertFalse($user->hasDismissed($link));
        $this->assertFalse(models\Link::existsBy([
            'user_id' => $user->id,
            'url' => $link->url,
        ]));
    }

    public function testDeleteMarksAsUnread(): void
    {
        $user = $this->login();
        $link = LinkFactory::create([
            'owner_id' => $user->owner()->id,
        ]);
        $user->markAsRead($link);

        $response = $this->appRun('POST', "/links/{$link->id}/read/delete", [
            'csrf_token' => $this->csrfToken(forms\links\MarkLinkAsUnread::class),
        ]);

        $this->assertResponseCode($response, 302, '/');
        $this->assertFalse($user->hasRead($link));
    }

    public function testDeleteDoesNotWorkWithNotOwnedLink(): void
    {
        // This is historical behaviour, but can be changed to work with
        // accessible links now.
        $user = $this->login();
        $other_user = UserFactory::create();
        $link = LinkFactory::create([
            'owner_id' => $other_user->owner()->id,
            'is_hidden' => false,
        ]);
        $user->markAsRead($link);

        $response = $this->appRun('POST', "/links/{$link->id}/read/delete", [
            'csrf_token' => $this->csrfToken(forms\links\MarkLinkAsUnread::class),
        ]);

        $this->assertResponseCode($response, 403);
        $this->assertTrue($user->hasRead($link));
    }

    public function testDeleteRedirectsToLoginIfNotConnected(): void
    {
        $user = UserFactory::create();
        $link = LinkFactory::create([
            'owner_id' => $user->owner()->id,
        ]);
        $user->markAsRead($link);

        $response = $this->appRun('POST', "/links/{$link->id}/read/delete", [
            'csrf_token' => $this->csrfToken(forms\links\MarkLinkAsUnread::class),
        ]);

        $this->assertResponseCode($response, 302, '/login?redirect_to=%2F');
        $this->assertTrue($user->hasRead($link));
    }

    public function testDeleteFailsIfCsrfIsInvalid(): void
    {
        $user = $this->login();
        $link = LinkFactory::create([
            'owner_id' => $user->owner()->id,
        ]);
        $user->markAsRead($link);

        $response = $this->appRun('POST', "/links/{$link->id}/read/delete", [
            'csrf_token' => 'not the token',
        ]);

        $this->assertResponseCode($response, 302, '/');
        $error = utils\Notification::popError();
        $this->assertStringContainsString('A security verification failed', $error);
        $this->assertTrue($user->hasRead($link));
    }
}
