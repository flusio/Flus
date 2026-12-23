<?php

namespace App\controllers\organisations;

use tests\factories\OrganisationEventFactory;
use tests\factories\OrganisationFactory;
use tests\factories\UserFactory;

class EventsTest extends \PHPUnit\Framework\TestCase
{
    use \Minz\Tests\ApplicationHelper;
    use \Minz\Tests\InitializerHelper;
    use \Minz\Tests\ResponseAsserts;
    use \Minz\Tests\TimeHelper;
    use \tests\LoginHelper;

    public function testIndexRendersCorrectly(): void
    {
        $user = $this->login();
        $organisation = OrganisationFactory::create();
        $organisation->addMember($user, 'admin');
        $actor = UserFactory::create([
            'username' => 'Alix Hambourg',
        ]);
        OrganisationEventFactory::create([
            'type' => 'name_changed',
            'organisation_id' => $organisation->id,
            'organisation_name' => 'Flus Corp',
            'actor_user_id' => $actor->id,
            'actor_label' => 'Alix Hambourg',
            'metadata' => ['new_name' => 'Acme Corp'],
        ]);

        $response = $this->appRun('GET', "/organisations/{$organisation->id}/events");

        $this->assertResponseCode($response, 200);
        $this->assertResponseTemplateName($response, 'organisations/events/index.html.twig');
        $this->assertResponseContains($response, 'Name changed from “Flus Corp” to “Acme Corp”');
        $this->assertResponseContains($response, 'Alix Hambourg');
    }

    public function testIndexRendersTheCurrentUsernameOfTheActor(): void
    {
        $user = $this->login();
        $organisation = OrganisationFactory::create();
        $organisation->addMember($user, 'admin');
        $actor = UserFactory::create([
            'username' => 'Alix Hambourg',
        ]);
        OrganisationEventFactory::create([
            'type' => 'logo_changed',
            'organisation_id' => $organisation->id,
            'actor_user_id' => $actor->id,
            'actor_label' => 'Benedict Aphone',
        ]);

        $response = $this->appRun('GET', "/organisations/{$organisation->id}/events");

        $this->assertResponseCode($response, 200);
        $this->assertResponseContains($response, 'Alix Hambourg');
        $this->assertResponseNotContains($response, 'Benedict Aphone');
    }

    public function testIndexRendersTheLabelIfTheAccountOfTheActorIsDeleted(): void
    {
        $user = $this->login();
        $organisation = OrganisationFactory::create();
        $organisation->addMember($user, 'admin');
        $actor = UserFactory::create([
            'username' => 'Alix Hambourg',
        ]);
        OrganisationEventFactory::create([
            'type' => 'logo_changed',
            'organisation_id' => $organisation->id,
            'actor_user_id' => $actor->id,
            'actor_label' => 'Alix Hambourg',
        ]);
        $actor->remove();

        $response = $this->appRun('GET', "/organisations/{$organisation->id}/events");

        $this->assertResponseCode($response, 200);
        $this->assertResponseContains($response, 'Logo changed');
        $this->assertResponseContains($response, 'Alix Hambourg');
    }

    public function testIndexDoesNotRenderTheEventsOfOtherOrganisations(): void
    {
        $user = $this->login();
        $organisation = OrganisationFactory::create();
        $organisation->addMember($user, 'admin');
        $other_organisation = OrganisationFactory::create();
        OrganisationEventFactory::create([
            'type' => 'name_changed',
            'organisation_id' => $other_organisation->id,
            'organisation_name' => 'Flus Corp',
            'metadata' => ['new_name' => 'Acme Corp'],
        ]);

        $response = $this->appRun('GET', "/organisations/{$organisation->id}/events");

        $this->assertResponseCode($response, 200);
        $this->assertResponseNotContains($response, 'Flus Corp');
        $this->assertResponseNotContains($response, 'Acme Corp');
    }

    public function testIndexRendersTheCurrentMonthByDefault(): void
    {
        $this->freeze(new \DateTimeImmutable('2026-12-23'));
        $user = $this->login();
        $organisation = OrganisationFactory::create();
        $organisation->addMember($user, 'admin');
        OrganisationEventFactory::create([
            'created_at' => new \DateTimeImmutable('2026-11-30'),
            'type' => 'logo_changed',
            'organisation_id' => $organisation->id,
        ]);

        $response = $this->appRun('GET', "/organisations/{$organisation->id}/events");

        $this->assertResponseCode($response, 200);
        $this->assertResponseContains($response, 'December 2026');
        $this->assertResponseContains($response, 'No administration action was recorded this month.');
        $this->assertResponseNotContains($response, 'Logo changed');
    }

    public function testIndexRendersOnlyTheEventsOfTheGivenMonth(): void
    {
        $this->freeze(new \DateTimeImmutable('2026-12-23'));
        $user = $this->login();
        $organisation = OrganisationFactory::create();
        $organisation->addMember($user, 'admin');
        OrganisationEventFactory::create([
            'created_at' => new \DateTimeImmutable('2026-11-30'),
            'type' => 'name_changed',
            'organisation_id' => $organisation->id,
            'organisation_name' => 'Flus Corp',
            'metadata' => ['new_name' => 'Acme Corp'],
        ]);
        OrganisationEventFactory::create([
            'created_at' => new \DateTimeImmutable('2026-12-01'),
            'type' => 'logo_changed',
            'organisation_id' => $organisation->id,
        ]);

        $response = $this->appRun('GET', "/organisations/{$organisation->id}/events", [
            'month' => '2026-11',
        ]);

        $this->assertResponseCode($response, 200);
        $this->assertResponseContains($response, 'Name changed from “Flus Corp” to “Acme Corp”');
        $this->assertResponseNotContains($response, 'Logo changed');
        $this->assertResponseContains($response, 'Oct 2026');
        $this->assertResponseContains($response, 'Dec 2026');
    }

    public function testIndexRedirectsIfNotConnected(): void
    {
        $organisation = OrganisationFactory::create();
        $redirect_to = urlencode("/organisations/{$organisation->id}/events");

        $response = $this->appRun('GET', "/organisations/{$organisation->id}/events");

        $this->assertResponseCode($response, 302, "/login?redirect_to={$redirect_to}");
    }

    public function testIndexFailsIfOrganisationDoesNotExist(): void
    {
        $this->login();

        $response = $this->appRun('GET', '/organisations/not-an-id/events');

        $this->assertResponseCode($response, 404);
    }

    public function testIndexFailsIfUserIsNotAdminOfTheOrganisation(): void
    {
        $user = $this->login();
        $organisation = OrganisationFactory::create();
        $organisation->addMember($user, 'member');
        OrganisationEventFactory::create([
            'type' => 'logo_changed',
            'organisation_id' => $organisation->id,
        ]);

        $response = $this->appRun('GET', "/organisations/{$organisation->id}/events");

        $this->assertResponseCode($response, 403);
        $this->assertResponseNotContains($response, 'Logo changed');
    }

    public function testIndexFailsIfMonthIsInvalid(): void
    {
        $user = $this->login();
        $organisation = OrganisationFactory::create();
        $organisation->addMember($user, 'admin');

        $response = $this->appRun('GET', "/organisations/{$organisation->id}/events", [
            'month' => 'not a month',
        ]);

        $this->assertResponseCode($response, 404);
    }

    public function testIndexFailsIfMonthIsInTheFuture(): void
    {
        $this->freeze(new \DateTimeImmutable('2026-12-23'));
        $user = $this->login();
        $organisation = OrganisationFactory::create();
        $organisation->addMember($user, 'admin');

        $response = $this->appRun('GET', "/organisations/{$organisation->id}/events", [
            'month' => '2027-01',
        ]);

        $this->assertResponseCode($response, 404);
    }

    public function testIndexFailsIfMonthIsOlderThanTheRetentionPeriod(): void
    {
        $this->freeze(new \DateTimeImmutable('2026-12-23'));
        $user = $this->login();
        $organisation = OrganisationFactory::create();
        $organisation->addMember($user, 'admin');

        $response = $this->appRun('GET', "/organisations/{$organisation->id}/events", [
            'month' => '2025-11',
        ]);

        $this->assertResponseCode($response, 404);
    }
}
