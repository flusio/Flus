<?php

namespace App\cli;

use App\models;
use tests\factories\UserFactory;

class OrganisationsTest extends \PHPUnit\Framework\TestCase
{
    use \Minz\Tests\ApplicationHelper;
    use \Minz\Tests\InitializerHelper;
    use \Minz\Tests\ResponseAsserts;
    use \tests\FakerHelper;

    #[\PHPUnit\Framework\Attributes\BeforeClass]
    public static function loadApplication(): void
    {
        self::$application = new \App\cli\Application();
    }

    public function testCreateCreatesAnOrganisationWithItsAdmin(): void
    {
        /** @var string */
        $name = $this->fake('company');
        /** @var string */
        $email = $this->fake('email');
        $user = UserFactory::create([
            'email' => $email,
        ]);

        $this->assertSame(0, models\Organisation::count());

        $response = $this->appRun('CLI', '/organisations/create', [
            'name' => $name,
            'admin' => $user->id,
        ]);

        $this->assertResponseCode($response, 200);
        $organisations = $user->organisations();
        $this->assertSame(1, count($organisations));
        $this->assertResponseEquals($response, implode(' ', [
            "Organisation {$organisations[0]->id} ({$name}) has been created",
            "with user {$user->id} ({$email}) as admin.",
        ]));
        $this->assertSame($name, $organisations[0]->name);
        $this->assertTrue($organisations[0]->hasMember($user));
        $this->assertTrue($organisations[0]->hasAdmin($user));
    }

    public function testCreateRecordsAnEvent(): void
    {
        $user = UserFactory::create([
            'username' => 'Alix Hambourg',
        ]);

        $response = $this->appRun('CLI', '/organisations/create', [
            'name' => 'Flus Corp',
            'admin' => $user->id,
        ]);

        $this->assertResponseCode($response, 200);
        $organisation = $user->organisations()[0];
        $event = models\OrganisationEvent::requireBy([
            'organisation_id' => $organisation->id,
            'type' => 'organisation_created',
        ]);
        $this->assertSame('Flus Corp', $event->organisation_name);
        $this->assertSame('support', $event->actor_type);
        $this->assertNull($event->actor_user_id);
        $this->assertNull($event->actor_label);
        $this->assertSame('user', $event->target_type);
        $this->assertSame($user->id, $event->target_user_id);
        $this->assertSame('Alix Hambourg', $event->target_label);
    }

    public function testCreateFailsIfNameIsEmpty(): void
    {
        $user = UserFactory::create();

        $response = $this->appRun('CLI', '/organisations/create', [
            'name' => '',
            'admin' => $user->id,
        ]);

        $this->assertResponseCode($response, 400);
        $this->assertResponseEquals($response, 'Organisation creation failed: The name is required.');
        $this->assertSame(0, models\Organisation::count());
    }

    public function testCreateFailsIfAdminDoesNotExist(): void
    {
        /** @var string */
        $name = $this->fake('company');

        $response = $this->appRun('CLI', '/organisations/create', [
            'name' => $name,
            'admin' => 'not an id',
        ]);

        $this->assertResponseCode($response, 404);
        $this->assertResponseEquals($response, 'User not an id doesn’t exist.');
        $this->assertSame(0, models\Organisation::count());
    }
}
