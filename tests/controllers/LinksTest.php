<?php

namespace App\controllers;

use App\forms;
use App\models;
use App\utils;
use tests\factories\CollectionFactory;
use tests\factories\CollectionShareFactory;
use tests\factories\GroupFactory;
use tests\factories\LinkFactory;
use tests\factories\NoteFactory;
use tests\factories\OrganisationFactory;
use tests\factories\UserFactory;

class LinksTest extends \PHPUnit\Framework\TestCase
{
    use \Minz\Tests\ApplicationHelper;
    use \Minz\Tests\CsrfHelper;
    use \Minz\Tests\InitializerHelper;
    use \Minz\Tests\ResponseAsserts;
    use \tests\FakerHelper;
    use \tests\FilesystemHelper;
    use \tests\HttpHelper;
    use \tests\LoginHelper;

    public function testIndexRendersCorrectly(): void
    {
        $user = $this->login();
        /** @var string */
        $group_name = $this->fake('words', 3, true);
        $group = GroupFactory::create([
            'name' => $group_name,
            'user_id' => $user->id,
        ]);
        /** @var string */
        $collection_name_1 = $this->fake('words', 3, true);
        CollectionFactory::create([
            'name' => $collection_name_1,
            'owner_id' => $user->owner()->id,
        ]);
        /** @var string */
        $collection_name_2 = $this->fake('words', 3, true);
        CollectionFactory::create([
            'name' => $collection_name_2,
            'group_id' => $group->id,
            'owner_id' => $user->owner()->id,
        ]);

        $response = $this->appRun('GET', '/links');

        $this->assertResponseCode($response, 200);
        $this->assertResponseTemplateName($response, 'links/index.html.twig');
        $this->assertResponseContains($response, $group_name);
        $this->assertResponseContains($response, $collection_name_1);
        $this->assertResponseContains($response, $collection_name_2);
    }

    public function testIndexRendersResultsWhenQuery(): void
    {
        $this->login();
        /** @var string */
        $title_1 = $this->fakeUnique('words', 3, true);
        /** @var string */
        $title_2 = $this->fakeUnique('words', 3, true);
        $query = $title_1;
        LinkFactory::create([
            'title' => $title_1,
        ]);
        LinkFactory::create([
            'title' => $title_2,
        ]);

        $response = $this->appRun('GET', '/links', [
            'q' => $query,
        ]);

        $this->assertResponseCode($response, 200);
        $this->assertResponseTemplateName($response, 'links/search.html.twig');
        $this->assertResponseContains($response, $title_1);
        $this->assertResponseNotContains($response, $title_2);
    }

    public function testIndexRendersResultsWhenQueryCombinesWordsWithOr(): void
    {
        $this->login();
        /** @var string */
        $title_1 = $this->fakeUnique('words', 3, true);
        /** @var string */
        $title_2 = $this->fakeUnique('words', 3, true);
        /** @var string */
        $title_3 = $this->fakeUnique('words', 3, true);
        LinkFactory::create([
            'title' => $title_1,
        ]);
        LinkFactory::create([
            'title' => $title_2,
        ]);
        LinkFactory::create([
            'title' => $title_3,
        ]);

        $response = $this->appRun('GET', '/links', [
            'q' => "\"{$title_1}\" OR \"{$title_2}\"",
        ]);

        $this->assertResponseCode($response, 200);
        $this->assertResponseContains($response, $title_1);
        $this->assertResponseContains($response, $title_2);
        $this->assertResponseNotContains($response, $title_3);
    }

    public function testIndexRendersNoLinksWhenQueryIsEmpty(): void
    {
        $user = $this->login();
        /** @var string */
        $title = $this->fakeUnique('words', 3, true);
        LinkFactory::create([
            'owner_id' => $user->owner()->id,
            'title' => $title,
        ]);

        $response = $this->appRun('GET', '/links', [
            'q' => '""',
        ]);

        $this->assertResponseCode($response, 200);
        $this->assertResponseTemplateName($response, 'links/search.html.twig');
        $this->assertResponseContains($response, '0 results');
        $this->assertResponseNotContains($response, $title);
    }

    public function testIndexRendersCollectionsSharedWithWriteAccess(): void
    {
        $user = $this->login();
        $other_user = UserFactory::create();
        /** @var string */
        $collection_name = $this->fake('words', 3, true);
        $collection = CollectionFactory::create([
            'name' => $collection_name,
            'owner_id' => $other_user->owner()->id,
        ]);
        CollectionShareFactory::create([
            'user_id' => $user->id,
            'collection_id' => $collection->id,
            'type' => 'write',
        ]);

        $response = $this->appRun('GET', '/links');

        $this->assertResponseCode($response, 200);
        $this->assertResponseContains($response, $collection_name);
    }

    public function testIndexDoesNotRenderCollectionsSharedWithReadAccess(): void
    {
        $user = $this->login();
        $other_user = UserFactory::create();
        /** @var string */
        $collection_name = $this->fake('words', 3, true);
        $collection = CollectionFactory::create([
            'name' => $collection_name,
            'owner_id' => $other_user->owner()->id,
        ]);
        CollectionShareFactory::create([
            'user_id' => $user->id,
            'collection_id' => $collection->id,
            'type' => 'read',
        ]);

        $response = $this->appRun('GET', '/links');

        $this->assertResponseCode($response, 200);
        $this->assertResponseNotContains($response, $collection_name);
    }

    public function testIndexRedirectsToLoginIfNotConnected(): void
    {
        $response = $this->appRun('GET', '/links');

        $this->assertResponseCode($response, 302, '/login?redirect_to=%2Flinks');
    }

    public function testShowRendersCorrectly(): void
    {
        /** @var string */
        $title = $this->fake('words', 3, true);
        $user = $this->login();
        $link = LinkFactory::create([
            'owner_id' => $user->owner()->id,
            'fetched_at' => \Minz\Time::now(),
            'title' => $title,
        ]);

        $response = $this->appRun('GET', "/links/{$link->id}");

        $this->assertResponseCode($response, 200);
        $this->assertResponseContains($response, $title);
        $this->assertResponseTemplateName($response, 'links/show.html.twig');
    }

    public function testShowDisplaysNotes(): void
    {
        $user = $this->login();
        $link = LinkFactory::create([
            'owner_id' => $user->owner()->id,
            'fetched_at' => \Minz\Time::now(),
        ]);
        NoteFactory::create([
            'link_id' => $link->id,
            'content' => '**foo bar**',
        ]);

        $response = $this->appRun('GET', "/links/{$link->id}");

        $this->assertResponseCode($response, 200);
        $this->assertResponseContains($response, '<strong>foo bar</strong>');
    }

    public function testShowRendersCorrectlyIfInPublicCollectionAndNotConnected(): void
    {
        /** @var string */
        $title = $this->fake('words', 3, true);
        $other_user = UserFactory::create();
        $link = LinkFactory::create([
            'owner_id' => $other_user->owner()->id,
            'fetched_at' => \Minz\Time::now(),
            'title' => $title,
            'is_hidden' => false,
        ]);
        $collection = CollectionFactory::create([
            'owner_id' => $other_user->owner()->id,
            'is_public' => true,
        ]);
        $collection->addLinks([$link], by: $other_user);

        $response = $this->appRun('GET', "/links/{$link->id}");

        $this->assertResponseCode($response, 200);
        $this->assertResponseContains($response, $title);
        $this->assertResponseTemplateName($response, 'links/show.html.twig');
    }

    public function testShowRendersCorrectlyIfInPublicCollectionAndDoesNotOwnTheLink(): void
    {
        $this->login();
        /** @var string */
        $title = $this->fake('words', 3, true);
        $other_user = UserFactory::create();
        $link = LinkFactory::create([
            'owner_id' => $other_user->owner()->id,
            'fetched_at' => \Minz\Time::now(),
            'title' => $title,
            'is_hidden' => false,
        ]);
        $collection = CollectionFactory::create([
            'owner_id' => $other_user->owner()->id,
            'is_public' => true,
        ]);
        $collection->addLinks([$link], by: $other_user);

        $response = $this->appRun('GET', "/links/{$link->id}");

        $this->assertResponseCode($response, 200);
        $this->assertResponseContains($response, $title);
        $this->assertResponseTemplateName($response, 'links/show.html.twig');
    }

    public function testShowRendersCorrectlyIfHiddenAndNotOwnedButInOwnedCollection(): void
    {
        $current_user = $this->login();
        /** @var string */
        $title = $this->fake('words', 3, true);
        $other_user = UserFactory::create();
        $link = LinkFactory::create([
            'owner_id' => $other_user->owner()->id,
            'fetched_at' => \Minz\Time::now(),
            'title' => $title,
            'is_hidden' => true,
        ]);
        $collection = CollectionFactory::create([
            'owner_id' => $current_user->owner()->id,
        ]);
        $collection->addLinks([$link], by: $other_user);

        $response = $this->appRun('GET', "/links/{$link->id}");

        $this->assertResponseCode($response, 200);
        $this->assertResponseContains($response, $title);
        $this->assertResponseTemplateName($response, 'links/show.html.twig');
    }

    public function testShowRendersCorrectlyIfHiddenButInSharedCollection(): void
    {
        $current_user = $this->login();
        /** @var string */
        $title = $this->fake('words', 3, true);
        $other_user = UserFactory::create();
        $link = LinkFactory::create([
            'owner_id' => $other_user->owner()->id,
            'fetched_at' => \Minz\Time::now(),
            'title' => $title,
            'is_hidden' => true,
        ]);
        $collection = CollectionFactory::create([
            'owner_id' => $other_user->owner()->id,
        ]);
        $collection->addLinks([$link], by: $other_user);
        CollectionShareFactory::create([
            'collection_id' => $collection->id,
            'user_id' => $current_user->id,
        ]);

        $response = $this->appRun('GET', "/links/{$link->id}");

        $this->assertResponseCode($response, 200);
        $this->assertResponseContains($response, $title);
        $this->assertResponseTemplateName($response, 'links/show.html.twig');
    }

    public function testShowRendersCorrectlyIfLinkOfOrganisationIsInPublicCollection(): void
    {
        $member = UserFactory::create([
            'username' => 'Alix Hambourg',
        ]);
        $organisation = OrganisationFactory::create([
            'name' => 'Acme Corp',
        ]);
        $organisation->addMember($member, 'member', 'support');
        $team_owner = $organisation->defaultTeam()->owner();
        $collection = CollectionFactory::create([
            'owner_id' => $team_owner->id,
            'is_public' => true,
        ]);
        $link = LinkFactory::create([
            'owner_id' => $team_owner->id,
            'user_id' => $member->id,
            'fetched_at' => \Minz\Time::now(),
            'is_hidden' => false,
        ]);
        $collection->addLinks([$link], by: $member);

        $response = $this->appRun('GET', "/links/{$link->id}");

        $this->assertResponseCode($response, 200);
        $this->assertResponseContains($response, 'Acme Corp');
        $this->assertResponseContains($response, 'Alix Hambourg');
        $this->assertResponseContains($response, "/p/{$member->id}");
    }

    public function testShowNamesTheOrganisationOwningTheOrigin(): void
    {
        $user = $this->login();
        $organisation = OrganisationFactory::create([
            'name' => 'Acme Corp',
        ]);
        $organisation->addMember($user, 'member', 'support');
        $collection = CollectionFactory::create([
            'owner_id' => $organisation->defaultTeam()->owner()->id,
            'name' => 'Annual reports',
            'is_public' => false,
        ]);
        $link = LinkFactory::create([
            'owner_id' => $user->owner()->id,
            'user_id' => $user->id,
            'origin' => \Minz\Url::absoluteFor('source', ['id' => $collection->id]),
            'fetched_at' => \Minz\Time::now(),
        ]);

        $response = $this->appRun('GET', "/links/{$link->id}");

        $this->assertResponseCode($response, 200);
        $this->assertResponseContains($response, 'Annual reports');
        $this->assertResponseContains($response, 'Acme Corp');
    }

    public function testShowDoesNotNameFormerMembersOfOrganisation(): void
    {
        $user = $this->login();
        $former_member = UserFactory::create([
            'username' => 'Alix Hambourg',
        ]);
        $organisation = OrganisationFactory::create();
        $organisation->addMember($user, 'admin', 'support');
        $organisation->addMember($former_member, 'member', 'support');
        $link = LinkFactory::create([
            'owner_id' => $organisation->defaultTeam()->owner()->id,
            'user_id' => $former_member->id,
            'fetched_at' => \Minz\Time::now(),
            'is_hidden' => false,
        ]);
        $organisation->removeMember($former_member, $user);

        $response = $this->appRun('GET', "/links/{$link->id}");

        $this->assertResponseCode($response, 200);
        $this->assertResponseContains($response, 'Added by a former member');
        $this->assertResponseNotContains($response, 'Alix Hambourg');
        $this->assertResponseNotContains($response, "/p/{$former_member->id}");
    }

    public function testShowSignsNotesOfMembersOfOrganisationWithTheirName(): void
    {
        $user = $this->login();
        $other_member = UserFactory::create([
            'username' => 'Charlie Gature',
        ]);
        $organisation = OrganisationFactory::create();
        $organisation->addMember($user, 'member', 'support');
        $organisation->addMember($other_member, 'member', 'support');
        $link = LinkFactory::create([
            'owner_id' => $organisation->defaultTeam()->owner()->id,
            'user_id' => $user->id,
        ]);
        NoteFactory::create([
            'user_id' => $other_member->id,
            'link_id' => $link->id,
        ]);

        $response = $this->appRun('GET', "/links/{$link->id}");

        $this->assertResponseCode($response, 200);
        $this->assertResponseContains($response, 'Charlie Gature');
        $this->assertResponseNotContains($response, 'Former member');
    }

    public function testShowSignsNotesOfFormerMembersOfOrganisationAnonymously(): void
    {
        $user = $this->login();
        $former_member = UserFactory::create([
            'username' => 'Charlie Gature',
        ]);
        $organisation = OrganisationFactory::create();
        $organisation->addMember($user, 'admin', 'support');
        $organisation->addMember($former_member, 'member', 'support');
        $link = LinkFactory::create([
            'owner_id' => $organisation->defaultTeam()->owner()->id,
            'user_id' => $user->id,
        ]);
        NoteFactory::create([
            'user_id' => $former_member->id,
            'link_id' => $link->id,
        ]);
        $organisation->removeMember($former_member, $user);

        $response = $this->appRun('GET', "/links/{$link->id}");

        $this->assertResponseCode($response, 200);
        $this->assertResponseContains($response, 'Former member');
        $this->assertResponseNotContains($response, 'Charlie Gature');
    }

    public function testShowSignsNotesOfDeletedAccountsAsFormerMembersOfOrganisation(): void
    {
        $user = $this->login();
        $organisation = OrganisationFactory::create();
        $organisation->addMember($user, 'member', 'support');
        $link = LinkFactory::create([
            'owner_id' => $organisation->defaultTeam()->owner()->id,
            'user_id' => $user->id,
        ]);
        NoteFactory::create([
            'user_id' => null,
            'link_id' => $link->id,
        ]);

        $response = $this->appRun('GET', "/links/{$link->id}");

        $this->assertResponseCode($response, 200);
        $this->assertResponseContains($response, 'Former member');
        $this->assertResponseNotContains($response, 'Deleted account');
    }

    public function testShowDisplaysFormerMemberIfAccountOfTheMemberIsDeleted(): void
    {
        $user = $this->login();
        $organisation = OrganisationFactory::create();
        $organisation->addMember($user, 'member', 'support');
        $link = LinkFactory::create([
            'owner_id' => $organisation->defaultTeam()->owner()->id,
            'user_id' => null,
            'fetched_at' => \Minz\Time::now(),
            'is_hidden' => false,
        ]);

        $response = $this->appRun('GET', "/links/{$link->id}");

        $this->assertResponseCode($response, 200);
        $this->assertResponseContains($response, 'Added by a former member');
    }

    public function testShowRedirectsIfHiddenAndNotConnected(): void
    {
        $user = UserFactory::create();
        /** @var string */
        $title = $this->fake('words', 3, true);
        $link = LinkFactory::create([
            'owner_id' => $user->owner()->id,
            'fetched_at' => \Minz\Time::now(),
            'title' => $title,
            'is_hidden' => true,
        ]);

        $response = $this->appRun('GET', "/links/{$link->id}");

        $this->assertResponseCode($response, 302, "/login?redirect_to=%2Flinks%2F{$link->id}");
    }

    public function testShowFailsIfTheLinkDoesNotExist(): void
    {
        $this->login();

        $response = $this->appRun('GET', '/links/not-a-valid-id');

        $this->assertResponseCode($response, 404);
    }

    public function testShowFailsIfUserDoesNotOwnThePrivateLink(): void
    {
        $this->login();
        $other_user = UserFactory::create();
        /** @var string */
        $title = $this->fake('words', 3, true);
        $link = LinkFactory::create([
            'owner_id' => $other_user->owner()->id,
            'fetched_at' => \Minz\Time::now(),
            'title' => $title,
            'is_hidden' => true,
        ]);

        $response = $this->appRun('GET', "/links/{$link->id}");

        $this->assertResponseCode($response, 403);
    }

    public function testNewRendersCorrectly(): void
    {
        $this->login();

        $response = $this->appRun('GET', '/links/new');

        $this->assertResponseCode($response, 200);
        $this->assertResponseContains($response, 'New link');
        $this->assertResponseTemplateName($response, 'links/new.html.twig');
    }

    public function testNewPrefillsUrl(): void
    {
        $this->login();
        /** @var string */
        $url = $this->fake('url');

        $response = $this->appRun('GET', '/links/new', [
            'url' => $url,
        ]);

        $this->assertResponseCode($response, 200);
        $this->assertResponseContains($response, $url);
    }

    public function testNewRendersCollectionSharedWithWriteAccess(): void
    {
        $user = $this->login();
        $other_user = UserFactory::create();
        $collection = CollectionFactory::create([
            'owner_id' => $other_user->owner()->id,
        ]);
        CollectionShareFactory::create([
            'collection_id' => $collection->id,
            'user_id' => $user->id,
            'type' => 'write',
        ]);

        $response = $this->appRun('GET', '/links/new');

        $this->assertResponseCode($response, 200);
        $this->assertResponseContains($response, $collection->id);
    }

    public function testNewDoesNotRenderCollectionSharedWithReadAccess(): void
    {
        $user = $this->login();
        $other_user = UserFactory::create();
        $collection = CollectionFactory::create([
            'owner_id' => $other_user->owner()->id,
        ]);
        CollectionShareFactory::create([
            'collection_id' => $collection->id,
            'user_id' => $user->id,
            'type' => 'read',
        ]);

        $response = $this->appRun('GET', '/links/new');

        $this->assertResponseCode($response, 200);
        $this->assertResponseNotContains($response, $collection->id);
    }

    public function testNewRedirectsIfNotConnected(): void
    {
        $response = $this->appRun('GET', '/links/new');

        $this->assertResponseCode($response, 302, '/login?redirect_to=%2Flinks%2Fnew');
    }

    public function testCreateCreatesLinkAndRedirects(): void
    {
        $user = $this->login();
        $collection = CollectionFactory::create([
            'owner_id' => $user->owner()->id,
        ]);
        $url = 'https://flus.fr/carnet/';
        $this->mockHttpWithFixture($url, 'responses/flus.fr_carnet_index.html');

        $this->assertSame(0, models\Link::count());

        $response = $this->appRun('POST', '/links/new', [
            'csrf_token' => $this->csrfToken(forms\links\NewLink::class),
            'url' => $url,
            'collection_ids' => [$collection->id],
        ]);

        $this->assertSame(1, models\Link::count());

        $link = models\Link::take();
        $this->assertNotNull($link);
        $this->assertSame($url, $link->url);
        $this->assertSame('Carnet de Flus', $link->title);
        $this->assertSame(200, $link->fetched_code);
        $this->assertSame($user->id, $link->user_id);
        $this->assertSame($user->owner()->id, $link->owner_id);
        $this->assertTrue($collection->hasLink($link));
        $this->assertFalse($link->is_hidden);
        $this->assertResponseCode($response, 302, "/links/{$link->id}");
    }

    public function testCreateAllowsToCreateHiddenLinks(): void
    {
        $this->login();
        $url = 'https://flus.fr/carnet/';
        $this->mockHttpWithFixture($url, 'responses/flus.fr_carnet_index.html');

        $this->appRun('POST', '/links/new', [
            'csrf_token' => $this->csrfToken(forms\links\NewLink::class),
            'url' => $url,
            'is_hidden' => true,
        ]);

        $link = models\Link::take();
        $this->assertNotNull($link);
        $this->assertTrue($link->is_hidden);
    }

    public function testCreateAllowsToAddToReadLater(): void
    {
        $user = $this->login();
        $url = 'https://flus.fr/carnet/';
        $this->mockHttpWithFixture($url, 'responses/flus.fr_carnet_index.html');

        $this->assertSame(0, models\Link::count());

        $response = $this->appRun('POST', '/links/new', [
            'csrf_token' => $this->csrfToken(forms\links\NewLink::class),
            'url' => $url,
            'read_later' => true,
        ]);

        $this->assertSame(1, models\Link::count());

        $link = models\Link::take();
        $this->assertNotNull($link);
        $this->assertTrue($user->hasReadLater($link));
        $this->assertResponseCode($response, 302, "/links/{$link->id}");
    }

    public function testCreateDoesNotCreateLinkIfItExists(): void
    {
        $user = $this->login();
        $url = 'https://flus.fr/carnet/';
        $this->mockHttpWithFixture($url, 'responses/flus.fr_carnet_index.html');
        $collection = CollectionFactory::create([
            'owner_id' => $user->owner()->id,
        ]);
        $link = LinkFactory::create([
            'owner_id' => $user->owner()->id,
            'url' => $url,
        ]);

        $this->assertSame(1, models\Link::count());

        $this->appRun('POST', '/links/new', [
            'csrf_token' => $this->csrfToken(forms\links\NewLink::class),
            'url' => $url,
            'collection_ids' => [$collection->id],
        ]);

        $this->assertSame(1, models\Link::count());

        $link = $link->reload();
        $this->assertTrue($collection->hasLink($link));
    }

    public function testCreateCreatesLinkIfItExistsForAnotherUser(): void
    {
        $user = $this->login();
        $another_user = UserFactory::create();
        $url = 'https://flus.fr/carnet/';
        $this->mockHttpWithFixture($url, 'responses/flus.fr_carnet_index.html');
        $collection = CollectionFactory::create([
            'owner_id' => $user->owner()->id,
        ]);
        LinkFactory::create([
            'owner_id' => $another_user->owner()->id,
            'url' => $url,
        ]);

        $this->assertSame(1, models\Link::count());

        $this->appRun('POST', '/links/new', [
            'csrf_token' => $this->csrfToken(forms\links\NewLink::class),
            'url' => $url,
            'collection_ids' => [$collection->id],
        ]);

        $this->assertSame(2, models\Link::count());

        $link = models\Link::findBy(['user_id' => $user->id]);
        $this->assertNotNull($link);
        $this->assertTrue($collection->hasLink($link));
    }

    public function testCreateHandlesMultipleCollections(): void
    {
        $user = $this->login();
        $url = 'https://flus.fr/carnet/';
        $this->mockHttpWithFixture($url, 'responses/flus.fr_carnet_index.html');
        $collection_1 = CollectionFactory::create([
            'owner_id' => $user->owner()->id,
        ]);
        $collection_2 = CollectionFactory::create([
            'owner_id' => $user->owner()->id,
        ]);
        $link = LinkFactory::create([
            'owner_id' => $user->owner()->id,
            'url' => $url,
        ]);
        $collection_1->addLinks([$link], by: $user);

        $this->assertSame(1, models\Link::count());

        $this->appRun('POST', '/links/new', [
            'csrf_token' => $this->csrfToken(forms\links\NewLink::class),
            'url' => $url,
            'collection_ids' => [$collection_1->id, $collection_2->id],
        ]);

        $this->assertSame(1, models\Link::count());

        $link = $link->reload();
        $this->assertTrue($collection_1->hasLink($link));
        $this->assertTrue($collection_2->hasLink($link));
    }

    public function testCreateWorksIfCollectionIsSharedWithWriteAccess(): void
    {
        $user = $this->login();
        $other_user = UserFactory::create();
        $collection = CollectionFactory::create([
            'owner_id' => $other_user->owner()->id,
        ]);
        CollectionShareFactory::create([
            'collection_id' => $collection->id,
            'user_id' => $user->id,
            'type' => 'write',
        ]);
        $url = 'https://flus.fr/carnet/';
        $this->mockHttpWithFixture($url, 'responses/flus.fr_carnet_index.html');

        $this->assertSame(0, models\Link::count());

        $response = $this->appRun('POST', '/links/new', [
            'csrf_token' => $this->csrfToken(forms\links\NewLink::class),
            'url' => $url,
            'collection_ids' => [$collection->id],
        ]);

        $this->assertSame(1, models\Link::count());

        $link = models\Link::take();
        $this->assertNotNull($link);
        $this->assertTrue($collection->hasLink($link));
        $this->assertSame($user->id, $collection->linkAddedBy($link)?->id);
        $this->assertResponseCode($response, 302, "/links/{$link->id}");
    }

    public function testCreateCanCreateCollections(): void
    {
        $user = $this->login();
        /** @var string */
        $collection_name = $this->fake('words', 3, true);
        $url = 'https://flus.fr/carnet/';
        $this->mockHttpWithFixture($url, 'responses/flus.fr_carnet_index.html');

        $this->assertSame(0, models\Collection::count());

        $response = $this->appRun('POST', '/links/new', [
            'csrf_token' => $this->csrfToken(forms\links\NewLink::class),
            'url' => $url,
            'new_collection_names' => [$collection_name],
        ]);

        $this->assertSame(1, models\Link::count());
        $this->assertSame(1, models\Collection::count());

        $link = models\Link::take();
        $this->assertNotNull($link);
        $collection = models\Collection::findBy([
            'user_id' => $user->id,
            'name' => $collection_name,
        ]);
        $this->assertResponseCode($response, 302, "/links/{$link->id}");
        $this->assertNotNull($collection);
        $this->assertTrue($collection->hasLink($link));
    }

    public function testCreateRedirectsIfNotConnected(): void
    {
        UserFactory::create();
        $url = 'https://flus.fr/carnet/';
        $this->mockHttpWithFixture($url, 'responses/flus.fr_carnet_index.html');

        $response = $this->appRun('POST', '/links/new', [
            'csrf_token' => $this->csrfToken(forms\links\NewLink::class),
            'url' => $url,
        ]);

        $this->assertResponseCode($response, 302, '/login?redirect_to=%2Flinks%2Fnew');
        $this->assertSame(0, models\Link::count());
    }

    public function testCreateFailsIfCsrfIsInvalid(): void
    {
        $this->login();

        $response = $this->appRun('POST', '/links/new', [
            'csrf_token' => 'not the token',
            'url' => 'https://github.com/flusio/Flus',
        ]);

        $this->assertResponseCode($response, 400);
        $this->assertResponseContains($response, 'A security verification failed');
        $this->assertSame(0, models\Link::count());
    }

    public function testCreateFailsIfUrlIsInvalid(): void
    {
        $this->login();
        /** @var string */
        $url = $this->fake('domainName');
        $url = 'ftp://' . $url;

        $response = $this->appRun('POST', '/links/new', [
            'csrf_token' => $this->csrfToken(forms\links\NewLink::class),
            'url' => $url,
        ]);

        $this->assertResponseCode($response, 400);
        $this->assertResponseContains($response, 'The link is invalid.');
        $this->assertSame(0, models\Link::count());
    }

    public function testCreateFailsIfUrlIsMissing(): void
    {
        $this->login();

        $response = $this->appRun('POST', '/links/new', [
            'csrf_token' => $this->csrfToken(forms\links\NewLink::class),
        ]);

        $this->assertResponseCode($response, 400);
        $this->assertResponseContains($response, 'The link is required.');
        $this->assertSame(0, models\Link::count());
    }

    public function testCreateFailsIfCollectionIdsContainsNotOwnedId(): void
    {
        $this->login();
        $other_user = UserFactory::create();
        $collection = CollectionFactory::create([
            'owner_id' => $other_user->owner()->id,
        ]);

        $response = $this->appRun('POST', '/links/new', [
            'csrf_token' => $this->csrfToken(forms\links\NewLink::class),
            'url' => 'https://github.com/flusio/Flus',
            'collection_ids' => [$collection->id],
        ]);

        $this->assertResponseCode($response, 400);
        $this->assertResponseContains($response, 'One of the associated collection doesn’t exist.');
        $this->assertSame(0, models\Link::count());
    }

    public function testCreateFailsIfCollectionIsSharedWithReadAccess(): void
    {
        $user = $this->login();
        $other_user = UserFactory::create();
        $collection = CollectionFactory::create([
            'owner_id' => $other_user->owner()->id,
        ]);
        CollectionShareFactory::create([
            'collection_id' => $collection->id,
            'user_id' => $user->id,
            'type' => 'read',
        ]);
        $url = 'https://flus.fr/carnet/';
        $this->mockHttpWithFixture($url, 'responses/flus.fr_carnet_index.html');

        $response = $this->appRun('POST', '/links/new', [
            'csrf_token' => $this->csrfToken(forms\links\NewLink::class),
            'url' => $url,
            'collection_ids' => [$collection->id],
        ]);

        $this->assertResponseCode($response, 400);
        $this->assertResponseContains($response, 'One of the associated collection doesn’t exist.');
        $this->assertSame(0, models\Link::count());
    }

    public function testCreateFailsIfCollectionIsNotShared(): void
    {
        $this->login();
        $other_user = UserFactory::create();
        $collection = CollectionFactory::create([
            'owner_id' => $other_user->owner()->id,
        ]);
        $url = 'https://flus.fr/carnet/';
        $this->mockHttpWithFixture($url, 'responses/flus.fr_carnet_index.html');

        $response = $this->appRun('POST', '/links/new', [
            'csrf_token' => $this->csrfToken(forms\links\NewLink::class),
            'url' => $url,
            'collection_ids' => [$collection->id],
        ]);

        $this->assertResponseCode($response, 400);
        $this->assertResponseContains($response, 'One of the associated collection doesn’t exist.');
        $this->assertSame(0, models\Link::count());
    }

    public function testCreateFailsIfNewCollectionNameIsInvalid(): void
    {
        $this->login();
        /** @var string */
        $collection_name = $this->fake('words', 100, true);
        $url = 'https://flus.fr/carnet/';
        $this->mockHttpWithFixture($url, 'responses/flus.fr_carnet_index.html');

        $response = $this->appRun('POST', '/links/new', [
            'csrf_token' => $this->csrfToken(forms\links\NewLink::class),
            'url' => $url,
            'new_collection_names' => [$collection_name],
        ]);

        $this->assertResponseCode($response, 400);
        $this->assertResponseContains($response, 'The name must be less than 100 characters');
        $this->assertSame(0, models\Link::count());
        $this->assertSame(0, models\Collection::count());
    }

    public function testShowFailsIfNotHiddenButOnlyInPrivateCollection(): void
    {
        $this->login();
        $other_user = UserFactory::create();
        $link = LinkFactory::create([
            'owner_id' => $other_user->owner()->id,
            'fetched_at' => \Minz\Time::now(),
            'is_hidden' => false,
        ]);
        $collection = CollectionFactory::create([
            'owner_id' => $other_user->owner()->id,
            'is_public' => false,
        ]);
        $collection->addLinks([$link], by: $other_user);

        $response = $this->appRun('GET', "/links/{$link->id}");

        $this->assertResponseCode($response, 403);
    }

    public function testShowFailsIfHiddenAndInPublicCollection(): void
    {
        $this->login();
        $other_user = UserFactory::create();
        $link = LinkFactory::create([
            'owner_id' => $other_user->owner()->id,
            'fetched_at' => \Minz\Time::now(),
            'is_hidden' => true,
        ]);
        $collection = CollectionFactory::create([
            'owner_id' => $other_user->owner()->id,
            'is_public' => true,
        ]);
        $collection->addLinks([$link], by: $other_user);

        $response = $this->appRun('GET', "/links/{$link->id}");

        $this->assertResponseCode($response, 403);
    }

    public function testShowFailsIfLinkOfOrganisationIsOnlyInPrivateCollection(): void
    {
        $this->login();
        $member = UserFactory::create();
        $organisation = OrganisationFactory::create();
        $organisation->addMember($member, 'member', 'support');
        $team_owner = $organisation->defaultTeam()->owner();
        $collection = CollectionFactory::create([
            'owner_id' => $team_owner->id,
            'is_public' => false,
        ]);
        $link = LinkFactory::create([
            'owner_id' => $team_owner->id,
            'fetched_at' => \Minz\Time::now(),
            'is_hidden' => false,
        ]);
        $collection->addLinks([$link], by: $member);

        $response = $this->appRun('GET', "/links/{$link->id}");

        $this->assertResponseCode($response, 403);
    }

    public function testShowFailsIfLinkOfOrganisationIsInNoCollection(): void
    {
        $this->login();
        $organisation = OrganisationFactory::create();
        $link = LinkFactory::create([
            'owner_id' => $organisation->defaultTeam()->owner()->id,
            'fetched_at' => \Minz\Time::now(),
            'is_hidden' => false,
        ]);

        $response = $this->appRun('GET', "/links/{$link->id}");

        $this->assertResponseCode($response, 403);
    }

    public function testEditRendersCorrectly(): void
    {
        $user = $this->login();
        $link = LinkFactory::create([
            'owner_id' => $user->owner()->id,
            'fetched_at' => \Minz\Time::now(),
        ]);

        $response = $this->appRun('GET', "/links/{$link->id}/edit");

        $this->assertResponseCode($response, 200);
        $this->assertResponseTemplateName($response, 'links/edit.html.twig');
    }

    public function testEditFailsIfNotConnected(): void
    {
        $user = UserFactory::create();
        $link = LinkFactory::create([
            'owner_id' => $user->owner()->id,
            'fetched_at' => \Minz\Time::now(),
        ]);

        $response = $this->appRun('GET', "/links/{$link->id}/edit");

        $this->assertResponseCode($response, 302, "/login?redirect_to=%2Flinks%2F{$link->id}%2Fedit");
    }

    public function testEditFailsIfTheLinkDoesNotExist(): void
    {
        $this->login();

        $response = $this->appRun('GET', '/links/not-a-valid-id/edit');

        $this->assertResponseCode($response, 404);
    }

    public function testEditFailsIfUserDoesNotOwnTheLink(): void
    {
        $this->login();
        $other_user = UserFactory::create();
        $link = LinkFactory::create([
            'owner_id' => $other_user->owner()->id,
            'fetched_at' => \Minz\Time::now(),
        ]);

        $response = $this->appRun('GET', "/links/{$link->id}/edit");

        $this->assertResponseCode($response, 403);
    }

    public function testUpdateChangesTheLinkAndRedirects(): void
    {
        /** @var string */
        $old_title = $this->fake('words', 3, true);
        /** @var string */
        $new_title = $this->fake('words', 5, true);
        /** @var int */
        $old_reading_time = $this->fakeUnique('numberBetween', 0, 9000);
        /** @var int */
        $new_reading_time = $this->fakeUnique('numberBetween', 0, 9000);
        $user = $this->login();
        $link = LinkFactory::create([
            'owner_id' => $user->owner()->id,
            'fetched_at' => \Minz\Time::now(),
            'title' => $old_title,
            'reading_time' => $old_reading_time,
        ]);

        $response = $this->appRun('POST', "/links/{$link->id}/edit", [
            'csrf_token' => $this->csrfToken(forms\links\EditLink::class),
            'title' => $new_title,
            'reading_time' => $new_reading_time,
        ]);

        $this->assertResponseCode($response, 302, "/links/{$link->id}/edit");
        $link = $link->reload();
        $this->assertSame($new_title, $link->title);
        $this->assertSame($new_reading_time, $link->reading_time);
    }

    public function testUpdateWorksIfLinkIsOwnedByOrganisationOfUser(): void
    {
        /** @var string */
        $old_title = $this->fake('words', 3, true);
        /** @var string */
        $new_title = $this->fake('words', 5, true);
        /** @var int */
        $reading_time = $this->fake('numberBetween', 0, 9000);
        $user = $this->login();
        $organisation = OrganisationFactory::create();
        $organisation->addMember($user, 'member', 'support');
        $link = LinkFactory::create([
            'owner_id' => $organisation->defaultTeam()->owner()->id,
            'fetched_at' => \Minz\Time::now(),
            'title' => $old_title,
        ]);

        $response = $this->appRun('POST', "/links/{$link->id}/edit", [
            'csrf_token' => $this->csrfToken(forms\links\EditLink::class),
            'title' => $new_title,
            'reading_time' => $reading_time,
        ]);

        $this->assertResponseCode($response, 302, "/links/{$link->id}/edit");
        $link = $link->reload();
        $this->assertSame($new_title, $link->title);
    }

    public function testUpdateFailsIfCsrfIsInvalid(): void
    {
        /** @var string */
        $old_title = $this->fake('words', 3, true);
        /** @var string */
        $new_title = $this->fake('words', 5, true);
        $user = $this->login();
        $link = LinkFactory::create([
            'owner_id' => $user->owner()->id,
            'fetched_at' => \Minz\Time::now(),
            'title' => $old_title,
        ]);

        $response = $this->appRun('POST', "/links/{$link->id}/edit", [
            'csrf_token' => 'not the token',
            'title' => $new_title,
        ]);

        $this->assertResponseCode($response, 400);
        $this->assertResponseTemplateName($response, 'links/edit.html.twig');
        $this->assertResponseContains($response, 'A security verification failed');
        $link = $link->reload();
        $this->assertSame($old_title, $link->title);
    }

    public function testUpdateFailsIfTitleIsInvalid(): void
    {
        /** @var string */
        $old_title = $this->fake('words', 3, true);
        $new_title = '';
        $user = $this->login();
        $link = LinkFactory::create([
            'owner_id' => $user->owner()->id,
            'fetched_at' => \Minz\Time::now(),
            'title' => $old_title,
        ]);

        $response = $this->appRun('POST', "/links/{$link->id}/edit", [
            'csrf_token' => $this->csrfToken(forms\links\EditLink::class),
            'title' => $new_title,
        ]);

        $this->assertResponseCode($response, 400);
        $this->assertResponseTemplateName($response, 'links/edit.html.twig');
        $this->assertResponseContains($response, 'The title is required.');
        $link = $link->reload();
        $this->assertSame($old_title, $link->title);
    }

    public function testUpdateFailsIfNotConnected(): void
    {
        /** @var string */
        $old_title = $this->fake('words', 3, true);
        /** @var string */
        $new_title = $this->fake('words', 5, true);
        $user = UserFactory::create();
        $link = LinkFactory::create([
            'owner_id' => $user->owner()->id,
            'fetched_at' => \Minz\Time::now(),
            'title' => $old_title,
        ]);

        $response = $this->appRun('POST', "/links/{$link->id}/edit", [
            'csrf_token' => $this->csrfToken(forms\links\EditLink::class),
            'title' => $new_title,
        ]);

        $this->assertResponseCode($response, 302, "/login?redirect_to=%2Flinks%2F{$link->id}%2Fedit");
        $link = $link->reload();
        $this->assertSame($old_title, $link->title);
    }

    public function testUpdateFailsIfLinkDoesNotExist(): void
    {
        /** @var string */
        $old_title = $this->fake('words', 3, true);
        /** @var string */
        $new_title = $this->fake('words', 5, true);
        $user = $this->login();
        $link = LinkFactory::create([
            'owner_id' => $user->owner()->id,
            'fetched_at' => \Minz\Time::now(),
            'title' => $old_title,
        ]);

        $response = $this->appRun('POST', '/links/not-the-id/edit', [
            'csrf_token' => $this->csrfToken(forms\links\EditLink::class),
            'title' => $new_title,
        ]);

        $this->assertResponseCode($response, 404);
        $link = $link->reload();
        $this->assertSame($old_title, $link->title);
    }

    public function testUpdateFailsIfUserDoesNotOwnTheLink(): void
    {
        /** @var string */
        $old_title = $this->fake('words', 3, true);
        /** @var string */
        $new_title = $this->fake('words', 5, true);
        $this->login();
        $other_user = UserFactory::create();
        $link = LinkFactory::create([
            'owner_id' => $other_user->owner()->id,
            'fetched_at' => \Minz\Time::now(),
            'title' => $old_title,
        ]);

        $response = $this->appRun('POST', "/links/{$link->id}/edit", [
            'csrf_token' => $this->csrfToken(forms\links\EditLink::class),
            'title' => $new_title,
        ]);

        $this->assertResponseCode($response, 403);
        $link = $link->reload();
        $this->assertSame($old_title, $link->title);
    }

    public function testUpdateFailsIfUserIsNoLongerMemberOfOrganisation(): void
    {
        /** @var string */
        $old_title = $this->fake('words', 3, true);
        /** @var string */
        $new_title = $this->fake('words', 5, true);
        $user = $this->login();
        $admin = UserFactory::create();
        $organisation = OrganisationFactory::create();
        $organisation->addMember($admin, 'admin', 'support');
        $organisation->addMember($user, 'member', 'support');
        $organisation->removeMember($user, $admin);
        $link = LinkFactory::create([
            'owner_id' => $organisation->defaultTeam()->owner()->id,
            'fetched_at' => \Minz\Time::now(),
            'title' => $old_title,
        ]);

        $response = $this->appRun('POST', "/links/{$link->id}/edit", [
            'csrf_token' => $this->csrfToken(forms\links\EditLink::class),
            'title' => $new_title,
        ]);

        $this->assertResponseCode($response, 403);
        $link = $link->reload();
        $this->assertSame($old_title, $link->title);
    }

    public function testDeleteDeletesLinkAndRedirects(): void
    {
        $user = $this->login();
        $link = LinkFactory::create([
            'owner_id' => $user->owner()->id,
        ]);
        $user->markAsRead($link);

        $this->assertTrue($user->hasRead($link));

        $response = $this->appRun('POST', "/links/{$link->id}/delete", [
            'csrf_token' => $this->csrfToken(forms\links\DeleteLink::class),
        ]);

        $this->assertResponseCode($response, 302, '/');
        $this->assertFalse(models\Link::exists($link->id));
        $this->assertFalse($user->hasRead($link));
        $this->assertStringContainsString(
            "The link “{$link->title}” has been deleted",
            utils\Notification::popSuccess()
        );
    }

    public function testDeleteRedirectsToLinksIfDeletedFromItsOwnPage(): void
    {
        $user = $this->login();
        $link = LinkFactory::create([
            'owner_id' => $user->owner()->id,
        ]);
        $from = \Minz\Url::absoluteFor('link', ['id' => $link->id]);

        $response = $this->appRun('POST', "/links/{$link->id}/delete", [
            'csrf_token' => $this->csrfToken(forms\links\DeleteLink::class),
        ], headers: [
            'Referer' => $from,
        ]);

        $this->assertResponseCode($response, 302, '/links');
        $this->assertFalse(models\Link::exists($link->id));
    }

    public function testDeleteRedirectsToOrganisationIfLinkOfOrganisationIsDeletedFromItsOwnPage(): void
    {
        $user = $this->login();
        $organisation = OrganisationFactory::create();
        $organisation->addMember($user, 'member', 'support');
        $link = LinkFactory::create([
            'owner_id' => $organisation->defaultTeam()->owner()->id,
        ]);
        $from = \Minz\Url::absoluteFor('link', ['id' => $link->id]);

        $response = $this->appRun('POST', "/links/{$link->id}/delete", [
            'csrf_token' => $this->csrfToken(forms\links\DeleteLink::class),
        ], headers: [
            'Referer' => $from,
        ]);

        $this->assertResponseCode($response, 302, "/organisations/{$organisation->id}/collections");
        $this->assertFalse(models\Link::exists($link->id));
    }

    public function testDeleteRedirectsToFromIfDeletedFromElsewhere(): void
    {
        $user = $this->login();
        $collection = CollectionFactory::create([
            'owner_id' => $user->owner()->id,
        ]);
        $link = LinkFactory::create([
            'owner_id' => $user->owner()->id,
        ]);
        $collection->addLinks([$link], by: $user);
        $from = \Minz\Url::absoluteFor('source', ['id' => $collection->id]);

        $response = $this->appRun('POST', "/links/{$link->id}/delete", [
            'csrf_token' => $this->csrfToken(forms\links\DeleteLink::class),
        ], headers: [
            'Referer' => $from,
        ]);

        $this->assertResponseCode($response, 302, $from);
        $this->assertFalse(models\Link::exists($link->id));
    }

    public function testDeleteWorksIfLinkIsOwnedByOrganisationOfUser(): void
    {
        $user = $this->login();
        $organisation = OrganisationFactory::create();
        $organisation->addMember($user, 'member', 'support');
        $link = LinkFactory::create([
            'owner_id' => $organisation->defaultTeam()->owner()->id,
        ]);

        $response = $this->appRun('POST', "/links/{$link->id}/delete", [
            'csrf_token' => $this->csrfToken(forms\links\DeleteLink::class),
        ]);

        $this->assertResponseCode($response, 302);
        $this->assertFalse(models\Link::exists($link->id));
    }

    public function testDeleteRedirectsIfNotConnected(): void
    {
        $user = UserFactory::create();
        $link = LinkFactory::create([
            'owner_id' => $user->owner()->id,
        ]);

        $response = $this->appRun('POST', "/links/{$link->id}/delete", [
            'csrf_token' => $this->csrfToken(forms\links\DeleteLink::class),
        ]);

        $this->assertResponseCode($response, 302, '/login?redirect_to=%2F');
        $this->assertTrue(models\Link::exists($link->id));
    }

    public function testDeleteFailsIfLinkIsNotOwned(): void
    {
        $this->login();
        $other_user = UserFactory::create();
        $link = LinkFactory::create([
            'owner_id' => $other_user->owner()->id,
        ]);

        $response = $this->appRun('POST', "/links/{$link->id}/delete", [
            'csrf_token' => $this->csrfToken(forms\links\DeleteLink::class),
        ]);

        $this->assertResponseCode($response, 403);
        $this->assertTrue(models\Link::exists($link->id));
    }

    public function testDeleteFailsIfCsrfIsInvalid(): void
    {
        $user = $this->login();
        $link = LinkFactory::create([
            'owner_id' => $user->owner()->id,
        ]);

        $response = $this->appRun('POST', "/links/{$link->id}/delete", [
            'csrf_token' => 'not the token',
        ]);

        $this->assertResponseCode($response, 302, '/');
        $this->assertTrue(models\Link::exists($link->id));
        $error = utils\Notification::popError();
        $this->assertStringContainsString('A security verification failed', $error);
    }
}
