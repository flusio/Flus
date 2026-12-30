<?php

namespace App\controllers\organisations;

use App\models;
use tests\factories\CollectionFactory;
use tests\factories\LinkFactory;
use tests\factories\NoteFactory;
use tests\factories\OrganisationFactory;
use tests\factories\UserFactory;

class ActivityTest extends \PHPUnit\Framework\TestCase
{
    use \Minz\Tests\ApplicationHelper;
    use \Minz\Tests\InitializerHelper;
    use \Minz\Tests\ResponseAsserts;
    use \Minz\Tests\TimeHelper;
    use \tests\LoginHelper;

    #[\PHPUnit\Framework\Attributes\Before]
    public function freezeTime(): void
    {
        $this->freeze(new \DateTimeImmutable('2026-11-11 16:00:00'));
    }

    public function testIndexRendersCorrectly(): void
    {
        $user = $this->login(['username' => 'Alix Hambourg']);
        $organisation = OrganisationFactory::create();
        $organisation->addMember($user, 'member', 'support');
        $collection = CollectionFactory::create([
            'owner_id' => $organisation->defaultTeam()->owner()->id,
            'user_id' => $user->id,
            'name' => 'GDPR watch',
            'created_at' => new \DateTimeImmutable('2026-11-11 10:00'),
        ]);
        $link = LinkFactory::create([
            'owner_id' => $organisation->defaultTeam()->owner()->id,
            'title' => 'The annual report',
        ]);
        $collection->addLinks([$link], by: $user, at: new \DateTimeImmutable('2026-11-11 11:00'));
        NoteFactory::create([
            'link_id' => $link->id,
            'user_id' => $user->id,
            'content' => 'Read the section 4',
            'created_at' => new \DateTimeImmutable('2026-11-11 14:30'),
        ]);

        $response = $this->appRun('GET', "/organisations/{$organisation->id}/activity");

        $this->assertResponseCode($response, 200);
        $this->assertResponseTemplateName($response, 'organisations/activity/index.html.twig');
        $this->assertResponseContains($response, 'Today, Wednesday 11 November');
        $this->assertResponseContains($response, 'Alix Hambourg joined the organisation');
        $this->assertResponseContains($response, 'Alix Hambourg created the collection');
        $this->assertResponseContains($response, 'Alix Hambourg added 1 link to');
        $this->assertResponseContains($response, 'Alix Hambourg annotated');
        $this->assertResponseContains($response, 'GDPR watch');
        $this->assertResponseContains($response, 'The annual report');
        $this->assertResponseContains($response, 'Read the section 4');
    }

    public function testIndexListsHiddenLinksAndPrivateCollections(): void
    {
        $user = $this->login();
        $member = UserFactory::create(['username' => 'Benedict Aphone']);
        $organisation = OrganisationFactory::create();
        $organisation->addMember($user, 'member', 'support');
        $organisation->addMember($member, 'member', 'support');
        $collection = CollectionFactory::create([
            'owner_id' => $organisation->defaultTeam()->owner()->id,
            'user_id' => $member->id,
            'name' => 'GDPR watch',
            'is_public' => false,
        ]);
        $link = LinkFactory::create([
            'owner_id' => $organisation->defaultTeam()->owner()->id,
            'title' => 'The annual report',
            'is_hidden' => true,
        ]);
        $collection->addLinks([$link], by: $member);

        $response = $this->appRun('GET', "/organisations/{$organisation->id}/activity");

        $this->assertResponseCode($response, 200);
        $this->assertResponseContains($response, 'Benedict Aphone added 1 link to');
        $this->assertResponseContains($response, 'GDPR watch');
        $this->assertResponseContains($response, 'The annual report');
    }

    public function testIndexDoesNotIdentifyFormerMembers(): void
    {
        $user = $this->login();
        $former_member = UserFactory::create(['username' => 'Benedict Aphone']);
        $organisation = OrganisationFactory::create();
        $organisation->addMember($user, 'member', 'support');
        $organisation->addMember($former_member, 'member', 'support');
        $collection = CollectionFactory::create([
            'owner_id' => $organisation->defaultTeam()->owner()->id,
            'user_id' => $former_member->id,
            'name' => 'GDPR watch',
            'created_at' => new \DateTimeImmutable('2026-11-11 10:00'),
        ]);
        $link = LinkFactory::create([
            'owner_id' => $organisation->defaultTeam()->owner()->id,
            'title' => 'The annual report',
        ]);
        $collection->addLinks([$link], by: $former_member);
        NoteFactory::create([
            'link_id' => $link->id,
            'user_id' => $former_member->id,
            'content' => 'Read the section 4',
            'created_at' => new \DateTimeImmutable('2026-11-11 12:00'),
        ]);
        $organisation->removeMember($former_member, $former_member);

        $response = $this->appRun('GET', "/organisations/{$organisation->id}/activity");

        $this->assertResponseCode($response, 200);
        $this->assertResponseContains($response, 'Former member created the collection');
        $this->assertResponseContains($response, 'Former member added 1 link to');
        $this->assertResponseContains($response, 'Former member annotated');
        $this->assertResponseNotContains($response, 'Benedict Aphone');
        $this->assertResponseNotContains($response, $former_member->id);
    }

    public function testIndexDoesNotListContentsOutsideOfTheOrganisation(): void
    {
        $user = $this->login();
        $organisation = OrganisationFactory::create();
        $organisation->addMember($user, 'member', 'support');
        $other_organisation = OrganisationFactory::create();
        $other_organisation->addMember($user, 'member', 'support');
        $personal_collection = CollectionFactory::create([
            'owner_id' => $user->owner()->id,
            'name' => 'Personal collection',
        ]);
        $personal_link = LinkFactory::create([
            'owner_id' => $user->owner()->id,
            'title' => 'Personal link',
        ]);
        $personal_collection->addLinks([$personal_link], by: $user);
        NoteFactory::create([
            'link_id' => $personal_link->id,
            'user_id' => $user->id,
            'content' => 'Personal note',
            'created_at' => new \DateTimeImmutable('2026-11-11 10:00'),
        ]);
        $other_collection = CollectionFactory::create([
            'owner_id' => $other_organisation->defaultTeam()->owner()->id,
            'user_id' => $user->id,
            'name' => 'Other watch',
            'created_at' => new \DateTimeImmutable('2026-11-11 10:00'),
        ]);
        $other_link = LinkFactory::create([
            'owner_id' => $other_organisation->defaultTeam()->owner()->id,
            'title' => 'Other link',
        ]);
        $other_collection->addLinks([$other_link], by: $user);
        NoteFactory::create([
            'link_id' => $other_link->id,
            'user_id' => $user->id,
            'content' => 'Other note',
            'created_at' => new \DateTimeImmutable('2026-11-11 10:00'),
        ]);

        $response = $this->appRun('GET', "/organisations/{$organisation->id}/activity");

        $this->assertResponseCode($response, 200);
        $this->assertResponseNotContains($response, 'Personal collection');
        $this->assertResponseNotContains($response, 'Personal link');
        $this->assertResponseNotContains($response, 'Personal note');
        $this->assertResponseNotContains($response, 'Other watch');
        $this->assertResponseNotContains($response, 'Other link');
        $this->assertResponseNotContains($response, 'Other note');
    }

    public function testIndexListsOnlyTheDaysBeforeTheGivenDate(): void
    {
        $user = $this->login();
        $organisation = OrganisationFactory::create();
        $organisation->addMember($user, 'member', 'support');
        CollectionFactory::create([
            'owner_id' => $organisation->defaultTeam()->owner()->id,
            'user_id' => $user->id,
            'name' => 'GDPR watch',
            'created_at' => new \DateTimeImmutable('2026-11-08 23:59'),
        ]);
        CollectionFactory::create([
            'owner_id' => $organisation->defaultTeam()->owner()->id,
            'user_id' => $user->id,
            'name' => 'AI watch',
            'created_at' => new \DateTimeImmutable('2026-11-09 00:00'),
        ]);

        $response = $this->appRun('GET', "/organisations/{$organisation->id}/activity", [
            'before' => '2026-11-09',
        ]);

        $this->assertResponseCode($response, 200);
        $this->assertResponseContains($response, 'GDPR watch');
        $this->assertResponseNotContains($response, 'AI watch');
    }

    public function testIndexLinksToThePreviousDays(): void
    {
        $user = $this->login();
        $organisation = OrganisationFactory::create();
        $organisation->addMember($user, 'member', 'support');
        $link = LinkFactory::create([
            'owner_id' => $organisation->defaultTeam()->owner()->id,
        ]);
        // These notes fill the first batch of days.
        foreach (range(1, models\ActivityEntry::BATCH_SIZE) as $number) {
            NoteFactory::create([
                'link_id' => $link->id,
                'user_id' => $user->id,
                'created_at' => new \DateTimeImmutable('2026-11-10 10:00'),
            ]);
        }
        CollectionFactory::create([
            'owner_id' => $organisation->defaultTeam()->owner()->id,
            'user_id' => $user->id,
            'name' => 'Older watch',
            'created_at' => new \DateTimeImmutable('2026-11-08 10:00'),
        ]);

        $response = $this->appRun('GET', "/organisations/{$organisation->id}/activity");

        $this->assertResponseCode($response, 200);
        $this->assertResponseNotContains($response, 'Older watch');
        $this->assertResponseContains($response, "/organisations/{$organisation->id}/activity?before=2026-11-10");
    }

    public function testIndexRedirectsIfNotConnected(): void
    {
        $organisation = OrganisationFactory::create();

        $response = $this->appRun('GET', "/organisations/{$organisation->id}/activity");

        $redirect_to = urlencode("/organisations/{$organisation->id}/activity");
        $this->assertResponseCode($response, 302, "/login?redirect_to={$redirect_to}");
    }

    public function testIndexFailsIfOrganisationDoesNotExist(): void
    {
        $this->login();

        $response = $this->appRun('GET', '/organisations/not-an-id/activity');

        $this->assertResponseCode($response, 404);
    }

    public function testIndexFailsIfNotMemberOfOrganisation(): void
    {
        $this->login();
        $organisation = OrganisationFactory::create();

        $response = $this->appRun('GET', "/organisations/{$organisation->id}/activity");

        $this->assertResponseCode($response, 403);
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('invalidBeforeProvider')]
    public function testIndexFailsIfBeforeIsInvalid(string $before): void
    {
        $user = $this->login();
        $organisation = OrganisationFactory::create();
        $organisation->addMember($user, 'member', 'support');

        $response = $this->appRun('GET', "/organisations/{$organisation->id}/activity", [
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
            'future day' => ['2026-11-12'],
        ];
    }
}
