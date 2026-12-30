<?php

namespace App\controllers\notes;

use App\forms;
use App\utils;
use tests\factories\LinkFactory;
use tests\factories\NoteFactory;
use tests\factories\OrganisationFactory;
use tests\factories\UserFactory;

class FeaturedTest extends \PHPUnit\Framework\TestCase
{
    use \Minz\Tests\ApplicationHelper;
    use \Minz\Tests\CsrfHelper;
    use \Minz\Tests\InitializerHelper;
    use \Minz\Tests\ResponseAsserts;
    use \Minz\Tests\TimeHelper;
    use \tests\LoginHelper;

    public function testCreateFeaturesTheNoteAndUnfeaturesTheOtherNotes(): void
    {
        $this->freeze();
        $user = $this->login();
        $link = LinkFactory::create([
            'owner_id' => $user->owner()->id,
        ]);
        $featured_note = NoteFactory::create([
            'user_id' => $user->id,
            'link_id' => $link->id,
            'featured_at' => \Minz\Time::ago(1, 'day'),
        ]);
        $note = NoteFactory::create([
            'user_id' => $user->id,
            'link_id' => $link->id,
            'featured_at' => null,
        ]);

        $response = $this->appRun('POST', "/notes/{$note->id}/featured", [
            'csrf_token' => $this->csrfToken(forms\notes\FeatureNote::class),
        ]);

        $this->assertResponseCode($response, 302, '/');
        $note = $note->reload();
        $this->assertNotNull($note->featured_at);
        $this->assertSame(
            \Minz\Time::now()->getTimestamp(),
            $note->featured_at->getTimestamp(),
        );
        $featured_note = $featured_note->reload();
        $this->assertNull($featured_note->featured_at);
    }

    public function testCreateWorksIfNoteIsWrittenByAnotherMemberOfOrganisation(): void
    {
        $user = $this->login();
        $other_member = UserFactory::create();
        $organisation = OrganisationFactory::create();
        $organisation->addMember($user, 'member', 'support');
        $organisation->addMember($other_member, 'member', 'support');
        $link = LinkFactory::create([
            'owner_id' => $organisation->defaultTeam()->owner()->id,
        ]);
        $note = NoteFactory::create([
            'user_id' => $other_member->id,
            'link_id' => $link->id,
            'featured_at' => null,
        ]);

        $response = $this->appRun('POST', "/notes/{$note->id}/featured", [
            'csrf_token' => $this->csrfToken(forms\notes\FeatureNote::class),
        ]);

        $this->assertResponseCode($response, 302, '/');
        $note = $note->reload();
        $this->assertNotNull($note->featured_at);
    }

    public function testCreateRedirectsIfNotConnected(): void
    {
        $user = UserFactory::create();
        $link = LinkFactory::create([
            'owner_id' => $user->owner()->id,
        ]);
        $note = NoteFactory::create([
            'user_id' => $user->id,
            'link_id' => $link->id,
            'featured_at' => null,
        ]);

        $response = $this->appRun('POST', "/notes/{$note->id}/featured", [
            'csrf_token' => $this->csrfToken(forms\notes\FeatureNote::class),
        ]);

        $this->assertResponseCode($response, 302, '/login?redirect_to=%2F');
        $note = $note->reload();
        $this->assertNull($note->featured_at);
    }

    public function testCreateFailsIfLinkIsNotOwned(): void
    {
        $user = $this->login();
        $other_user = UserFactory::create();
        $link = LinkFactory::create([
            'owner_id' => $other_user->owner()->id,
        ]);
        // The user is the author of the note, but the right to feature it is
        // given by the link.
        $note = NoteFactory::create([
            'user_id' => $user->id,
            'link_id' => $link->id,
            'featured_at' => null,
        ]);

        $response = $this->appRun('POST', "/notes/{$note->id}/featured", [
            'csrf_token' => $this->csrfToken(forms\notes\FeatureNote::class),
        ]);

        $this->assertResponseCode($response, 403);
        $note = $note->reload();
        $this->assertNull($note->featured_at);
    }

    public function testCreateFailsIfCsrfIsInvalid(): void
    {
        $user = $this->login();
        $link = LinkFactory::create([
            'owner_id' => $user->owner()->id,
        ]);
        $note = NoteFactory::create([
            'user_id' => $user->id,
            'link_id' => $link->id,
            'featured_at' => null,
        ]);

        $response = $this->appRun('POST', "/notes/{$note->id}/featured", [
            'csrf_token' => 'not the token',
        ]);

        $this->assertResponseCode($response, 302, '/');
        $error = utils\Notification::popError();
        $this->assertStringContainsString('A security verification failed', $error);
        $note = $note->reload();
        $this->assertNull($note->featured_at);
    }

    public function testDeleteUnfeaturesAllTheNotesOfTheLink(): void
    {
        $user = $this->login();
        $link = LinkFactory::create([
            'owner_id' => $user->owner()->id,
        ]);
        $note_1 = NoteFactory::create([
            'user_id' => $user->id,
            'link_id' => $link->id,
            'featured_at' => \Minz\Time::ago(1, 'day'),
        ]);
        $note_2 = NoteFactory::create([
            'user_id' => $user->id,
            'link_id' => $link->id,
            'featured_at' => \Minz\Time::ago(2, 'days'),
        ]);

        $response = $this->appRun('POST', "/notes/{$note_1->id}/featured/delete", [
            'csrf_token' => $this->csrfToken(forms\notes\UnfeatureNote::class),
        ]);

        $this->assertResponseCode($response, 302, '/');
        $note_1 = $note_1->reload();
        $this->assertNull($note_1->featured_at);
        $note_2 = $note_2->reload();
        $this->assertNull($note_2->featured_at);
    }

    public function testDeleteRedirectsIfNotConnected(): void
    {
        $user = UserFactory::create();
        $link = LinkFactory::create([
            'owner_id' => $user->owner()->id,
        ]);
        $note = NoteFactory::create([
            'user_id' => $user->id,
            'link_id' => $link->id,
            'featured_at' => \Minz\Time::ago(1, 'day'),
        ]);

        $response = $this->appRun('POST', "/notes/{$note->id}/featured/delete", [
            'csrf_token' => $this->csrfToken(forms\notes\UnfeatureNote::class),
        ]);

        $this->assertResponseCode($response, 302, '/login?redirect_to=%2F');
        $note = $note->reload();
        $this->assertNotNull($note->featured_at);
    }

    public function testDeleteFailsIfLinkIsNotOwned(): void
    {
        $user = $this->login();
        $other_user = UserFactory::create();
        $link = LinkFactory::create([
            'owner_id' => $other_user->owner()->id,
        ]);
        $note = NoteFactory::create([
            'user_id' => $user->id,
            'link_id' => $link->id,
            'featured_at' => \Minz\Time::ago(1, 'day'),
        ]);

        $response = $this->appRun('POST', "/notes/{$note->id}/featured/delete", [
            'csrf_token' => $this->csrfToken(forms\notes\UnfeatureNote::class),
        ]);

        $this->assertResponseCode($response, 403);
        $note = $note->reload();
        $this->assertNotNull($note->featured_at);
    }

    public function testDeleteFailsIfCsrfIsInvalid(): void
    {
        $user = $this->login();
        $link = LinkFactory::create([
            'owner_id' => $user->owner()->id,
        ]);
        $note = NoteFactory::create([
            'user_id' => $user->id,
            'link_id' => $link->id,
            'featured_at' => \Minz\Time::ago(1, 'day'),
        ]);

        $response = $this->appRun('POST', "/notes/{$note->id}/featured/delete", [
            'csrf_token' => 'not the token',
        ]);

        $this->assertResponseCode($response, 302, '/');
        $error = utils\Notification::popError();
        $this->assertStringContainsString('A security verification failed', $error);
        $note = $note->reload();
        $this->assertNotNull($note->featured_at);
    }
}
