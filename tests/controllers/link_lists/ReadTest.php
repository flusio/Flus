<?php

namespace App\controllers\link_lists;

use App\forms;
use App\models;
use App\utils;
use tests\factories\CollectionFactory;
use tests\factories\LinkFactory;
use tests\factories\UserFactory;

class ReadTest extends \PHPUnit\Framework\TestCase
{
    use \Minz\Tests\ApplicationHelper;
    use \Minz\Tests\CsrfHelper;
    use \Minz\Tests\InitializerHelper;
    use \Minz\Tests\ResponseAsserts;
    use \tests\FakerHelper;
    use \tests\LoginHelper;

    public function testCreateMarksLinksAsReadAndRedirects(): void
    {
        $user = $this->login();
        $journal = $user->journal();
        $link = LinkFactory::create([
            'owner_id' => $user->owner()->id,
        ]);
        $user->markAsReadLater($link);
        $journal->addLinks([$link], by: $user);

        $response = $this->appRun('POST', "/collections/{$journal->id}/read", [
            'csrf_token' => $this->csrfToken(forms\link_lists\MarkAsRead::class),
        ]);

        $this->assertResponseCode($response, 302, '/');
        $this->assertTrue($user->hasRead($link), 'The link should be read.');
        $this->assertFalse($user->hasReadLater($link), 'The link should not be to read later.');
        $this->assertFalse($journal->hasLink($link), 'The link should not be in the journal.');
    }

    public function testCreateMarksLinksAsReadFromPublicLinkList(): void
    {
        $user = $this->login();
        $other_user = UserFactory::create();
        $public_link = LinkFactory::create([
            'owner_id' => $other_user->owner()->id,
            'is_hidden' => false,
        ]);
        $hidden_link = LinkFactory::create([
            'owner_id' => $other_user->owner()->id,
            'is_hidden' => true,
        ]);
        $collection = CollectionFactory::create([
            'owner_id' => $other_user->owner()->id,
            'is_public' => true,
        ]);
        $collection->addLinks([$public_link, $hidden_link], by: $other_user);
        $referer = \Minz\Url::for('source', ['id' => $collection->id]);

        $response = $this->appRun('POST', "/collections/{$collection->id}/read", [
            'csrf_token' => $this->csrfToken(forms\link_lists\MarkAsRead::class),
        ], headers: [
            'Referer' => $referer,
        ]);

        $this->assertResponseCode($response, 302, $referer);
        $links = models\Link::listBy([
            'user_id' => $user->id,
        ]);
        $this->assertSame(1, count($links));
        $new_link = $links[0];
        $this->assertSame($public_link->url, $new_link->url);
        $origin = \Minz\Url::absoluteFor('source', ['id' => $collection->id]);
        $this->assertSame($origin, $new_link->origin);
        $this->assertTrue($user->hasRead($new_link));
    }

    public function testCreateMarksHiddenLinksAsReadIfLinkListIsShared(): void
    {
        $user = $this->login();
        $other_user = UserFactory::create();
        $link = LinkFactory::create([
            'owner_id' => $other_user->owner()->id,
            'is_hidden' => true,
        ]);
        $collection = CollectionFactory::create([
            'owner_id' => $other_user->owner()->id,
            'is_public' => true,
        ]);
        $collection->addLinks([$link], by: $other_user);
        $collection->shareWith($user, 'read');

        $response = $this->appRun('POST', "/collections/{$collection->id}/read", [
            'csrf_token' => $this->csrfToken(forms\link_lists\MarkAsRead::class),
        ]);

        $this->assertResponseCode($response, 302, '/');
        $this->assertTrue(models\Link::existsBy([
            'user_id' => $user->id,
            'url' => $link->url,
        ]));
        $this->assertTrue($user->hasRead($link), 'The link should be read.');
    }

    public function testCreateMarksLinksAsReadForSpecificDate(): void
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
        $journal->addLinks([$link1], by: $user, at: new \DateTimeImmutable('2024-03-25'));
        $journal->addLinks([$link2], by: $user, at: new \DateTimeImmutable('2024-03-26'));

        $response = $this->appRun('POST', "/collections/{$journal->id}/read", [
            'csrf_token' => $this->csrfToken(forms\link_lists\MarkAsRead::class),
            'date' => '2024-03-25',
        ]);

        $this->assertResponseCode($response, 302, '/');
        $this->assertTrue($user->hasRead($link1), 'The link should be read.');
        $this->assertFalse($journal->hasLink($link1), 'The link should not be in the journal.');
        $this->assertFalse($user->hasRead($link2), 'The link should not be read.');
        $this->assertTrue($journal->hasLink($link2), 'The link should be in the journal.');
    }

    public function testCreateMarksLinksAsReadForSpecificOrigin(): void
    {
        $user = $this->login();
        $journal = $user->journal();
        $collection1 = CollectionFactory::create();
        $collection2 = CollectionFactory::create();
        $link1 = LinkFactory::create([
            'url' => 'https://example.com/1',
            'owner_id' => $user->owner()->id,
            'source_id' => $collection1->id,
        ]);
        $link2 = LinkFactory::create([
            'url' => 'https://example.com/2',
            'owner_id' => $user->owner()->id,
            'source_id' => $collection2->id,
        ]);
        $journal->addLinks([$link1, $link2], by: $user);

        $response = $this->appRun('POST', "/collections/{$journal->id}/read", [
            'csrf_token' => $this->csrfToken(forms\link_lists\MarkAsRead::class),
            'source' => $collection1->id,
        ]);

        $this->assertResponseCode($response, 302, '/');
        $this->assertTrue($user->hasRead($link1), 'The link should be read.');
        $this->assertFalse($journal->hasLink($link1), 'The link should not be in the journal.');
        $this->assertFalse($user->hasRead($link2), 'The link should not be read.');
        $this->assertTrue($journal->hasLink($link2), 'The link should be in the journal.');
    }

    public function testCreateRedirectsToLoginIfNotConnected(): void
    {
        $user = UserFactory::create();
        $journal = $user->journal();
        $link = LinkFactory::create([
            'owner_id' => $user->owner()->id,
        ]);
        $journal->addLinks([$link], by: $user);

        $response = $this->appRun('POST', "/collections/{$journal->id}/read", [
            'csrf_token' => $this->csrfToken(forms\link_lists\MarkAsRead::class),
        ]);

        $this->assertResponseCode($response, 302, '/login?redirect_to=%2F');
        $this->assertFalse($user->hasRead($link), 'The link should not be read.');
        $this->assertTrue($journal->hasLink($link), 'The link should be in the journal.');
    }

    public function testCreateFailsIfLinkListIsInaccessible(): void
    {
        $user = $this->login();
        $other_user = UserFactory::create();
        $link = LinkFactory::create([
            'owner_id' => $other_user->owner()->id,
            'is_hidden' => false,
        ]);
        $collection = CollectionFactory::create([
            'owner_id' => $other_user->owner()->id,
            'is_public' => false,
        ]);
        $collection->addLinks([$link], by: $other_user);

        $response = $this->appRun('POST', "/collections/{$collection->id}/read", [
            'csrf_token' => $this->csrfToken(forms\link_lists\MarkAsRead::class),
        ]);

        $this->assertResponseCode($response, 403);
        $this->assertFalse($user->hasRead($link), 'The link should not be read.');
    }

    public function testCreateFailsIfJournalIsOwnedByAnotherUser(): void
    {
        $user = $this->login();
        $other_user = UserFactory::create();
        $journal = $other_user->journal();
        $link = LinkFactory::create([
            'owner_id' => $other_user->owner()->id,
            'is_hidden' => false,
        ]);
        $journal->addLinks([$link], by: $other_user);

        $response = $this->appRun('POST', "/collections/{$journal->id}/read", [
            'csrf_token' => $this->csrfToken(forms\link_lists\MarkAsRead::class),
        ]);

        $this->assertResponseCode($response, 403);
        $this->assertFalse($user->hasRead($link), 'The link should not be read.');
        $this->assertTrue($journal->hasLink($link), 'The link should still be in the journal.');
    }

    public function testCreateFailsIfCsrfIsInvalid(): void
    {
        $user = $this->login();
        $journal = $user->journal();
        $link = LinkFactory::create([
            'owner_id' => $user->owner()->id,
        ]);
        $journal->addLinks([$link], by: $user);

        $response = $this->appRun('POST', "/collections/{$journal->id}/read", [
            'csrf_token' => 'not the token',
        ]);

        $this->assertResponseCode($response, 302, '/');
        $error = utils\Notification::popError();
        $this->assertStringContainsString('A security verification failed', $error);
        $this->assertFalse($user->hasRead($link), 'The link should not be read.');
        $this->assertTrue($journal->hasLink($link), 'The link should be in the journal.');
    }

    public function testLaterMarksJournalLinksToReadLaterAndRedirects(): void
    {
        $user = $this->login();
        $journal = $user->journal();
        $link = LinkFactory::create([
            'owner_id' => $user->owner()->id,
        ]);
        $journal->addLinks([$link], by: $user);

        $response = $this->appRun('POST', "/collections/{$journal->id}/read/later", [
            'csrf_token' => $this->csrfToken(forms\link_lists\MarkAsReadLater::class),
        ]);

        $this->assertResponseCode($response, 302, '/');
        $this->assertTrue($user->hasReadLater($link), 'The link should be to read later.');
        $this->assertFalse($journal->hasLink($link), 'The link should not be in the journal.');
    }

    public function testLaterMarksLinksToReadLaterFromPublicLinkList(): void
    {
        $user = $this->login();
        $other_user = UserFactory::create();
        $public_link = LinkFactory::create([
            'owner_id' => $other_user->owner()->id,
            'is_hidden' => false,
        ]);
        $hidden_link = LinkFactory::create([
            'owner_id' => $other_user->owner()->id,
            'is_hidden' => true,
        ]);
        $collection = CollectionFactory::create([
            'owner_id' => $other_user->owner()->id,
            'is_public' => true,
        ]);
        $collection->addLinks([$public_link, $hidden_link], by: $other_user);
        $referer = \Minz\Url::for('source', ['id' => $collection->id]);

        $response = $this->appRun('POST', "/collections/{$collection->id}/read/later", [
            'csrf_token' => $this->csrfToken(forms\link_lists\MarkAsReadLater::class),
        ], headers: [
            'Referer' => $referer,
        ]);

        $this->assertResponseCode($response, 302, $referer);
        $links = models\Link::listBy([
            'user_id' => $user->id,
        ]);
        $this->assertSame(1, count($links));
        $new_link = $links[0];
        $origin = \Minz\Url::absoluteFor('source', ['id' => $collection->id]);
        $this->assertSame($origin, $new_link->origin);
        $this->assertTrue($user->hasReadLater($new_link), 'The link should be to read later.');
    }

    public function testLaterMarksHiddenLinksToReadLaterIfLinkListIsShared(): void
    {
        $user = $this->login();
        $other_user = UserFactory::create();
        $link = LinkFactory::create([
            'owner_id' => $other_user->owner()->id,
            'is_hidden' => true,
        ]);
        $collection = CollectionFactory::create([
            'owner_id' => $other_user->owner()->id,
        ]);
        $collection->addLinks([$link], by: $other_user);
        $collection->shareWith($user, 'read');

        $response = $this->appRun('POST', "/collections/{$collection->id}/read/later", [
            'csrf_token' => $this->csrfToken(forms\link_lists\MarkAsReadLater::class),
        ]);

        $this->assertResponseCode($response, 302, '/');
        $this->assertTrue(models\Link::existsBy([
            'user_id' => $user->id,
            'url' => $link->url,
        ]));
        $this->assertTrue($user->hasReadLater($link), 'The link should be to read later.');
    }

    public function testLaterMarksJournalLinksToReadLaterForSpecificDate(): void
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
        $journal->addLinks([$link1], by: $user, at: new \DateTimeImmutable('2024-03-25'));
        $journal->addLinks([$link2], by: $user, at: new \DateTimeImmutable('2024-03-26'));

        $response = $this->appRun('POST', "/collections/{$journal->id}/read/later", [
            'csrf_token' => $this->csrfToken(forms\link_lists\MarkAsReadLater::class),
            'date' => '2024-03-25',
        ]);

        $this->assertResponseCode($response, 302, '/');
        $this->assertTrue($user->hasReadLater($link1), 'The link should be to read later.');
        $this->assertFalse($journal->hasLink($link1), 'The link should not be in the journal.');
        $this->assertFalse($user->hasReadLater($link2), 'The link should not be to read later.');
        $this->assertTrue($journal->hasLink($link2), 'The link should be in the journal.');
    }

    public function testLaterMarksJournalLinksToReadLaterForSpecificOrigin(): void
    {
        $user = $this->login();
        $journal = $user->journal();
        $collection1 = CollectionFactory::create();
        $collection2 = CollectionFactory::create();
        $link1 = LinkFactory::create([
            'url' => 'https://example.com/1',
            'owner_id' => $user->owner()->id,
            'source_id' => $collection1->id,
        ]);
        $link2 = LinkFactory::create([
            'url' => 'https://example.com/2',
            'owner_id' => $user->owner()->id,
            'source_id' => $collection2->id,
        ]);
        $journal->addLinks([$link1, $link2], by: $user);

        $response = $this->appRun('POST', "/collections/{$journal->id}/read/later", [
            'csrf_token' => $this->csrfToken(forms\link_lists\MarkAsReadLater::class),
            'source' => $collection1->id,
        ]);

        $this->assertResponseCode($response, 302, '/');
        $this->assertTrue($user->hasReadLater($link1), 'The link should be to read later.');
        $this->assertFalse($journal->hasLink($link1), 'The link should not be in the journal.');
        $this->assertFalse($user->hasReadLater($link2), 'The link should not be to read later.');
        $this->assertTrue($journal->hasLink($link2), 'The link should be in the journal.');
    }

    public function testLaterRedirectsToLoginIfNotConnected(): void
    {
        $user = UserFactory::create();
        $journal = $user->journal();
        $link = LinkFactory::create([
            'owner_id' => $user->owner()->id,
        ]);
        $journal->addLinks([$link], by: $user);

        $response = $this->appRun('POST', "/collections/{$journal->id}/read/later", [
            'csrf_token' => $this->csrfToken(forms\link_lists\MarkAsReadLater::class),
        ]);

        $this->assertResponseCode($response, 302, '/login?redirect_to=%2F');
        $this->assertFalse($user->hasReadLater($link), 'The link should not be to read later.');
        $this->assertTrue($journal->hasLink($link), 'The link should be in the journal.');
    }

    public function testLaterFailsIfLinkListIsInaccessible(): void
    {
        $user = $this->login();
        $other_user = UserFactory::create();
        $link = LinkFactory::create([
            'owner_id' => $other_user->owner()->id,
            'is_hidden' => false,
        ]);
        $collection = CollectionFactory::create([
            'owner_id' => $other_user->owner()->id,
            'is_public' => false,
        ]);
        $collection->addLinks([$link], by: $other_user);

        $response = $this->appRun('POST', "/collections/{$collection->id}/read/later", [
            'csrf_token' => $this->csrfToken(forms\link_lists\MarkAsReadLater::class),
        ]);

        $this->assertResponseCode($response, 403);
        $this->assertFalse($user->hasReadLater($link), 'The link should not be to read later.');
    }

    public function testLaterFailsIfCsrfIsInvalid(): void
    {
        $user = $this->login();
        $journal = $user->journal();
        $link = LinkFactory::create([
            'owner_id' => $user->owner()->id,
        ]);
        $journal->addLinks([$link], by: $user);

        $response = $this->appRun('POST', "/collections/{$journal->id}/read/later", [
            'csrf_token' => 'not the token',
        ]);

        $this->assertResponseCode($response, 302, '/');
        $error = utils\Notification::popError();
        $this->assertStringContainsString('A security verification failed', $error);
        $this->assertFalse($user->hasReadLater($link), 'The link should not be to read later.');
        $this->assertTrue($journal->hasLink($link), 'The link should be in the journal.');
    }

    public function testDismissMarksJournalLinksToBeDismissedAndRedirects(): void
    {
        $user = $this->login();
        $journal = $user->journal();
        $link = LinkFactory::create([
            'owner_id' => $user->owner()->id,
        ]);
        $journal->addLinks([$link], by: $user);

        $response = $this->appRun('POST', "/collections/{$journal->id}/dismiss", [
            'csrf_token' => $this->csrfToken(forms\link_lists\MarkAsDismissed::class),
        ]);

        $this->assertResponseCode($response, 302, '/');
        $this->assertTrue($user->hasDismissed($link), 'The link should be has been dismissed.');
        $this->assertFalse($journal->hasLink($link), 'The link should not be in the journal.');
    }

    public function testDismissMarksLinksToBeDismissedFromPublicLinkList(): void
    {
        $user = $this->login();
        $other_user = UserFactory::create();
        $public_link = LinkFactory::create([
            'url' => 'https://example.com/1',
            'owner_id' => $other_user->owner()->id,
            'is_hidden' => false,
        ]);
        $hidden_link = LinkFactory::create([
            'url' => 'https://example.com/2',
            'owner_id' => $other_user->owner()->id,
            'is_hidden' => true,
        ]);
        $collection = CollectionFactory::create([
            'owner_id' => $other_user->owner()->id,
            'is_public' => true,
        ]);
        $collection->addLinks([$public_link, $hidden_link], by: $other_user);

        $response = $this->appRun('POST', "/collections/{$collection->id}/dismiss", [
            'csrf_token' => $this->csrfToken(forms\link_lists\MarkAsDismissed::class),
        ]);

        $this->assertResponseCode($response, 302, '/');
        $this->assertTrue($user->hasDismissed($public_link), 'The link should has been dismissed.');
        $this->assertFalse($user->hasDismissed($hidden_link), 'The link should not has been dismissed.');
        // Links are not copied in case of dismissing.
        $this->assertSame(0, models\Link::countBy([
            'user_id' => $user->id,
        ]));
    }

    public function testDismissMarksHiddenLinksToBeDismissedIfLinkListIsShared(): void
    {
        $user = $this->login();
        $other_user = UserFactory::create();
        $link = LinkFactory::create([
            'owner_id' => $other_user->owner()->id,
            'is_hidden' => true,
        ]);
        $collection = CollectionFactory::create([
            'owner_id' => $other_user->owner()->id,
            'is_public' => true,
        ]);
        $collection->addLinks([$link], by: $other_user);
        $collection->shareWith($user, 'read');

        $response = $this->appRun('POST', "/collections/{$collection->id}/dismiss", [
            'csrf_token' => $this->csrfToken(forms\link_lists\MarkAsDismissed::class),
        ]);

        $this->assertResponseCode($response, 302, '/');
        $this->assertTrue($user->hasDismissed($link), 'The link should has been dismissed.');
        // Link is not copied in case of dismissing.
        $this->assertFalse(models\Link::existsBy([
            'user_id' => $user->id,
            'url' => $link->url,
        ]));
    }

    public function testDismissMarksJournalLinksToBeDismissedForSpecificDate(): void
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
        $journal->addLinks([$link1], by: $user, at: new \DateTimeImmutable('2024-03-25'));
        $journal->addLinks([$link2], by: $user, at: new \DateTimeImmutable('2024-03-26'));

        $response = $this->appRun('POST', "/collections/{$journal->id}/dismiss", [
            'csrf_token' => $this->csrfToken(forms\link_lists\MarkAsDismissed::class),
            'date' => '2024-03-25',
        ]);

        $this->assertResponseCode($response, 302, '/');
        $this->assertTrue($user->hasDismissed($link1), 'The link should has been dismissed.');
        $this->assertFalse($journal->hasLink($link1), 'The link should not be in the journal.');
        $this->assertFalse($user->hasDismissed($link2), 'The link should not has been dismissed.');
        $this->assertTrue($journal->hasLink($link2), 'The link should be in the journal.');
    }

    public function testDismissMarksJournalLinksToBeDismissedForSpecificOrigin(): void
    {
        $user = $this->login();
        $journal = $user->journal();
        $collection1 = CollectionFactory::create();
        $collection2 = CollectionFactory::create();
        $link1 = LinkFactory::create([
            'url' => 'https://example.com/1',
            'owner_id' => $user->owner()->id,
            'source_id' => $collection1->id,
        ]);
        $link2 = LinkFactory::create([
            'url' => 'https://example.com/2',
            'owner_id' => $user->owner()->id,
            'source_id' => $collection2->id,
        ]);
        $journal->addLinks([$link1, $link2], by: $user);

        $response = $this->appRun('POST', "/collections/{$journal->id}/dismiss", [
            'csrf_token' => $this->csrfToken(forms\link_lists\MarkAsDismissed::class),
            'source' => $collection1->id,
        ]);

        $this->assertResponseCode($response, 302, '/');
        $this->assertTrue($user->hasDismissed($link1), 'The link should has been dismissed.');
        $this->assertFalse($journal->hasLink($link1), 'The link should not be in the journal.');
        $this->assertFalse($user->hasDismissed($link2), 'The link should not has been dismissed.');
        $this->assertTrue($journal->hasLink($link2), 'The link should be in the journal.');
    }

    public function testDismissRedirectsToLoginIfNotConnected(): void
    {
        $user = UserFactory::create();
        $journal = $user->journal();
        $link = LinkFactory::create([
            'owner_id' => $user->owner()->id,
        ]);
        $journal->addLinks([$link], by: $user);

        $response = $this->appRun('POST', "/collections/{$journal->id}/dismiss", [
            'csrf_token' => $this->csrfToken(forms\link_lists\MarkAsDismissed::class),
        ]);

        $this->assertResponseCode($response, 302, '/login?redirect_to=%2F');
        $this->assertFalse($user->hasDismissed($link), 'The link should not has been dismissed.');
        $this->assertTrue($journal->hasLink($link), 'The link should be in the journal.');
    }

    public function testDismissFailsIfLinkListIsInaccessible(): void
    {
        $user = $this->login();
        $other_user = UserFactory::create();
        $link = LinkFactory::create([
            'owner_id' => $other_user->owner()->id,
            'is_hidden' => false,
        ]);
        $collection = CollectionFactory::create([
            'owner_id' => $other_user->owner()->id,
            'is_public' => false,
        ]);
        $collection->addLinks([$link], by: $other_user);

        $response = $this->appRun('POST', "/collections/{$collection->id}/dismiss", [
            'csrf_token' => $this->csrfToken(forms\link_lists\MarkAsDismissed::class),
        ]);

        $this->assertResponseCode($response, 403);
        $this->assertFalse($user->hasDismissed($link), 'The link should not has been dismissed.');
    }

    public function testDismissFailsIfCsrfIsInvalid(): void
    {
        $user = $this->login();
        $journal = $user->journal();
        $link = LinkFactory::create([
            'owner_id' => $user->owner()->id,
        ]);
        $journal->addLinks([$link], by: $user);

        $response = $this->appRun('POST', "/collections/{$journal->id}/dismiss", [
            'csrf_token' => 'not the token',
        ]);

        $this->assertResponseCode($response, 302, '/');
        $error = utils\Notification::popError();
        $this->assertStringContainsString('A security verification failed', $error);
        $this->assertFalse($user->hasDismissed($link), 'The link should not has been dismissed.');
        $this->assertTrue($journal->hasLink($link), 'The link should be in the journal.');
    }
}
