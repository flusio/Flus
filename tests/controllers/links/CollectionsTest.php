<?php

namespace App\controllers\links;

use App\forms;
use App\models;
use tests\factories\CollectionFactory;
use tests\factories\CollectionShareFactory;
use tests\factories\FeedFactory;
use tests\factories\FeedLinkFactory;
use tests\factories\LinkFactory;
use tests\factories\OrganisationFactory;
use tests\factories\StreamFactory;
use tests\factories\UserFactory;

class CollectionsTest extends \PHPUnit\Framework\TestCase
{
    use \Minz\Tests\ApplicationHelper;
    use \Minz\Tests\CsrfHelper;
    use \Minz\Tests\InitializerHelper;
    use \Minz\Tests\ResponseAsserts;
    use \tests\FakerHelper;
    use \tests\LoginHelper;

    public function testIndexRendersCorrectly(): void
    {
        $user = $this->login();
        /** @var string */
        $collection_name = $this->fake('words', 3, true);
        $link = LinkFactory::create([
            'owner_id' => $user->owner()->id,
        ]);
        $collection_1 = CollectionFactory::create([
            'owner_id' => $user->owner()->id,
        ]);
        CollectionFactory::create([
            'owner_id' => $user->owner()->id,
            'name' => $collection_name,
        ]);
        $collection_1->addLinks([$link], by: $user);

        $response = $this->appRun('GET', "/links/{$link->id}/collections");

        $this->assertResponseCode($response, 200);
        $this->assertResponseContains($response, $collection_name);
        $this->assertResponseTemplateName($response, 'links/collections/index.html.twig');
    }

    public function testIndexRendersCorrectlyWhenMarkAsReadIsSet(): void
    {
        $user = $this->login();
        $link = LinkFactory::create([
            'owner_id' => $user->owner()->id,
        ]);

        $response = $this->appRun('GET', "/links/{$link->id}/collections", [
            'mark_as_read' => '1',
        ]);

        $this->assertResponseCode($response, 200);
        $this->assertResponseContains($response, 'Store the link and mark as read');
    }

    public function testIndexRendersExistingLink(): void
    {
        $user = $this->login();
        $other_user = UserFactory::create();
        /** @var string */
        $url = $this->fake('url');
        $link_not_owned = LinkFactory::create([
            'owner_id' => $other_user->owner()->id,
            'url' => $url,
            'title' => 'The link of the other user',
            'is_hidden' => false,
        ]);
        $link_owned = LinkFactory::create([
            'owner_id' => $user->owner()->id,
            'url' => $url,
            'title' => 'The link of the user',
        ]);
        $collection_not_owned = CollectionFactory::create([
            'owner_id' => $other_user->owner()->id,
            'is_public' => true,
        ]);
        $collection_owned = CollectionFactory::create([
            'owner_id' => $user->owner()->id,
        ]);
        $collection_not_owned->addLinks([$link_not_owned], by: $other_user);
        $collection_owned->addLinks([$link_owned], by: $user);

        $response = $this->appRun('GET', "/links/{$link_not_owned->id}/collections");

        $this->assertResponseCode($response, 200);
        $this->assertResponseTemplateName($response, 'links/collections/index.html.twig');
        $this->assertResponseContains($response, 'The link of the user');
        $this->assertResponseNotContains($response, 'The link of the other user');
    }

    public function testIndexRendersIfUrlAddedByAnotherUserInCollectionOwned(): void
    {
        $user = $this->login();
        $other_user = UserFactory::create();
        /** @var string */
        $url = $this->fake('url');
        $link = LinkFactory::create([
            'owner_id' => $user->owner()->id,
            'url' => $url,
        ]);
        $collection = CollectionFactory::create([
            'owner_id' => $user->owner()->id,
        ]);
        $other_link = LinkFactory::create([
            'owner_id' => $other_user->owner()->id,
            'url' => $url,
        ]);
        $collection->addLinks([$other_link], by: $other_user);
        CollectionShareFactory::create([
            'user_id' => $other_user->id,
            'collection_id' => $collection->id,
            'type' => 'write',
        ]);

        $response = $this->appRun('GET', "/links/{$link->id}/collections");

        $this->assertResponseCode($response, 200);
        $this->assertResponseContains($response, $other_link->id);
    }

    public function testIndexRendersIfUrlAddedByOwnerInCollectionWithWriteAccess(): void
    {
        $user = $this->login();
        $other_user = UserFactory::create();
        /** @var string */
        $url = $this->fake('url');
        $link = LinkFactory::create([
            'owner_id' => $user->owner()->id,
            'url' => $url,
        ]);
        $collection = CollectionFactory::create([
            'owner_id' => $other_user->owner()->id,
        ]);
        $owner_link = LinkFactory::create([
            'owner_id' => $other_user->owner()->id,
            'url' => $url,
        ]);
        $collection->addLinks([$owner_link], by: $other_user);
        CollectionShareFactory::create([
            'user_id' => $user->id,
            'collection_id' => $collection->id,
            'type' => 'write',
        ]);

        $response = $this->appRun('GET', "/links/{$link->id}/collections");

        $this->assertResponseCode($response, 200);
        $this->assertResponseContains($response, $owner_link->id);
    }

    public function testIndexRendersCollectionSharedWithWriteAccess(): void
    {
        $user = $this->login();
        $other_user = UserFactory::create();
        $link = LinkFactory::create([
            'owner_id' => $user->owner()->id,
        ]);
        $collection = CollectionFactory::create([
            'owner_id' => $other_user->owner()->id,
        ]);
        CollectionShareFactory::create([
            'collection_id' => $collection->id,
            'user_id' => $user->id,
            'type' => 'write',
        ]);

        $response = $this->appRun('GET', "/links/{$link->id}/collections");

        $this->assertResponseCode($response, 200);
        $this->assertResponseContains($response, $collection->id);
    }

    public function testIndexDoesNotCopyNotOwnedAndAccessibleLinks(): void
    {
        $user = $this->login();
        $other_user = UserFactory::create();
        /** @var string */
        $collection_name = $this->fake('words', 3, true);
        /** @var string */
        $url = $this->fake('url');
        $link = LinkFactory::create([
            'owner_id' => $other_user->owner()->id,
            'is_hidden' => false,
            'url' => $url,
        ]);
        $collection = CollectionFactory::create([
            'owner_id' => $other_user->owner()->id,
            'is_public' => true,
            'name' => $collection_name,
        ]);
        $collection->addLinks([$link], by: $other_user);

        $response = $this->appRun('GET', "/links/{$link->id}/collections");

        $this->assertResponseCode($response, 200);
        $this->assertResponseNotContains($response, $collection_name);
        $new_link = models\Link::findBy([
            'user_id' => $user->id,
            'url' => $url,
        ]);
        $this->assertNull($new_link);
    }

    public function testIndexDoesNotRenderCollectionSharedWithReadAccess(): void
    {
        $user = $this->login();
        $other_user = UserFactory::create();
        $link = LinkFactory::create([
            'owner_id' => $user->owner()->id,
        ]);
        $collection = CollectionFactory::create([
            'owner_id' => $other_user->owner()->id,
        ]);
        CollectionShareFactory::create([
            'collection_id' => $collection->id,
            'user_id' => $user->id,
            'type' => 'read',
        ]);

        $response = $this->appRun('GET', "/links/{$link->id}/collections");

        $this->assertResponseCode($response, 200);
        $this->assertResponseNotContains($response, $collection->id);
    }

    public function testIndexRendersCollectionsOfOrganisation(): void
    {
        $user = $this->login();
        $organisation = OrganisationFactory::create([
            'name' => 'Acme Corp',
        ]);
        $organisation->addMember($user, 'member', 'support');
        $team_owner = $organisation->defaultTeam()->owner();
        $link = LinkFactory::create([
            'owner_id' => $user->owner()->id,
            'url' => 'https://example.org/report',
        ]);
        CollectionFactory::create([
            'owner_id' => $user->owner()->id,
            'name' => 'Personal reports',
        ]);
        CollectionFactory::create([
            'owner_id' => $team_owner->id,
            'name' => 'Team reports',
        ]);

        $response = $this->appRun('GET', "/links/{$link->id}/collections", [
            'owner_id' => $team_owner->id,
        ]);

        $this->assertResponseCode($response, 200);
        $this->assertResponseContains($response, 'Acme Corp');
        $this->assertResponseContains($response, 'Team reports');
        $this->assertResponseNotContains($response, 'Personal reports');
        // The link is not copied to the organisation until the form is submitted
        $this->assertSame(1, models\Link::count());
    }

    public function testIndexRendersPersonalCollectionsIfOwnerIsUnknown(): void
    {
        $user = $this->login();
        $link = LinkFactory::create([
            'owner_id' => $user->owner()->id,
            'url' => 'https://example.org/report',
        ]);
        CollectionFactory::create([
            'owner_id' => $user->owner()->id,
            'name' => 'Personal reports',
        ]);

        $response = $this->appRun('GET', "/links/{$link->id}/collections", [
            'owner_id' => 'not-an-id',
        ]);

        $this->assertResponseCode($response, 200);
        $this->assertResponseContains($response, 'Personal reports');
    }

    public function testIndexRendersPersonalCollectionsIfUserIsNotMemberOfOrganisation(): void
    {
        $user = $this->login();
        $organisation = OrganisationFactory::create([
            'name' => 'Acme Corp',
        ]);
        $team_owner = $organisation->defaultTeam()->owner();
        $link = LinkFactory::create([
            'owner_id' => $user->owner()->id,
            'url' => 'https://example.org/report',
        ]);
        CollectionFactory::create([
            'owner_id' => $user->owner()->id,
            'name' => 'Personal reports',
        ]);
        CollectionFactory::create([
            'owner_id' => $team_owner->id,
            'name' => 'Team reports',
        ]);

        $response = $this->appRun('GET', "/links/{$link->id}/collections", [
            'owner_id' => $team_owner->id,
        ]);

        $this->assertResponseCode($response, 200);
        $this->assertResponseContains($response, 'Personal reports');
        $this->assertResponseNotContains($response, 'Team reports');
        $this->assertResponseNotContains($response, 'Acme Corp');
    }

    public function testIndexRedirectsIfNotConnected(): void
    {
        $user = UserFactory::create();
        $link = LinkFactory::create([
            'owner_id' => $user->owner()->id,
        ]);

        $response = $this->appRun('GET', "/links/{$link->id}/collections");

        $this->assertResponseCode($response, 302, "/login?redirect_to=%2Flinks%2F{$link->id}%2Fcollections");
    }

    public function testIndexFailsIfLinkIsNotAccessible(): void
    {
        $this->login();
        $other_user = UserFactory::create();
        $link = LinkFactory::create([
            'owner_id' => $other_user->owner()->id,
            'is_hidden' => true,
        ]);

        $response = $this->appRun('GET', "/links/{$link->id}/collections");

        $this->assertResponseCode($response, 403);
    }

    public function testUpdateChangesCollectionsAndRedirects(): void
    {
        $user = $this->login();
        /** @var bool */
        $is_hidden = $this->fake('boolean');
        $link = LinkFactory::create([
            'owner_id' => $user->owner()->id,
        ]);
        $collection_1 = CollectionFactory::create([
            'owner_id' => $user->owner()->id,
        ]);
        $collection_2 = CollectionFactory::create([
            'owner_id' => $user->owner()->id,
        ]);
        $collection_1->addLinks([$link], by: $user);

        $response = $this->appRun('POST', "/links/{$link->id}/collections", [
            'csrf_token' => $this->csrfToken(forms\links\EditLinkCollections::class),
            'collection_ids' => [$collection_2->id],
            'is_hidden' => $is_hidden,
        ]);

        $this->assertResponseCode($response, 302, "/links/{$link->id}/collections");
        $this->assertFalse($collection_1->hasLink($link));
        $this->assertTrue($collection_2->hasLink($link));
        $this->assertSame($user->id, $collection_2->linkAddedBy($link)?->id);
        $link = $link->reload();
        $this->assertSame($is_hidden, $link->is_hidden);
    }

    public function testUpdateRemovesLinkFromCollectionsIfNoneIsSelected(): void
    {
        $user = $this->login();
        $link = LinkFactory::create([
            'owner_id' => $user->owner()->id,
        ]);
        $collection = CollectionFactory::create([
            'owner_id' => $user->owner()->id,
        ]);
        $collection->addLinks([$link], by: $user);

        $response = $this->appRun('POST', "/links/{$link->id}/collections", [
            'csrf_token' => $this->csrfToken(forms\links\EditLinkCollections::class),
            // Browsers don't send collection_ids when nothing is selected
        ]);

        $this->assertResponseCode($response, 302, "/links/{$link->id}/collections");
        $this->assertFalse($collection->hasLink($link));
    }

    public function testUpdateDoesNotRemoveFromJournal(): void
    {
        $user = $this->login();
        $journal = $user->journal();
        $link = LinkFactory::create([
            'owner_id' => $user->owner()->id,
        ]);
        $collection = CollectionFactory::create([
            'owner_id' => $user->owner()->id,
        ]);
        $journal->addLinks([$link], by: $user);

        $response = $this->appRun('POST', "/links/{$link->id}/collections", [
            'csrf_token' => $this->csrfToken(forms\links\EditLinkCollections::class),
            'collection_ids' => [$collection->id],
        ]);

        $this->assertResponseCode($response, 302, "/links/{$link->id}/collections");
        $this->assertTrue($collection->hasLink($link));
        $this->assertTrue($journal->hasLink($link));
    }

    public function testUpdateCreatesNote(): void
    {
        $user = $this->login();
        $link = LinkFactory::create([
            'owner_id' => $user->owner()->id,
        ]);
        $collection = CollectionFactory::create([
            'owner_id' => $user->owner()->id,
        ]);
        /** @var string */
        $content = $this->fake('sentence');

        $response = $this->appRun('POST', "/links/{$link->id}/collections", [
            'csrf_token' => $this->csrfToken(forms\links\EditLinkCollections::class),
            'collection_ids' => [$collection->id],
            'content' => $content,
        ]);

        $this->assertResponseCode($response, 302, "/links/{$link->id}/collections");
        $this->assertSame(1, models\Note::count());
        $note = models\Note::take();
        $this->assertNotNull($note);
        $this->assertSame($content, $note->content);
        $this->assertSame($user->id, $note->user_id);
        $this->assertSame($link->id, $note->link_id);
    }

    public function testUpdateChangesTags(): void
    {
        $user = $this->login();
        $link = LinkFactory::create([
            'owner_id' => $user->owner()->id,
            'tags' => [],
        ]);
        $collection = CollectionFactory::create([
            'owner_id' => $user->owner()->id,
        ]);
        $content = '#foo #Bar';

        $this->appRun('POST', "/links/{$link->id}/collections", [
            'csrf_token' => $this->csrfToken(forms\links\EditLinkCollections::class),
            'collection_ids' => [$collection->id],
            'content' => $content,
        ]);

        $link = $link->reload();
        $this->assertEquals(['foo' => 'foo', 'bar' => 'Bar'], $link->tags);
    }

    public function testUpdateCanMarkAsRead(): void
    {
        $user = $this->login();
        $journal = $user->journal();
        $link = LinkFactory::create([
            'owner_id' => $user->owner()->id,
        ]);
        $collection = CollectionFactory::create([
            'owner_id' => $user->owner()->id,
        ]);
        $user->markAsReadLater($link);
        $collection->addLinks([$link], by: $user);

        $response = $this->appRun('POST', "/links/{$link->id}/collections", [
            'csrf_token' => $this->csrfToken(forms\links\EditLinkCollections::class),
            'collection_ids' => [$collection->id],
            'mark_as_read' => '1',
        ]);

        $this->assertResponseCode($response, 302, "/links/{$link->id}/collections");
        $this->assertTrue($user->hasRead($link));
        $this->assertFalse($user->hasReadLater($link));
        $this->assertFalse($journal->hasLink($link));
    }

    public function testUpdateCopiesNotOwnedAndAccessibleLinks(): void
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
        $other_collection = CollectionFactory::create([
            'owner_id' => $other_user->owner()->id,
            'is_public' => true,
        ]);
        $owned_collection = CollectionFactory::create([
            'owner_id' => $user->owner()->id,
        ]);
        $other_collection->addLinks([$link], by: $other_user);
        $from = \Minz\Url::for('source', ['id' => $other_collection->id]);

        $response = $this->appRun('POST', "/links/{$link->id}/collections", [
            'csrf_token' => $this->csrfToken(forms\links\EditLinkCollections::class),
            'collection_ids' => [$owned_collection->id],
        ], headers: [
            'Referer' => $from,
        ]);

        $this->assertResponseCode($response, 302, $from);
        // The initial link didn't change collections
        $this->assertTrue($other_collection->hasLink($link));
        $this->assertFalse($owned_collection->hasLink($link));
        // But a new link exists, attached to the owned collection
        $collection_links = $owned_collection->links();
        $this->assertSame(1, count($collection_links));
        $new_link = $collection_links[0];
        $this->assertSame($user->id, $new_link->user_id);
        $this->assertSame($url, $new_link->url);
        $origin = \Minz\Url::absoluteFor('source', ['id' => $other_collection->id]);
        $this->assertSame($origin, $new_link->origin);
        $this->assertFalse($other_collection->hasLink($new_link));
        $this->assertTrue($owned_collection->hasLink($new_link));
    }

    public function testUpdateCopiesLinksOfOrganisation(): void
    {
        $user = $this->login();
        $organisation = OrganisationFactory::create();
        $organisation->addMember($user, 'member', 'support');
        $team_owner = $organisation->defaultTeam()->owner();
        /** @var string */
        $url = $this->fake('url');
        $link = LinkFactory::create([
            'owner_id' => $team_owner->id,
            'url' => $url,
            'is_hidden' => false,
        ]);
        $team_collection = CollectionFactory::create([
            'owner_id' => $team_owner->id,
            'is_public' => false,
        ]);
        $owned_collection = CollectionFactory::create([
            'owner_id' => $user->owner()->id,
        ]);
        $team_collection->addLinks([$link], by: $user);
        $from = \Minz\Url::for('source', ['id' => $team_collection->id]);

        $response = $this->appRun('POST', "/links/{$link->id}/collections", [
            'csrf_token' => $this->csrfToken(forms\links\EditLinkCollections::class),
            'collection_ids' => [$owned_collection->id],
        ], headers: [
            'Referer' => $from,
        ]);

        $this->assertResponseCode($response, 302, $from);
        // The link of the organisation didn't change collections
        $this->assertTrue($team_collection->hasLink($link));
        $this->assertFalse($owned_collection->hasLink($link));
        // But the user has a copy of the link in their collection
        $collection_links = $owned_collection->links();
        $this->assertSame(1, count($collection_links));
        $new_link = $collection_links[0];
        $this->assertSame($user->owner()->id, $new_link->owner_id);
        $this->assertSame($url, $new_link->url);
        $origin = \Minz\Url::absoluteFor('source', ['id' => $team_collection->id]);
        $this->assertSame($origin, $new_link->origin);
    }

    public function testUpdateSetsOriginFromTheSource(): void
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
        $owned_collection = CollectionFactory::create([
            'owner_id' => $user->owner()->id,
        ]);
        $source->addLinks([$link], by: null);
        $stream->addSource($source);
        $from = \Minz\Url::for('stream', ['id' => $stream->id]);

        $response = $this->appRun('POST', "/links/{$link->id}/collections", [
            'csrf_token' => $this->csrfToken(forms\links\EditLinkCollections::class),
            'collection_ids' => [$owned_collection->id],
            'source' => $source->id,
        ], headers: [
            'Referer' => $from,
        ]);

        $this->assertResponseCode($response, 302, $from);
        $collection_links = $owned_collection->links();
        $this->assertSame(1, count($collection_links));
        $new_link = $collection_links[0];
        $this->assertSame($user->id, $new_link->user_id);
        $this->assertSame($url, $new_link->url);
        $this->assertSame($source->id, $new_link->source_id);
        $origin = \Minz\Url::absoluteFor('source', ['id' => $source->id]);
        $this->assertSame($origin, $new_link->origin);
    }

    public function testUpdateKeepsTheOriginOfAnAlreadyOwnedLink(): void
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
        $other_collection = CollectionFactory::create([
            'owner_id' => $other_user->owner()->id,
            'is_public' => true,
        ]);
        $origin = 'https://example.com';
        $owned_link = LinkFactory::create([
            'owner_id' => $user->owner()->id,
            'url' => $url,
            'origin' => $origin,
        ]);
        $owned_collection = CollectionFactory::create([
            'owner_id' => $user->owner()->id,
        ]);
        $other_collection->addLinks([$link], by: $other_user);
        $from = \Minz\Url::for('source', ['id' => $other_collection->id]);

        $response = $this->appRun('POST', "/links/{$link->id}/collections", [
            'csrf_token' => $this->csrfToken(forms\links\EditLinkCollections::class),
            'collection_ids' => [$owned_collection->id],
        ], headers: [
            'Referer' => $from,
        ]);

        $this->assertResponseCode($response, 302, $from);
        $owned_link = $owned_link->reload();
        $this->assertSame($origin, $owned_link->origin);
        $this->assertTrue($owned_collection->hasLink($owned_link));
    }

    public function testUpdateWorksIfCollectionIsSharedWithWriteAccess(): void
    {
        $user = $this->login();
        $other_user = UserFactory::create();
        $link = LinkFactory::create([
            'owner_id' => $user->owner()->id,
        ]);
        $collection = CollectionFactory::create([
            'owner_id' => $other_user->owner()->id,
        ]);
        CollectionShareFactory::create([
            'collection_id' => $collection->id,
            'user_id' => $user->id,
            'type' => 'write',
        ]);

        $response = $this->appRun('POST', "/links/{$link->id}/collections", [
            'csrf_token' => $this->csrfToken(forms\links\EditLinkCollections::class),
            'collection_ids' => [$collection->id],
        ]);

        $this->assertResponseCode($response, 302, "/links/{$link->id}/collections");
        $this->assertTrue($collection->hasLink($link));
    }

    public function testUpdateCanCreateCollections(): void
    {
        $user = $this->login();
        /** @var string */
        $collection_name = $this->fake('words', 3, true);
        $link = LinkFactory::create([
            'owner_id' => $user->owner()->id,
        ]);

        $this->assertSame(0, models\Collection::count());

        $response = $this->appRun('POST', "/links/{$link->id}/collections", [
            'csrf_token' => $this->csrfToken(forms\links\EditLinkCollections::class),
            'new_collection_names' => [$collection_name],
        ]);

        $this->assertSame(1, models\Collection::count());

        $link = $link->reload();
        $collection = models\Collection::findBy([
            'user_id' => $user->id,
            'name' => $collection_name,
        ]);
        $this->assertResponseCode($response, 302, "/links/{$link->id}/collections");
        $this->assertNotNull($collection);
        $this->assertTrue($collection->hasLink($link));
    }

    public function testUpdateCanStoreLinkInOrganisation(): void
    {
        $user = $this->login();
        $organisation = OrganisationFactory::create([
            'name' => 'Acme Corp',
        ]);
        $organisation->addMember($user, 'member', 'support');
        $team_owner = $organisation->defaultTeam()->owner();
        $link = LinkFactory::create([
            'owner_id' => $user->owner()->id,
            'url' => 'https://example.org/report',
        ]);
        $personal_collection = CollectionFactory::create([
            'owner_id' => $user->owner()->id,
        ]);
        $team_collection = CollectionFactory::create([
            'owner_id' => $team_owner->id,
        ]);
        $personal_collection->addLinks([$link], by: $user);

        $response = $this->appRun('POST', "/links/{$link->id}/collections", [
            'csrf_token' => $this->csrfToken(forms\links\EditLinkCollections::class),
            'owner_id' => $team_owner->id,
            'collection_ids' => [$team_collection->id],
            'content' => 'To discuss with the team.',
        ]);

        $this->assertResponseCode($response, 302, "/links/{$link->id}/collections");
        $team_link = models\Link::findBy([
            'owner_id' => $team_owner->id,
        ]);
        $this->assertNotNull($team_link);
        $this->assertSame($user->id, $team_link->user_id);
        $this->assertSame($link->url, $team_link->url);
        $this->assertTrue($team_collection->hasLink($team_link));
        $notes = $team_link->notes();
        $this->assertSame(1, count($notes));
        $this->assertSame('To discuss with the team.', $notes[0]->content);
        $this->assertSame($user->id, $notes[0]->user_id);
        // The personal link is left untouched
        $this->assertTrue($personal_collection->hasLink($link));
        $this->assertFalse($team_collection->hasLink($link));
        $this->assertSame(0, count($link->notes()));
    }

    public function testUpdateCanCreateCollectionsInOrganisation(): void
    {
        $user = $this->login();
        $organisation = OrganisationFactory::create([
            'name' => 'Acme Corp',
        ]);
        $organisation->addMember($user, 'member', 'support');
        $team_owner = $organisation->defaultTeam()->owner();
        $link = LinkFactory::create([
            'owner_id' => $team_owner->id,
            'url' => 'https://example.org/report',
        ]);

        $response = $this->appRun('POST', "/links/{$link->id}/collections", [
            'csrf_token' => $this->csrfToken(forms\links\EditLinkCollections::class),
            'owner_id' => $team_owner->id,
            'new_collection_names' => ['Team reports'],
        ]);

        $this->assertResponseCode($response, 302, "/links/{$link->id}/collections");
        $collection = models\Collection::findBy([
            'name' => 'Team reports',
        ]);
        $this->assertNotNull($collection);
        $this->assertSame($team_owner->id, $collection->owner_id);
        $this->assertSame($user->id, $collection->user_id);
        $this->assertTrue($collection->hasLink($link));
    }

    public function testUpdateRedirectsIfNotConnected(): void
    {
        $user = UserFactory::create();
        $link = LinkFactory::create([
            'owner_id' => $user->owner()->id,
        ]);
        $collection_1 = CollectionFactory::create([
            'owner_id' => $user->owner()->id,
        ]);
        $collection_2 = CollectionFactory::create([
            'owner_id' => $user->owner()->id,
        ]);
        $collection_1->addLinks([$link], by: $user);

        $response = $this->appRun('POST', "/links/{$link->id}/collections", [
            'csrf_token' => $this->csrfToken(forms\links\EditLinkCollections::class),
            'collection_ids' => [$collection_2->id],
        ]);

        $this->assertResponseCode($response, 302, "/login?redirect_to=%2Flinks%2F{$link->id}%2Fcollections");
        $this->assertTrue($collection_1->hasLink($link));
        $this->assertFalse($collection_2->hasLink($link));
    }

    public function testUpdateFailsIfLinkIsNotAccessible(): void
    {
        $this->login();
        $other_user = UserFactory::create();
        $link = LinkFactory::create([
            'owner_id' => $other_user->owner()->id,
            'is_hidden' => true,
        ]);
        $collection_1 = CollectionFactory::create([
            'owner_id' => $other_user->owner()->id,
        ]);
        $collection_2 = CollectionFactory::create([
            'owner_id' => $other_user->owner()->id,
        ]);
        $collection_1->addLinks([$link], by: $other_user);

        $response = $this->appRun('POST', "/links/{$link->id}/collections", [
            'csrf_token' => $this->csrfToken(forms\links\EditLinkCollections::class),
            'collection_ids' => [$collection_2->id],
        ]);

        $this->assertResponseCode($response, 403);
        $this->assertTrue($collection_1->hasLink($link));
        $this->assertFalse($collection_2->hasLink($link));
    }

    public function testUpdateFailsIfOwnerIsUnknown(): void
    {
        $user = $this->login();
        $link = LinkFactory::create([
            'owner_id' => $user->owner()->id,
            'url' => 'https://example.org/report',
        ]);

        $response = $this->appRun('POST', "/links/{$link->id}/collections", [
            'csrf_token' => $this->csrfToken(forms\links\EditLinkCollections::class),
            'owner_id' => 'not-an-id',
            'content' => 'To discuss with the team.',
        ]);

        $this->assertResponseCode($response, 400);
        $this->assertResponseContains($response, 'This organisation doesn’t exist or you’re not a member of it.');
        $this->assertSame(1, models\Link::count());
        $this->assertSame(0, models\Note::count());
    }

    public function testUpdateFailsIfUserIsNotMemberOfOrganisation(): void
    {
        $user = $this->login();
        $organisation = OrganisationFactory::create([
            'name' => 'Acme Corp',
        ]);
        $team_owner = $organisation->defaultTeam()->owner();
        $link = LinkFactory::create([
            'owner_id' => $user->owner()->id,
            'url' => 'https://example.org/report',
        ]);
        $team_collection = CollectionFactory::create([
            'owner_id' => $team_owner->id,
        ]);

        $response = $this->appRun('POST', "/links/{$link->id}/collections", [
            'csrf_token' => $this->csrfToken(forms\links\EditLinkCollections::class),
            'owner_id' => $team_owner->id,
            'collection_ids' => [$team_collection->id],
            'content' => 'To discuss with the team.',
        ]);

        $this->assertResponseCode($response, 400);
        $this->assertResponseContains($response, 'This organisation doesn’t exist or you’re not a member of it.');
        $this->assertSame(1, models\Link::count());
        $this->assertSame(0, models\Note::count());
    }

    public function testUpdateFailsIfCollectionIdsContainsNotOwnedId(): void
    {
        $user = $this->login();
        $other_user = UserFactory::create();
        $link = LinkFactory::create([
            'owner_id' => $user->owner()->id,
        ]);
        $collection = CollectionFactory::create([
            'owner_id' => $other_user->owner()->id,
        ]);

        $response = $this->appRun('POST', "/links/{$link->id}/collections", [
            'csrf_token' => $this->csrfToken(forms\links\EditLinkCollections::class),
            'collection_ids' => [$collection->id],
        ]);

        $this->assertResponseCode($response, 400);
        $this->assertResponseContains($response, 'One of the associated collection doesn’t exist.');
        $this->assertFalse($collection->hasLink($link));
    }

    public function testUpdateFailsIfCollectionIsNotShared(): void
    {
        $user = $this->login();
        $other_user = UserFactory::create();
        $link = LinkFactory::create([
            'owner_id' => $user->owner()->id,
        ]);
        $collection = CollectionFactory::create([
            'owner_id' => $other_user->owner()->id,
        ]);

        $response = $this->appRun('POST', "/links/{$link->id}/collections", [
            'csrf_token' => $this->csrfToken(forms\links\EditLinkCollections::class),
            'collection_ids' => [$collection->id],
        ]);

        $this->assertResponseCode($response, 400);
        $this->assertResponseContains($response, 'One of the associated collection doesn’t exist.');
        $this->assertFalse($collection->hasLink($link));
    }

    public function testUpdateFailsIfCollectionIsSharedWithReadAccess(): void
    {
        $user = $this->login();
        $other_user = UserFactory::create();
        $link = LinkFactory::create([
            'owner_id' => $user->owner()->id,
        ]);
        $collection = CollectionFactory::create([
            'owner_id' => $other_user->owner()->id,
        ]);
        CollectionShareFactory::create([
            'collection_id' => $collection->id,
            'user_id' => $user->id,
            'type' => 'read',
        ]);

        $response = $this->appRun('POST', "/links/{$link->id}/collections", [
            'csrf_token' => $this->csrfToken(forms\links\EditLinkCollections::class),
            'collection_ids' => [$collection->id],
        ]);

        $this->assertResponseCode($response, 400);
        $this->assertResponseContains($response, 'One of the associated collection doesn’t exist.');
        $this->assertFalse($collection->hasLink($link));
    }

    public function testUpdateFailsIfCollectionIsPersonalInOrganisation(): void
    {
        $user = $this->login();
        $organisation = OrganisationFactory::create([
            'name' => 'Acme Corp',
        ]);
        $organisation->addMember($user, 'member', 'support');
        $team_owner = $organisation->defaultTeam()->owner();
        $link = LinkFactory::create([
            'owner_id' => $user->owner()->id,
            'url' => 'https://example.org/report',
        ]);
        $personal_collection = CollectionFactory::create([
            'owner_id' => $user->owner()->id,
        ]);

        $response = $this->appRun('POST', "/links/{$link->id}/collections", [
            'csrf_token' => $this->csrfToken(forms\links\EditLinkCollections::class),
            'owner_id' => $team_owner->id,
            'collection_ids' => [$personal_collection->id],
        ]);

        $this->assertResponseCode($response, 400);
        $this->assertResponseContains($response, 'One of the associated collection doesn’t exist.');
        $this->assertSame(1, models\Link::count());
        $this->assertFalse($personal_collection->hasLink($link));
    }

    public function testUpdateFailsIfCollectionBelongsToOrganisationInPersonalContext(): void
    {
        $user = $this->login();
        $organisation = OrganisationFactory::create([
            'name' => 'Acme Corp',
        ]);
        $organisation->addMember($user, 'member', 'support');
        $team_owner = $organisation->defaultTeam()->owner();
        $link = LinkFactory::create([
            'owner_id' => $user->owner()->id,
            'url' => 'https://example.org/report',
        ]);
        $team_collection = CollectionFactory::create([
            'owner_id' => $team_owner->id,
        ]);

        $response = $this->appRun('POST', "/links/{$link->id}/collections", [
            'csrf_token' => $this->csrfToken(forms\links\EditLinkCollections::class),
            'owner_id' => $user->owner()->id,
            'collection_ids' => [$team_collection->id],
        ]);

        $this->assertResponseCode($response, 400);
        $this->assertResponseContains($response, 'One of the associated collection doesn’t exist.');
        $this->assertSame(1, models\Link::count());
        $this->assertFalse($team_collection->hasLink($link));
    }

    public function testUpdateFailsIfNewCollectionNameIsInvalid(): void
    {
        $user = $this->login();
        /** @var string */
        $collection_name = $this->fake('words', 100, true);
        $link = LinkFactory::create([
            'owner_id' => $user->owner()->id,
        ]);

        $response = $this->appRun('POST', "/links/{$link->id}/collections", [
            'csrf_token' => $this->csrfToken(forms\links\EditLinkCollections::class),
            'new_collection_names' => [$collection_name],
        ]);

        $this->assertSame(0, models\Collection::count());

        $this->assertResponseCode($response, 400);
        $this->assertResponseContains($response, 'The name must be less than 100 characters.');
        $this->assertSame(0, models\Collection::count());
    }

    public function testUpdateFailsIfCsrfIsInvalid(): void
    {
        $user = $this->login();
        $link = LinkFactory::create([
            'owner_id' => $user->owner()->id,
        ]);
        $collection = CollectionFactory::create([
            'owner_id' => $user->owner()->id,
        ]);

        $response = $this->appRun('POST', "/links/{$link->id}/collections", [
            'csrf_token' => 'not the token',
            'collection_ids' => [$collection->id],
        ]);

        $this->assertResponseCode($response, 400);
        $this->assertResponseContains($response, 'A security verification failed');
        $this->assertFalse($collection->hasLink($link));
    }
}
