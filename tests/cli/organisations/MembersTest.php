<?php

namespace App\cli\organisations;

use App\models;
use tests\factories\OrganisationEventFactory;
use tests\factories\OrganisationFactory;
use tests\factories\UserFactory;

class MembersTest extends \PHPUnit\Framework\TestCase
{
    use \Minz\Tests\ApplicationHelper;
    use \Minz\Tests\InitializerHelper;
    use \Minz\Tests\ResponseAsserts;

    #[\PHPUnit\Framework\Attributes\BeforeClass]
    public static function loadApplication(): void
    {
        self::$application = new \App\cli\Application();
    }

    public function testAddAddsTheUserAsMember(): void
    {
        $organisation = OrganisationFactory::create([
            'name' => 'Flus Corp',
        ]);
        $user = UserFactory::create([
            'email' => 'alix@example.org',
        ]);

        $response = $this->appRun('CLI', '/organisations/members/add', [
            'organisation' => $organisation->id,
            'user' => $user->id,
        ]);

        $this->assertResponseCode($response, 200);
        $this->assertResponseEquals($response, implode(' ', [
            "User {$user->id} (alix@example.org) has been added to",
            "organisation {$organisation->id} (Flus Corp) as member.",
        ]));
        $organisation = $organisation->reload();
        $this->assertTrue($organisation->hasMember($user));
        $this->assertFalse($organisation->hasAdmin($user));
    }

    public function testAddAddsTheUserAsAdmin(): void
    {
        $organisation = OrganisationFactory::create([
            'name' => 'Flus Corp',
        ]);
        $user = UserFactory::create([
            'email' => 'alix@example.org',
        ]);

        $response = $this->appRun('CLI', '/organisations/members/add', [
            'organisation' => $organisation->id,
            'user' => $user->id,
            'admin' => true,
        ]);

        $this->assertResponseCode($response, 200);
        $this->assertResponseEquals($response, implode(' ', [
            "User {$user->id} (alix@example.org) has been added to",
            "organisation {$organisation->id} (Flus Corp) as admin.",
        ]));
        $organisation = $organisation->reload();
        $this->assertTrue($organisation->hasAdmin($user));
    }

    public function testAddPromotesAMemberToAdmin(): void
    {
        $organisation = OrganisationFactory::create([
            'name' => 'Flus Corp',
        ]);
        $user = UserFactory::create([
            'email' => 'alix@example.org',
        ]);
        $organisation->addMember($user, 'member', 'support');

        $response = $this->appRun('CLI', '/organisations/members/add', [
            'organisation' => $organisation->id,
            'user' => $user->id,
            'admin' => true,
        ]);

        $this->assertResponseCode($response, 200);
        $this->assertResponseEquals($response, implode(' ', [
            "User {$user->id} (alix@example.org) has been promoted to admin of",
            "organisation {$organisation->id} (Flus Corp).",
        ]));
        $organisation = $organisation->reload();
        $this->assertTrue($organisation->hasAdmin($user));
    }

    public function testAddRecordsAnEventIfTheUserIsAddedAsMember(): void
    {
        $organisation = OrganisationFactory::create();
        $user = UserFactory::create([
            'username' => 'Alix Hambourg',
        ]);

        $response = $this->appRun('CLI', '/organisations/members/add', [
            'organisation' => $organisation->id,
            'user' => $user->id,
        ]);

        $this->assertResponseCode($response, 200);
        $event = models\OrganisationEvent::requireBy([
            'organisation_id' => $organisation->id,
            'type' => 'member_added',
        ]);
        $this->assertSame(['via' => 'support'], $event->metadata);
        $this->assertSame('support', $event->actor_type);
        $this->assertSame('user', $event->target_type);
        $this->assertSame($user->id, $event->target_user_id);
        $this->assertSame('Alix Hambourg', $event->target_label);
    }

    public function testAddRecordsTwoEventsIfTheUserIsAddedAsAdmin(): void
    {
        $organisation = OrganisationFactory::create();
        $user = UserFactory::create();

        $response = $this->appRun('CLI', '/organisations/members/add', [
            'organisation' => $organisation->id,
            'user' => $user->id,
            'admin' => true,
        ]);

        $this->assertResponseCode($response, 200);
        $member_event = models\OrganisationEvent::requireBy([
            'organisation_id' => $organisation->id,
            'type' => 'member_added',
        ]);
        $admin_event = models\OrganisationEvent::requireBy([
            'organisation_id' => $organisation->id,
            'type' => 'admin_appointed',
        ]);
        $this->assertSame($user->id, $member_event->target_user_id);
        $this->assertSame($user->id, $admin_event->target_user_id);
        $this->assertSame(
            $member_event->created_at->getTimestamp(),
            $admin_event->created_at->getTimestamp(),
        );
    }

    public function testAddRecordsAnEventIfAMemberIsPromotedToAdmin(): void
    {
        $organisation = OrganisationFactory::create();
        $user = UserFactory::create([
            'username' => 'Alix Hambourg',
        ]);
        $organisation->addMember($user, 'member', 'support');

        $response = $this->appRun('CLI', '/organisations/members/add', [
            'organisation' => $organisation->id,
            'user' => $user->id,
            'admin' => true,
        ]);

        $this->assertResponseCode($response, 200);
        $event = models\OrganisationEvent::requireBy([
            'organisation_id' => $organisation->id,
            'type' => 'admin_appointed',
        ]);
        $this->assertSame('support', $event->actor_type);
        $this->assertSame('user', $event->target_type);
        $this->assertSame($user->id, $event->target_user_id);
        $this->assertSame('Alix Hambourg', $event->target_label);
    }

    public function testAddCancelsTheErasureOfTheUserInTheirPreviousEvents(): void
    {
        $organisation = OrganisationFactory::create();
        $user = UserFactory::create();
        $event = OrganisationEventFactory::record(
            $organisation,
            'member_removed',
            actor: $user,
            target: $user,
            values: [
                'metadata' => ['via' => 'self'],
                'actor_erase_at' => \Minz\Time::fromNow(2, 'weeks'),
                'target_erase_at' => \Minz\Time::fromNow(2, 'weeks'),
            ],
        );

        $response = $this->appRun('CLI', '/organisations/members/add', [
            'organisation' => $organisation->id,
            'user' => $user->id,
        ]);

        $this->assertResponseCode($response, 200);
        $event = $event->reload();
        $this->assertNull($event->actor_erase_at);
        $this->assertNull($event->target_erase_at);
    }

    public function testAddFailsIfOrganisationDoesNotExist(): void
    {
        $user = UserFactory::create();

        $response = $this->appRun('CLI', '/organisations/members/add', [
            'organisation' => 'not an id',
            'user' => $user->id,
        ]);

        $this->assertResponseCode($response, 404);
        $this->assertResponseEquals($response, 'Organisation not an id doesn’t exist.');
    }

    public function testAddFailsIfUserDoesNotExist(): void
    {
        $organisation = OrganisationFactory::create();

        $response = $this->appRun('CLI', '/organisations/members/add', [
            'organisation' => $organisation->id,
            'user' => 'not an id',
        ]);

        $this->assertResponseCode($response, 404);
        $this->assertResponseEquals($response, 'User not an id doesn’t exist.');
    }

    public function testAddFailsIfUserIsAlreadyMemberAndAdminIsNotAsked(): void
    {
        $organisation = OrganisationFactory::create([
            'name' => 'Flus Corp',
        ]);
        $user = UserFactory::create([
            'email' => 'alix@example.org',
        ]);
        $organisation->addMember($user, 'member', 'support');

        $response = $this->appRun('CLI', '/organisations/members/add', [
            'organisation' => $organisation->id,
            'user' => $user->id,
        ]);

        $this->assertResponseCode($response, 400);
        $this->assertResponseEquals($response, implode(' ', [
            "User {$user->id} (alix@example.org) is already a member of",
            "organisation {$organisation->id} (Flus Corp).",
        ]));
    }

    public function testAddDoesNotDemoteAnAdminIfAdminIsNotAsked(): void
    {
        $organisation = OrganisationFactory::create([
            'name' => 'Flus Corp',
        ]);
        $user = UserFactory::create([
            'email' => 'alix@example.org',
        ]);
        $organisation->addMember($user, 'admin', 'support');

        $response = $this->appRun('CLI', '/organisations/members/add', [
            'organisation' => $organisation->id,
            'user' => $user->id,
        ]);

        $this->assertResponseCode($response, 400);
        $this->assertResponseEquals($response, implode(' ', [
            "User {$user->id} (alix@example.org) is already a member of",
            "organisation {$organisation->id} (Flus Corp).",
        ]));
        $organisation = $organisation->reload();
        $this->assertTrue($organisation->hasAdmin($user));
    }

    public function testAddFailsIfUserIsAlreadyAdmin(): void
    {
        $organisation = OrganisationFactory::create([
            'name' => 'Flus Corp',
        ]);
        $user = UserFactory::create([
            'email' => 'alix@example.org',
        ]);
        $organisation->addMember($user, 'admin', 'support');

        $response = $this->appRun('CLI', '/organisations/members/add', [
            'organisation' => $organisation->id,
            'user' => $user->id,
            'admin' => true,
        ]);

        $this->assertResponseCode($response, 400);
        $this->assertResponseEquals($response, implode(' ', [
            "User {$user->id} (alix@example.org) is already an admin of",
            "organisation {$organisation->id} (Flus Corp).",
        ]));
    }
}
