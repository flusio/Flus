<?php

namespace App\controllers\links;

use App\forms;
use App\models;
use tests\factories\LinkFactory;
use tests\factories\OrganisationFactory;
use tests\factories\UserFactory;

class RepairingTest extends \PHPUnit\Framework\TestCase
{
    use \Minz\Tests\ApplicationHelper;
    use \Minz\Tests\CsrfHelper;
    use \Minz\Tests\InitializerHelper;
    use \Minz\Tests\ResponseAsserts;
    use \tests\FakerHelper;
    use \tests\HttpHelper;
    use \tests\LoginHelper;

    public function testNewRendersCorrectly(): void
    {
        $user = $this->login();
        /** @var string */
        $url = $this->fake('url');
        $link = LinkFactory::create([
            'owner_id' => $user->owner()->id,
            'url' => $url,
        ]);

        $response = $this->appRun('GET', "/links/{$link->id}/repair");

        $this->assertResponseCode($response, 200);
        $this->assertResponseTemplateName($response, 'links/repairing/new.html.twig');
        $this->assertResponseContains($response, $url);
    }

    public function testNewRedirectsToLoginIfNotConnected(): void
    {
        $user = UserFactory::create();
        /** @var string */
        $url = $this->fake('url');
        $link = LinkFactory::create([
            'owner_id' => $user->owner()->id,
            'url' => $url,
        ]);

        $response = $this->appRun('GET', "/links/{$link->id}/repair");

        $this->assertResponseCode($response, 302, "/login?redirect_to=%2Flinks%2F{$link->id}%2Frepair");
    }

    public function testNewFailsIfTheLinkDoesNotExist(): void
    {
        $user = $this->login();
        /** @var string */
        $url = $this->fake('url');
        LinkFactory::create([
            'owner_id' => $user->owner()->id,
            'url' => $url,
        ]);

        $response = $this->appRun('GET', '/links/not-an-id/repair');

        $this->assertResponseCode($response, 404);
    }

    public function testNewFailsIfTheUserHasNoAccessToTheLink(): void
    {
        $this->login();
        $other_user = UserFactory::create();
        /** @var string */
        $url = $this->fake('url');
        $link = LinkFactory::create([
            'owner_id' => $other_user->owner()->id,
            'url' => $url,
        ]);

        $response = $this->appRun('GET', "/links/{$link->id}/repair");

        $this->assertResponseCode($response, 403);
    }

    public function testCreateChangesTheUrlAndRedirect(): void
    {
        $user = $this->login();
        /** @var string */
        $old_url = $this->fakeUnique('url');
        $new_url = 'https://flus.fr/carnet/index.html';
        /** @var string */
        $old_title = $this->fake('sentence');
        $old_reading_time = 9999;
        $old_illustration = 'old.png';
        $link = LinkFactory::create([
            'owner_id' => $user->owner()->id,
            'url' => $old_url,
            'title' => $old_title,
            'reading_time' => $old_reading_time,
            'image_filename' => $old_illustration,
            'fetched_code' => 404,
        ]);
        $this->mockHttpWithFixture($new_url, 'responses/flus.fr_carnet_index.html');

        $response = $this->appRun('POST', "/links/{$link->id}/repair", [
            'url' => $new_url,
            'force_sync' => false,
            'csrf_token' => $this->csrfToken(forms\links\RepairLink::class),
        ]);

        $this->assertResponseCode($response, 302, "/links/{$link->id}/repair");
        $link = $link->reload();
        $this->assertSame($new_url, $link->url);
        $this->assertSame($old_title, $link->title);
        $this->assertSame($old_reading_time, $link->reading_time);
        $this->assertSame($old_illustration, $link->image_filename);
        $this->assertSame(200, $link->fetched_code);
    }

    public function testCreateResynchronizesTheInfoIfForced(): void
    {
        $user = $this->login();
        /** @var string */
        $old_url = $this->fakeUnique('url');
        $new_url = 'https://flus.fr/carnet/index.html';
        /** @var string */
        $old_title = $this->fake('sentence');
        $old_reading_time = 9999;
        $old_illustration = 'old.png';
        $link = LinkFactory::create([
            'owner_id' => $user->owner()->id,
            'url' => $old_url,
            'title' => $old_title,
            'reading_time' => $old_reading_time,
            'image_filename' => $old_illustration,
        ]);
        $card_url = 'https://flus.fr/carnet/card.png';
        $this->mockHttpWithFixture($new_url, 'responses/flus.fr_carnet_index.html');
        $this->mockHttpWithFile($card_url, 'public/static/og-card.png');

        $response = $this->appRun('POST', "/links/{$link->id}/repair", [
            'url' => $new_url,
            'force_sync' => true,
            'csrf_token' => $this->csrfToken(forms\links\RepairLink::class),
        ]);

        $this->assertResponseCode($response, 302, "/links/{$link->id}/repair");
        $link = $link->reload();
        $this->assertSame($new_url, $link->url);
        $this->assertSame('Carnet de Flus', $link->title);
        $this->assertSame(0, $link->reading_time);
        $this->assertNotSame($old_illustration, $link->image_filename);
    }

    public function testCreateMarksTheLinkAsAccessibleIfSet(): void
    {
        $user = $this->login();
        /** @var string */
        $url = $this->fakeUnique('url');
        $link = LinkFactory::create([
            'owner_id' => $user->owner()->id,
            'url' => $url,
        ]);
        $this->mockHttpWithResponse($url, <<<TEXT
            HTTP/2 404
            Content-type: text/html

            Not found!
            TEXT
        );

        $response = $this->appRun('POST', "/links/{$link->id}/repair", [
            'url' => $url,
            'mark_as_accessible' => true,
            'csrf_token' => $this->csrfToken(forms\links\RepairLink::class),
        ]);

        $this->assertResponseCode($response, 302, "/links/{$link->id}/repair");
        $link = $link->reload();
        $this->assertSame($url, $link->url);
        $this->assertTrue($link->isInaccessibleToServer());
        $this->assertTrue($link->isAccessibleToUser());
        $this->assertFalse($link->isInaccessible());
    }

    public function testCreateDismissesTheOldUrl(): void
    {
        $user = $this->login();
        /** @var string */
        $old_url = $this->fakeUnique('url');
        $new_url = 'https://flus.fr/carnet/index.html';
        /** @var string */
        $old_title = $this->fake('sentence');
        $old_reading_time = 9999;
        $old_illustration = 'old.png';
        $link = LinkFactory::create([
            'owner_id' => $user->owner()->id,
            'url' => $old_url,
            'title' => $old_title,
            'reading_time' => $old_reading_time,
            'image_filename' => $old_illustration,
            'fetched_code' => 404,
        ]);
        $this->mockHttpWithFixture($new_url, 'responses/flus.fr_carnet_index.html');

        $response = $this->appRun('POST', "/links/{$link->id}/repair", [
            'url' => $new_url,
            'force_sync' => false,
            'csrf_token' => $this->csrfToken(forms\links\RepairLink::class),
        ]);

        $this->assertResponseCode($response, 302, "/links/{$link->id}/repair");
        $this->assertTrue($user->hasDismissed($link));
        // The old URL is not copied in case of dismissing.
        $this->assertSame(1, models\Link::countBy([
            'user_id' => $user->id,
        ]));
    }

    public function testCreateTransfersTheReadLaterStatusToTheNewUrl(): void
    {
        $user = $this->login();
        /** @var string */
        $old_url = $this->fakeUnique('url');
        $new_url = 'https://flus.fr/carnet/index.html';
        $link = LinkFactory::create([
            'owner_id' => $user->owner()->id,
            'url' => $old_url,
        ]);
        $user->markAsReadLater($link);
        $this->mockHttpWithFixture($new_url, 'responses/flus.fr_carnet_index.html');

        $response = $this->appRun('POST', "/links/{$link->id}/repair", [
            'url' => $new_url,
            'force_sync' => false,
            'csrf_token' => $this->csrfToken(forms\links\RepairLink::class),
        ]);

        $this->assertResponseCode($response, 302, "/links/{$link->id}/repair");
        $read_later_list = $user->readLaterList();
        $read_later_links = $read_later_list->links();
        $this->assertSame(1, count($read_later_links));
        $this->assertSame($link->id, $read_later_links[0]->id);
        $this->assertSame($new_url, $read_later_links[0]->url);
        $this->assertFalse($user->hasReadLater($link));
    }

    public function testCreateTransfersTheReadStatusToTheNewUrl(): void
    {
        $user = $this->login();
        /** @var string */
        $old_url = $this->fakeUnique('url');
        $new_url = 'https://flus.fr/carnet/index.html';
        $link = LinkFactory::create([
            'owner_id' => $user->owner()->id,
            'url' => $old_url,
        ]);
        $user->markAsRead($link);
        $this->mockHttpWithFixture($new_url, 'responses/flus.fr_carnet_index.html');

        $response = $this->appRun('POST', "/links/{$link->id}/repair", [
            'url' => $new_url,
            'force_sync' => false,
            'csrf_token' => $this->csrfToken(forms\links\RepairLink::class),
        ]);

        $this->assertResponseCode($response, 302, "/links/{$link->id}/repair");
        $read_list = $user->readList();
        $read_links = $read_list->links();
        $this->assertSame(1, count($read_links));
        $this->assertSame($link->id, $read_links[0]->id);
        $this->assertSame($new_url, $read_links[0]->url);
        $this->assertFalse($user->hasRead($link));
    }

    public function testCreateKeepsTheExistingStatusOfTheNewUrl(): void
    {
        $user = $this->login();
        /** @var string */
        $old_url = $this->fakeUnique('url');
        $new_url = 'https://flus.fr/carnet/index.html';
        $link = LinkFactory::create([
            'owner_id' => $user->owner()->id,
            'url' => $old_url,
        ]);
        $other_link = LinkFactory::create([
            'owner_id' => UserFactory::create()->owner()->id,
            'url' => $new_url,
        ]);
        $user->markAsReadLater($link);
        $user->markAsRead($other_link);
        $this->mockHttpWithFixture($new_url, 'responses/flus.fr_carnet_index.html');

        $response = $this->appRun('POST', "/links/{$link->id}/repair", [
            'url' => $new_url,
            'force_sync' => false,
            'csrf_token' => $this->csrfToken(forms\links\RepairLink::class),
        ]);

        $this->assertResponseCode($response, 302, "/links/{$link->id}/repair");
        $link = $link->reload();
        $this->assertTrue($user->hasRead($link));
        $this->assertTrue($user->hasReadLater($link));
    }

    public function testCreateDoesNotDismissTheUrlIfUnchanged(): void
    {
        $user = $this->login();
        /** @var string */
        $url = $this->fakeUnique('url');
        $link = LinkFactory::create([
            'owner_id' => $user->owner()->id,
            'url' => $url,
        ]);
        $this->mockHttpWithFixture($url, 'responses/flus.fr_carnet_index.html');

        $response = $this->appRun('POST', "/links/{$link->id}/repair", [
            'url' => $url,
            'csrf_token' => $this->csrfToken(forms\links\RepairLink::class),
        ]);

        $this->assertResponseCode($response, 302, "/links/{$link->id}/repair");
        $this->assertFalse($user->hasDismissed($link));
    }

    public function testCreateWorksIfLinkIsOwnedByOrganisationOfUser(): void
    {
        $user = $this->login();
        $organisation = OrganisationFactory::create();
        $organisation->addMember($user, 'member', 'support');
        /** @var string */
        $old_url = $this->fakeUnique('url');
        $new_url = 'https://flus.fr/carnet/index.html';
        $link = LinkFactory::create([
            'owner_id' => $organisation->defaultTeam()->owner()->id,
            'url' => $old_url,
            'fetched_code' => 404,
        ]);
        $this->mockHttpWithFixture($new_url, 'responses/flus.fr_carnet_index.html');

        $response = $this->appRun('POST', "/links/{$link->id}/repair", [
            'url' => $new_url,
            'force_sync' => false,
            'csrf_token' => $this->csrfToken(forms\links\RepairLink::class),
        ]);

        $this->assertResponseCode($response, 302, "/links/{$link->id}/repair");
        $link = $link->reload();
        $this->assertSame($new_url, $link->url);
        $this->assertSame($organisation->defaultTeam()->owner()->id, $link->owner_id);
    }

    public function testCreateRedirectsIfNotConnected(): void
    {
        $user = UserFactory::create();
        /** @var string */
        $old_url = $this->fakeUnique('url');
        /** @var string */
        $new_url = $this->fakeUnique('url');
        $link = LinkFactory::create([
            'owner_id' => $user->owner()->id,
            'url' => $old_url,
        ]);

        $response = $this->appRun('POST', "/links/{$link->id}/repair", [
            'url' => $new_url,
            'force_sync' => false,
            'csrf_token' => $this->csrfToken(forms\links\RepairLink::class),
        ]);

        $this->assertResponseCode($response, 302, "/login?redirect_to=%2Flinks%2F{$link->id}%2Frepair");
        $link = $link->reload();
        $this->assertSame($old_url, $link->url);
    }

    public function testCreateFailsIfTheLinkDoesNotExist(): void
    {
        $user = $this->login();
        /** @var string */
        $old_url = $this->fakeUnique('url');
        /** @var string */
        $new_url = $this->fakeUnique('url');
        $link = LinkFactory::create([
            'owner_id' => $user->owner()->id,
            'url' => $old_url,
        ]);

        $response = $this->appRun('POST', '/links/not-an-id/repair', [
            'url' => $new_url,
            'force_sync' => false,
            'csrf_token' => $this->csrfToken(forms\links\RepairLink::class),
        ]);

        $this->assertResponseCode($response, 404);
        $link = $link->reload();
        $this->assertSame($old_url, $link->url);
    }

    public function testCreateFailsIfTheUserHasNoAccessToTheLink(): void
    {
        $this->login();
        $other_user = UserFactory::create();
        /** @var string */
        $old_url = $this->fakeUnique('url');
        /** @var string */
        $new_url = $this->fakeUnique('url');
        $link = LinkFactory::create([
            'owner_id' => $other_user->owner()->id,
            'url' => $old_url,
        ]);

        $response = $this->appRun('POST', "/links/{$link->id}/repair", [
            'url' => $new_url,
            'force_sync' => false,
            'csrf_token' => $this->csrfToken(forms\links\RepairLink::class),
        ]);

        $this->assertResponseCode($response, 403);
        $link = $link->reload();
        $this->assertSame($old_url, $link->url);
    }

    public function testCreateFailsIfTheCsrfIsInvalid(): void
    {
        $user = $this->login();
        /** @var string */
        $old_url = $this->fakeUnique('url');
        /** @var string */
        $new_url = $this->fakeUnique('url');
        $link = LinkFactory::create([
            'owner_id' => $user->owner()->id,
            'url' => $old_url,
        ]);

        $response = $this->appRun('POST', "/links/{$link->id}/repair", [
            'url' => $new_url,
            'force_sync' => false,
            'csrf_token' => 'not the token',
        ]);

        $this->assertResponseCode($response, 400);
        $this->assertResponseTemplateName($response, 'links/repairing/new.html.twig');
        $this->assertResponseContains($response, 'A security verification failed');
        $link = $link->reload();
        $this->assertSame($old_url, $link->url);
    }

    public function testCreateFailsIfTheUrlIsInvalid(): void
    {
        $user = $this->login();
        /** @var string */
        $old_url = $this->fakeUnique('url');
        $new_url = 'ftp://example.com';
        $link = LinkFactory::create([
            'owner_id' => $user->owner()->id,
            'url' => $old_url,
        ]);

        $response = $this->appRun('POST', "/links/{$link->id}/repair", [
            'url' => $new_url,
            'force_sync' => false,
            'csrf_token' => $this->csrfToken(forms\links\RepairLink::class),
        ]);

        $this->assertResponseCode($response, 400);
        $this->assertResponseTemplateName($response, 'links/repairing/new.html.twig');
        $this->assertResponseContains($response, 'The link is invalid.');
        $link = $link->reload();
        $this->assertSame($old_url, $link->url);
    }

    public function testCreateFailsIfTheUrlIsAlreadyOwned(): void
    {
        $user = $this->login();
        /** @var string */
        $old_url = $this->fakeUnique('url');
        /** @var string */
        $new_url = $this->fakeUnique('url');
        $link = LinkFactory::create([
            'owner_id' => $user->owner()->id,
            'url' => $old_url,
        ]);
        LinkFactory::create([
            'owner_id' => $user->owner()->id,
            'url' => $new_url,
        ]);

        $response = $this->appRun('POST', "/links/{$link->id}/repair", [
            'url' => $new_url,
            'force_sync' => false,
            'csrf_token' => $this->csrfToken(forms\links\RepairLink::class),
        ]);

        $this->assertResponseCode($response, 400);
        $this->assertResponseContains($response, 'You already have a link with this URL.');
        $link = $link->reload();
        $this->assertSame($old_url, $link->url);
    }

    public function testCreateFailsIfTheUrlIsAlreadyOwnedByTheOrganisation(): void
    {
        $user = $this->login();
        $organisation = OrganisationFactory::create();
        $organisation->addMember($user, 'member', 'support');
        $team_owner = $organisation->defaultTeam()->owner();
        /** @var string */
        $old_url = $this->fakeUnique('url');
        /** @var string */
        $new_url = $this->fakeUnique('url');
        $link = LinkFactory::create([
            'owner_id' => $team_owner->id,
            'url' => $old_url,
        ]);
        LinkFactory::create([
            'owner_id' => $team_owner->id,
            'url' => $new_url,
        ]);

        $response = $this->appRun('POST', "/links/{$link->id}/repair", [
            'url' => $new_url,
            'force_sync' => false,
            'csrf_token' => $this->csrfToken(forms\links\RepairLink::class),
        ]);

        $this->assertResponseCode($response, 400);
        $this->assertResponseContains($response, 'The organisation already has a link with this URL.');
        $link = $link->reload();
        $this->assertSame($old_url, $link->url);
    }
}
