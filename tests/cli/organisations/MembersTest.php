<?php

namespace App\cli\organisations;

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
        $organisation->addMember($user, 'member');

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
        $organisation->addMember($user, 'member');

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
        $organisation->addMember($user, 'admin');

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
        $organisation->addMember($user, 'admin');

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
