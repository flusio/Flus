<?php

namespace App\controllers\organisations;

use App\models;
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
        $organisation->addMember($user, 'admin', 'support');
        $actor = UserFactory::create([
            'username' => 'Alix Hambourg',
        ]);
        OrganisationEventFactory::record(
            $organisation,
            'name_changed',
            actor: $actor,
            values: [
                'organisation_name' => 'Flus Corp',
                'metadata' => ['new_name' => 'Acme Corp'],
            ],
        );

        $response = $this->appRun('GET', "/organisations/{$organisation->id}/events");

        $this->assertResponseCode($response, 200);
        $this->assertResponseTemplateName($response, 'organisations/events/index.html.twig');
        $this->assertResponseContains($response, 'Alix Hambourg renamed the organisation');
        $this->assertResponseContains($response, 'from “Flus Corp” to “Acme Corp”');
    }

    public function testIndexRendersTheCurrentUsernameOfTheActor(): void
    {
        $user = $this->login();
        $organisation = OrganisationFactory::create();
        $organisation->addMember($user, 'admin', 'support');
        $actor = UserFactory::create([
            'username' => 'Alix Hambourg',
        ]);
        OrganisationEventFactory::record(
            $organisation,
            'logo_changed',
            actor: $actor,
            values: [
                'actor_label' => 'Benedict Aphone',
            ],
        );

        $response = $this->appRun('GET', "/organisations/{$organisation->id}/events");

        $this->assertResponseCode($response, 200);
        $this->assertResponseContains($response, 'Alix Hambourg');
        $this->assertResponseNotContains($response, 'Benedict Aphone');
    }

    public function testIndexRendersTheLabelIfTheAccountOfTheActorIsDeleted(): void
    {
        $user = $this->login();
        $organisation = OrganisationFactory::create();
        $organisation->addMember($user, 'admin', 'support');
        $actor = UserFactory::create([
            'username' => 'Alix Hambourg',
        ]);
        OrganisationEventFactory::record(
            $organisation,
            'logo_changed',
            actor: $actor,
        );
        $actor->remove();

        $response = $this->appRun('GET', "/organisations/{$organisation->id}/events");

        $this->assertResponseCode($response, 200);
        $this->assertResponseContains($response, 'Alix Hambourg changed the logo');
    }

    public function testIndexRendersAFormerMemberOnceTheIdentityIsErased(): void
    {
        $user = $this->login();
        $organisation = OrganisationFactory::create();
        $organisation->addMember($user, 'admin', 'support');
        $actor = UserFactory::create([
            'username' => 'Alix Hambourg',
        ]);
        OrganisationEventFactory::record(
            $organisation,
            'logo_changed',
            actor: $actor,
            values: [
                'actor_erase_at' => \Minz\Time::ago(1, 'day'),
            ],
        );
        models\OrganisationEvent::eraseExpiredIdentities();

        $response = $this->appRun('GET', "/organisations/{$organisation->id}/events");

        $this->assertResponseCode($response, 200);
        $this->assertResponseContains($response, 'Former member changed the logo');
        $this->assertResponseNotContains($response, 'Alix Hambourg');
        $this->assertResponseNotContains($response, "/p/{$actor->id}");
    }

    public function testIndexRendersTheTargetOfAnEvent(): void
    {
        $user = $this->login(['username' => 'Alix Hambourg']);
        $organisation = OrganisationFactory::create();
        $organisation->addMember($user, 'admin', 'support');
        $target = UserFactory::create([
            'username' => 'Charlie Gature',
        ]);
        OrganisationEventFactory::record(
            $organisation,
            'member_removed',
            actor: $user,
            target: $target,
            values: [
                'metadata' => ['via' => 'admin'],
            ],
        );

        $response = $this->appRun('GET', "/organisations/{$organisation->id}/events");

        $this->assertResponseCode($response, 200);
        $this->assertResponseContains($response, 'Alix Hambourg removed');
        $this->assertResponseContains($response, 'Charlie Gature');
    }

    public function testIndexRendersTheEmailOfAnInvitedPersonWithoutTheirAccount(): void
    {
        $user = $this->login(['username' => 'Alix Hambourg']);
        $invited_user = UserFactory::create([
            'email' => 'charlie@example.org',
            'username' => 'Charlie Gature',
        ]);
        $organisation = OrganisationFactory::create();
        $organisation->addMember($user, 'admin', 'support');
        $invitation = new models\Invitation($user, $organisation);
        $invitation->setEmail('charlie@example.org');
        $organisation->sendInvitation($invitation, $user);

        $response = $this->appRun('GET', "/organisations/{$organisation->id}/events");

        $this->assertResponseCode($response, 200);
        $this->assertResponseContains($response, 'Alix Hambourg invited charlie@example.org');
        $this->assertResponseNotContains($response, 'Charlie Gature');
        $this->assertResponseNotContains($response, "/p/{$invited_user->id}");
    }

    public function testIndexDoesNotRenderTheEmailOfAnInvitedPersonOnceErased(): void
    {
        $user = $this->login(['username' => 'Alix Hambourg']);
        $organisation = OrganisationFactory::create();
        $organisation->addMember($user, 'admin', 'support');
        OrganisationEventFactory::record(
            $organisation,
            'invitation_cancelled',
            actor: $user,
            target: 'charlie@example.org',
            values: [
                'target_label' => null,
            ],
        );

        $response = $this->appRun('GET', "/organisations/{$organisation->id}/events");

        $this->assertResponseCode($response, 200);
        $this->assertResponseContains($response, 'Alix Hambourg cancelled the invitation to someone');
        $this->assertResponseNotContains($response, 'charlie@example.org');
    }

    public function testIndexRendersTheSupportAsActor(): void
    {
        $user = $this->login();
        $organisation = OrganisationFactory::create();
        $organisation->addMember($user, 'admin', 'support');
        $target = UserFactory::create([
            'username' => 'Charlie Gature',
        ]);
        OrganisationEventFactory::record(
            $organisation,
            'member_added',
            actor: 'support',
            target: $target,
            values: [
                'metadata' => ['via' => 'support'],
            ],
        );

        $response = $this->appRun('GET', "/organisations/{$organisation->id}/events");

        $this->assertResponseCode($response, 200);
        $this->assertResponseContains($response, 'The support added');
        $this->assertResponseContains($response, 'Charlie Gature');
    }

    public function testIndexRendersTheSystemAsActor(): void
    {
        $user = $this->login();
        $organisation = OrganisationFactory::create();
        $organisation->addMember($user, 'admin', 'support');
        OrganisationEventFactory::record(
            $organisation,
            'organisation_without_admin',
            actor: 'system',
        );

        $response = $this->appRun('GET', "/organisations/{$organisation->id}/events");

        $this->assertResponseCode($response, 200);
        $this->assertResponseContains($response, 'The organisation no longer has an admin');
    }

    public function testIndexDoesNotRenderTheEventsOfOtherOrganisations(): void
    {
        $user = $this->login();
        $organisation = OrganisationFactory::create();
        $organisation->addMember($user, 'admin', 'support');
        $other_organisation = OrganisationFactory::create();
        OrganisationEventFactory::record(
            $other_organisation,
            'name_changed',
            actor: $user,
            values: [
                'organisation_name' => 'Flus Corp',
                'metadata' => ['new_name' => 'Acme Corp'],
            ],
        );

        $response = $this->appRun('GET', "/organisations/{$organisation->id}/events");

        $this->assertResponseCode($response, 200);
        $this->assertResponseNotContains($response, 'Flus Corp');
        $this->assertResponseNotContains($response, 'Acme Corp');
    }

    public function testIndexEscapesTheNamesInTheSentences(): void
    {
        $user = $this->login(['username' => '<b>Alix</b>']);
        $organisation = OrganisationFactory::create();
        $organisation->addMember($user, 'admin', 'support');
        $target = UserFactory::create([
            'username' => '<b>Charlie</b>',
        ]);
        OrganisationEventFactory::record(
            $organisation,
            'member_removed',
            actor: $user,
            target: $target,
            values: [
                'metadata' => ['via' => 'admin'],
            ],
        );

        $response = $this->appRun('GET', "/organisations/{$organisation->id}/events");

        $this->assertResponseCode($response, 200);
        $this->assertResponseContains($response, '&lt;b&gt;Alix&lt;/b&gt; removed');
        $this->assertResponseContains($response, '&lt;b&gt;Charlie&lt;/b&gt;');
        $this->assertResponseNotContains($response, '<b>Alix</b>');
        $this->assertResponseNotContains($response, '<b>Charlie</b>');
    }

    public function testIndexRendersAMessageIfThereAreNoEvents(): void
    {
        $user = $this->login();
        $organisation = OrganisationFactory::create();
        $organisation->addMember($user, 'admin', 'support');
        models\OrganisationEvent::deleteAll();

        $response = $this->appRun('GET', "/organisations/{$organisation->id}/events");

        $this->assertResponseCode($response, 200);
        $this->assertResponseContains($response, 'No administration actions in the past year.');
    }

    public function testIndexListsOnlyTheDaysBeforeTheGivenDate(): void
    {
        $this->freeze(new \DateTimeImmutable('2026-12-23'));
        $user = $this->login();
        $organisation = OrganisationFactory::create();
        $organisation->addMember($user, 'admin', 'support');
        OrganisationEventFactory::record(
            $organisation,
            'logo_changed',
            actor: $user,
            values: [
                'created_at' => new \DateTimeImmutable('2026-11-30 23:59'),
            ],
        );
        OrganisationEventFactory::record(
            $organisation,
            'open_invitation_disabled',
            actor: $user,
            values: [
                'created_at' => new \DateTimeImmutable('2026-12-01 00:00'),
            ],
        );

        $response = $this->appRun('GET', "/organisations/{$organisation->id}/events", [
            'before' => '2026-12-01',
        ]);

        $this->assertResponseCode($response, 200);
        $this->assertResponseContains($response, 'changed the logo');
        $this->assertResponseNotContains($response, 'disabled the invitation link');
    }

    public function testIndexLinksToThePreviousDays(): void
    {
        $this->freeze(new \DateTimeImmutable('2026-12-23'));
        $user = $this->login();
        $organisation = OrganisationFactory::create();
        $organisation->addMember($user, 'admin', 'support');
        // These events fill the first batch of days.
        foreach (range(1, models\OrganisationEvent::BATCH_SIZE) as $number) {
            OrganisationEventFactory::record(
                $organisation,
                'open_invitation_generated',
                actor: $user,
                values: [
                    'created_at' => new \DateTimeImmutable('2026-12-10 10:00'),
                ],
            );
        }
        OrganisationEventFactory::record(
            $organisation,
            'logo_changed',
            actor: $user,
            values: [
                'created_at' => new \DateTimeImmutable('2026-12-08 10:00'),
            ],
        );

        $response = $this->appRun('GET', "/organisations/{$organisation->id}/events");

        $this->assertResponseCode($response, 200);
        $this->assertResponseNotContains($response, 'changed the logo');
        $this->assertResponseContains($response, "/organisations/{$organisation->id}/events?before=2026-12-10");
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
        $organisation->addMember($user, 'member', 'support');
        OrganisationEventFactory::record(
            $organisation,
            'logo_changed',
            actor: $user,
        );

        $response = $this->appRun('GET', "/organisations/{$organisation->id}/events");

        $this->assertResponseCode($response, 403);
        $this->assertResponseNotContains($response, 'changed the logo');
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('invalidBeforeProvider')]
    public function testIndexFailsIfBeforeIsInvalid(string $before): void
    {
        $this->freeze(new \DateTimeImmutable('2026-12-23'));
        $user = $this->login();
        $organisation = OrganisationFactory::create();
        $organisation->addMember($user, 'admin', 'support');

        $response = $this->appRun('GET', "/organisations/{$organisation->id}/events", [
            'before' => $before,
        ]);

        $this->assertResponseCode($response, 404);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function invalidBeforeProvider(): array
    {
        return [
            'not a date' => ['not-a-date'],
            'future day' => ['2026-12-24'],
        ];
    }
}
