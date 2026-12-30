<?php

namespace App\controllers;

use App\forms;
use App\models;
use App\utils;
use tests\factories\CollectionFactory;
use tests\factories\LinkFactory;
use tests\factories\OrganisationFactory;
use tests\factories\UserFactory;

class OrganisationsTest extends \PHPUnit\Framework\TestCase
{
    use \Minz\Tests\ApplicationHelper;
    use \Minz\Tests\CsrfHelper;
    use \Minz\Tests\InitializerHelper;
    use \Minz\Tests\ResponseAsserts;
    use \Minz\Tests\TimeHelper;
    use \tests\FakerHelper;
    use \tests\LoginHelper;

    public function testShowRendersCorrectly(): void
    {
        $user = $this->login();
        $organisation = OrganisationFactory::create([
            'name' => 'Flus Corp',
        ]);
        $organisation->addMember($user, 'admin', 'support');

        $response = $this->appRun('GET', "/organisations/{$organisation->id}");

        $this->assertResponseCode($response, 200);
        $this->assertResponseTemplateName($response, 'organisations/show.html.twig');
        $this->assertResponseContains($response, 'Flus Corp');
    }

    public function testShowListsTheLastActivityEntries(): void
    {
        $this->freeze(new \DateTimeImmutable('2026-11-11 08:30'));
        $user = $this->login();
        $organisation = OrganisationFactory::create();
        $organisation->addMember($user, 'member', 'support');
        foreach (range(1, 10) as $number) {
            CollectionFactory::create([
                'owner_id' => $organisation->defaultTeam()->owner()->id,
                'user_id' => $user->id,
                'name' => "Watch number {$number}",
                'created_at' => \Minz\Time::ago($number, 'hours'),
            ]);
        }

        $response = $this->appRun('GET', "/organisations/{$organisation->id}");

        $this->assertResponseCode($response, 200);
        // The first entry is the arrival of the user.
        $this->assertResponseContains($response, 'joined the organisation');
        $this->assertResponseContains($response, 'Watch number 1');
        $this->assertResponseContains($response, 'Watch number 9');
        $this->assertResponseContains($response, '8 hours ago');
        $this->assertResponseContains($response, '10 Nov');
        $this->assertResponseNotContains($response, 'Watch number 10');
    }

    public function testShowWarnsTheMembersIfTheOrganisationHasNoAdmin(): void
    {
        $user = $this->login();
        $organisation = OrganisationFactory::create();
        $organisation->addMember($user, 'member', 'support');

        $response = $this->appRun('GET', "/organisations/{$organisation->id}");

        $this->assertResponseCode($response, 200);
        $this->assertResponseContains($response, 'This organisation no longer has an admin.');
    }

    public function testShowRedirectsIfNotConnected(): void
    {
        $organisation = OrganisationFactory::create();

        $response = $this->appRun('GET', "/organisations/{$organisation->id}");

        $redirect_to = urlencode("/organisations/{$organisation->id}");
        $this->assertResponseCode($response, 302, "/login?redirect_to={$redirect_to}");
    }

    public function testShowFailsIfOrganisationDoesNotExist(): void
    {
        $this->login();

        $response = $this->appRun('GET', '/organisations/unknown');

        $this->assertResponseCode($response, 404);
    }

    public function testShowFailsIfUserIsNotMemberOfTheOrganisation(): void
    {
        $this->login();
        $organisation = OrganisationFactory::create();

        $response = $this->appRun('GET', "/organisations/{$organisation->id}");

        $this->assertResponseCode($response, 403);
    }

    public function testEditRendersCorrectly(): void
    {
        $user = $this->login();
        $organisation = OrganisationFactory::create();
        $organisation->addMember($user, 'admin', 'support');

        $response = $this->appRun('GET', "/organisations/{$organisation->id}/edit");

        $this->assertResponseCode($response, 200);
        $this->assertResponseTemplateName($response, 'organisations/edit.html.twig');
        $this->assertResponseContains($response, 'Organisation settings');
    }

    public function testEditFailsIfUserIsNotAdminOfTheOrganisation(): void
    {
        $user = $this->login();
        $organisation = OrganisationFactory::create();
        $organisation->addMember($user, 'member', 'support');

        $response = $this->appRun('GET', "/organisations/{$organisation->id}/edit");

        $this->assertResponseCode($response, 403);
    }

    public function testUpdateChangesTheNameAndRedirects(): void
    {
        $user = $this->login();
        $organisation = OrganisationFactory::create([
            'name' => 'Old name',
        ]);
        $organisation->addMember($user, 'admin', 'support');

        $response = $this->appRun('POST', "/organisations/{$organisation->id}/edit", [
            'csrf_token' => $this->csrfToken(forms\organisations\Organisation::class),
            'name' => 'New name',
        ]);

        $this->assertResponseCode($response, 302, "/organisations/{$organisation->id}/edit");
        $organisation = $organisation->reload();
        $this->assertSame('New name', $organisation->name);
    }

    public function testUpdateRecordsAnEvent(): void
    {
        $user = $this->login([
            'username' => 'Alix Hambourg',
        ]);
        $organisation = OrganisationFactory::create([
            'name' => 'Old name',
        ]);
        $organisation->addMember($user, 'admin', 'support');

        $response = $this->appRun('POST', "/organisations/{$organisation->id}/edit", [
            'csrf_token' => $this->csrfToken(forms\organisations\Organisation::class),
            'name' => 'New name',
        ]);

        $this->assertResponseCode($response, 302, "/organisations/{$organisation->id}/edit");
        $event = models\OrganisationEvent::requireBy([
            'organisation_id' => $organisation->id,
            'type' => 'name_changed',
        ]);
        $this->assertSame('Old name', $event->organisation_name);
        $this->assertSame(['new_name' => 'New name'], $event->metadata);
        $this->assertSame('user', $event->actor_type);
        $this->assertSame($user->id, $event->actor_user_id);
        $this->assertSame('Alix Hambourg', $event->actor_label);
    }

    public function testUpdateDoesNotRecordAnEventIfTheNameDoesNotChange(): void
    {
        $user = $this->login();
        $organisation = OrganisationFactory::create([
            'name' => 'Old name',
        ]);
        $organisation->addMember($user, 'admin', 'support');

        $response = $this->appRun('POST', "/organisations/{$organisation->id}/edit", [
            'csrf_token' => $this->csrfToken(forms\organisations\Organisation::class),
            'name' => 'Old name',
        ]);

        $this->assertResponseCode($response, 302, "/organisations/{$organisation->id}/edit");
        $this->assertFalse(models\OrganisationEvent::existsBy([
            'organisation_id' => $organisation->id,
            'type' => 'name_changed',
        ]));
    }

    public function testUpdateFailsIfUserIsNotAdminOfTheOrganisation(): void
    {
        $user = $this->login();
        $organisation = OrganisationFactory::create([
            'name' => 'Old name',
        ]);
        $organisation->addMember($user, 'member', 'support');

        $response = $this->appRun('POST', "/organisations/{$organisation->id}/edit", [
            'csrf_token' => $this->csrfToken(forms\organisations\Organisation::class),
            'name' => 'New name',
        ]);

        $this->assertResponseCode($response, 403);
        $organisation = $organisation->reload();
        $this->assertSame('Old name', $organisation->name);
    }

    public function testUpdateFailsIfCsrfIsInvalid(): void
    {
        $user = $this->login();
        $organisation = OrganisationFactory::create([
            'name' => 'Old name',
        ]);
        $organisation->addMember($user, 'admin', 'support');

        $response = $this->appRun('POST', "/organisations/{$organisation->id}/edit", [
            'csrf_token' => 'not the token',
            'name' => 'New name',
        ]);

        $this->assertResponseCode($response, 400);
        $this->assertResponseContains($response, 'A security verification failed');
        $organisation = $organisation->reload();
        $this->assertSame('Old name', $organisation->name);
    }

    public function testUpdateFailsIfNameIsMissing(): void
    {
        $user = $this->login();
        $organisation = OrganisationFactory::create([
            'name' => 'Old name',
        ]);
        $organisation->addMember($user, 'admin', 'support');

        $response = $this->appRun('POST', "/organisations/{$organisation->id}/edit", [
            'csrf_token' => $this->csrfToken(forms\organisations\Organisation::class),
            'name' => '',
        ]);

        $this->assertResponseCode($response, 400);
        $this->assertResponseContains($response, 'The name is required');
        $organisation = $organisation->reload();
        $this->assertSame('Old name', $organisation->name);
    }

    public function testDeletionRendersCorrectly(): void
    {
        $user = $this->login();
        $organisation = OrganisationFactory::create([
            'name' => 'Flus Corp',
        ]);
        $organisation->addMember($user, 'admin', 'support');
        $owner = $organisation->defaultTeam()->owner();
        CollectionFactory::create([
            'owner_id' => $owner->id,
            'user_id' => $user->id,
        ]);
        LinkFactory::create([
            'owner_id' => $owner->id,
        ]);
        LinkFactory::create([
            'owner_id' => $owner->id,
        ]);

        $response = $this->appRun('GET', "/organisations/{$organisation->id}/deletion");

        $this->assertResponseCode($response, 200);
        $this->assertResponseTemplateName($response, 'organisations/deletion.html.twig');
        $this->assertResponseContains($response, 'You’re about to delete the organisation Flus Corp.');
        $this->assertResponseContains($response, '1 collection');
        $this->assertResponseContains($response, '2 links, with their notes');
    }

    public function testDeletionFailsIfUserIsNotAdminOfTheOrganisation(): void
    {
        $user = $this->login();
        $organisation = OrganisationFactory::create();
        $organisation->addMember($user, 'member', 'support');

        $response = $this->appRun('GET', "/organisations/{$organisation->id}/deletion");

        $this->assertResponseCode($response, 403);
    }

    public function testDeleteRemovesTheOrganisationWithItsDataAndRedirects(): void
    {
        /** @var string */
        $password = $this->fake('password');
        $user = $this->login([
            'password_hash' => models\User::passwordHash($password),
        ]);
        $organisation = OrganisationFactory::create();
        $organisation->addMember($user, 'admin', 'support');
        $owner = $organisation->defaultTeam()->owner();
        $collection = CollectionFactory::create([
            'owner_id' => $owner->id,
            'user_id' => $user->id,
        ]);
        $link = LinkFactory::create([
            'owner_id' => $owner->id,
        ]);

        $response = $this->appRun('POST', "/organisations/{$organisation->id}/deletion", [
            'csrf_token' => $this->csrfToken(forms\organisations\DeleteOrganisation::class),
            'password' => $password,
        ]);

        $this->assertResponseCode($response, 302, '/');
        $success = utils\Notification::popSuccess();
        $this->assertSame('The organisation and its data are now deleted.', $success);
        $this->assertFalse(models\Organisation::exists($organisation->id));
        $this->assertFalse(models\Collection::exists($collection->id));
        $this->assertFalse(models\Link::exists($link->id));
    }

    public function testDeleteRecordsAnEvent(): void
    {
        /** @var string */
        $password = $this->fake('password');
        $user = $this->login([
            'password_hash' => models\User::passwordHash($password),
            'username' => 'Alix Hambourg',
        ]);
        $organisation = OrganisationFactory::create([
            'name' => 'Flus Corp',
        ]);
        $organisation->addMember($user, 'admin', 'support');

        $response = $this->appRun('POST', "/organisations/{$organisation->id}/deletion", [
            'csrf_token' => $this->csrfToken(forms\organisations\DeleteOrganisation::class),
            'password' => $password,
        ]);

        $this->assertResponseCode($response, 302, '/');
        $this->assertFalse(models\Organisation::exists($organisation->id));
        $event = models\OrganisationEvent::requireBy([
            'organisation_id' => $organisation->id,
            'type' => 'organisation_deleted',
        ]);
        $this->assertSame('Flus Corp', $event->organisation_name);
        $this->assertSame('user', $event->actor_type);
        $this->assertSame($user->id, $event->actor_user_id);
        $this->assertSame('Alix Hambourg', $event->actor_label);
        $this->assertNull($event->target_type);
    }

    public function testDeleteKeepsTheAccountsAndThePersonalDataOfTheMembers(): void
    {
        /** @var string */
        $password = $this->fake('password');
        $user = $this->login([
            'password_hash' => models\User::passwordHash($password),
        ]);
        $other_user = UserFactory::create();
        $organisation = OrganisationFactory::create();
        $organisation->addMember($user, 'admin', 'support');
        $organisation->addMember($other_user, 'member', 'support');
        $personal_collection = CollectionFactory::create([
            'owner_id' => $other_user->owner()->id,
        ]);
        $personal_link = LinkFactory::create([
            'owner_id' => $other_user->owner()->id,
        ]);

        $response = $this->appRun('POST', "/organisations/{$organisation->id}/deletion", [
            'csrf_token' => $this->csrfToken(forms\organisations\DeleteOrganisation::class),
            'password' => $password,
        ]);

        $this->assertResponseCode($response, 302, '/');
        $this->assertFalse(models\Organisation::exists($organisation->id));
        $this->assertTrue(models\User::exists($user->id));
        $this->assertTrue(models\User::exists($other_user->id));
        $this->assertTrue(models\Collection::exists($personal_collection->id));
        $this->assertTrue(models\Link::exists($personal_link->id));
    }

    public function testDeleteRedirectsIfNotConnected(): void
    {
        $organisation = OrganisationFactory::create();

        $response = $this->appRun('POST', "/organisations/{$organisation->id}/deletion", [
            'csrf_token' => $this->csrfToken(forms\organisations\DeleteOrganisation::class),
            'password' => $this->fake('password'),
        ]);

        $redirect_to = urlencode("/organisations/{$organisation->id}/deletion");
        $this->assertResponseCode($response, 302, "/login?redirect_to={$redirect_to}");
        $this->assertTrue(models\Organisation::exists($organisation->id));
    }

    public function testDeleteFailsIfUserIsNotAdminOfTheOrganisation(): void
    {
        /** @var string */
        $password = $this->fake('password');
        $user = $this->login([
            'password_hash' => models\User::passwordHash($password),
        ]);
        $organisation = OrganisationFactory::create();
        $organisation->addMember($user, 'member', 'support');

        $response = $this->appRun('POST', "/organisations/{$organisation->id}/deletion", [
            'csrf_token' => $this->csrfToken(forms\organisations\DeleteOrganisation::class),
            'password' => $password,
        ]);

        $this->assertResponseCode($response, 403);
        $this->assertTrue(models\Organisation::exists($organisation->id));
    }

    public function testDeleteFailsIfUserIsNotMemberOfTheOrganisation(): void
    {
        /** @var string */
        $password = $this->fake('password');
        $this->login([
            'password_hash' => models\User::passwordHash($password),
        ]);
        $organisation = OrganisationFactory::create();

        $response = $this->appRun('POST', "/organisations/{$organisation->id}/deletion", [
            'csrf_token' => $this->csrfToken(forms\organisations\DeleteOrganisation::class),
            'password' => $password,
        ]);

        $this->assertResponseCode($response, 403);
        $this->assertTrue(models\Organisation::exists($organisation->id));
    }

    public function testDeleteFailsIfPasswordIsIncorrect(): void
    {
        /** @var string */
        $password = $this->fake('password');
        $user = $this->login([
            'password_hash' => models\User::passwordHash($password),
        ]);
        $organisation = OrganisationFactory::create();
        $organisation->addMember($user, 'admin', 'support');

        $response = $this->appRun('POST', "/organisations/{$organisation->id}/deletion", [
            'csrf_token' => $this->csrfToken(forms\organisations\DeleteOrganisation::class),
            'password' => 'not the password',
        ]);

        $this->assertResponseCode($response, 400);
        $this->assertResponseContains($response, 'The password is incorrect.');
        $this->assertTrue(models\Organisation::exists($organisation->id));
    }

    public function testDeleteFailsIfCsrfIsInvalid(): void
    {
        /** @var string */
        $password = $this->fake('password');
        $user = $this->login([
            'password_hash' => models\User::passwordHash($password),
        ]);
        $organisation = OrganisationFactory::create();
        $organisation->addMember($user, 'admin', 'support');

        $response = $this->appRun('POST', "/organisations/{$organisation->id}/deletion", [
            'csrf_token' => 'not the token',
            'password' => $password,
        ]);

        $this->assertResponseCode($response, 400);
        $this->assertResponseContains($response, 'A security verification failed');
        $this->assertTrue(models\Organisation::exists($organisation->id));
    }

    public function testDeleteFailsIfTryingToDeleteWithTheDemoAccount(): void
    {
        \App\Configuration::$application['demo'] = true;

        /** @var string */
        $password = $this->fake('password');
        $user = $this->login([
            'email' => models\User::DEMO_EMAIL,
            'password_hash' => models\User::passwordHash($password),
        ]);
        $organisation = OrganisationFactory::create();
        $organisation->addMember($user, 'admin', 'support');

        $response = $this->appRun('POST', "/organisations/{$organisation->id}/deletion", [
            'csrf_token' => $this->csrfToken(forms\organisations\DeleteOrganisation::class),
            'password' => $password,
        ]);

        \App\Configuration::$application['demo'] = false;
        $this->assertResponseCode($response, 400);
        $this->assertResponseContains($response, 'Sorry but you cannot do that in the demo 😉');
        $this->assertTrue(models\Organisation::exists($organisation->id));
    }
}
