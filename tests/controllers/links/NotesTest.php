<?php

namespace App\controllers\links;

use App\forms;
use App\models;
use tests\factories\CollectionFactory;
use tests\factories\CollectionShareFactory;
use tests\factories\LinkFactory;
use tests\factories\NoteFactory;
use tests\factories\OrganisationFactory;
use tests\factories\UserFactory;

class NotesTest extends \PHPUnit\Framework\TestCase
{
    use \Minz\Tests\ApplicationHelper;
    use \Minz\Tests\CsrfHelper;
    use \Minz\Tests\InitializerHelper;
    use \Minz\Tests\ResponseAsserts;
    use \Minz\Tests\TimeHelper;
    use \tests\FakerHelper;
    use \tests\LoginHelper;

    public function testIndexRedirects(): void
    {
        $response = $this->appRun('GET', '/links/an_id/notes');

        $this->assertResponseCode($response, 302, '/links/an_id');
    }

    public function testCreateCreatesNoteAndRedirects(): void
    {
        $user = $this->login();
        $link = LinkFactory::create([
            'owner_id' => $user->owner()->id,
        ]);
        $content = $this->fake('paragraphs', 3, true);

        $this->assertSame(0, models\Note::count());

        $response = $this->appRun('POST', "/links/{$link->id}/notes", [
            'csrf_token' => $this->csrfToken(forms\notes\NewNote::class),
            'content' => $content,
        ]);

        $this->assertResponseCode($response, 302, "/links/{$link->id}");
        $this->assertSame(1, models\Note::count());
        $note = models\Note::take();
        $this->assertNotNull($note);
        $this->assertSame($content, $note->content);
        $this->assertSame($user->id, $note->user_id);
        $this->assertSame($link->id, $note->link_id);
    }

    public function testCreateChangesLinkTags(): void
    {
        $user = $this->login();
        $link = LinkFactory::create([
            'owner_id' => $user->owner()->id,
            'tags' => [],
        ]);
        $content = '#foo #Bar';

        $this->assertSame(0, models\Note::count());

        $response = $this->appRun('POST', "/links/{$link->id}/notes", [
            'csrf_token' => $this->csrfToken(forms\notes\NewNote::class),
            'content' => $content,
        ]);

        $this->assertResponseCode($response, 302, "/links/{$link->id}");
        $link = $link->reload();
        $this->assertEquals(['foo' => 'foo', 'bar' => 'Bar'], $link->tags);
    }

    public function testCreateFeaturesTheFirstNoteOfTheLink(): void
    {
        $this->freeze();
        $user = $this->login();
        $link = LinkFactory::create([
            'owner_id' => $user->owner()->id,
        ]);
        $content = $this->fake('paragraphs', 3, true);

        $response = $this->appRun('POST', "/links/{$link->id}/notes", [
            'csrf_token' => $this->csrfToken(forms\notes\NewNote::class),
            'content' => $content,
        ]);

        $this->assertResponseCode($response, 302, "/links/{$link->id}");
        $note = models\Note::take();
        $this->assertNotNull($note);
        $this->assertNotNull($note->featured_at);
        $this->assertSame(
            \Minz\Time::now()->getTimestamp(),
            $note->featured_at->getTimestamp(),
        );
    }

    public function testCreateDoesNotFeatureTheNoteIfTheLinkHasNotes(): void
    {
        $user = $this->login();
        $link = LinkFactory::create([
            'owner_id' => $user->owner()->id,
        ]);
        // The user chose to not feature any note.
        $existing_note = NoteFactory::create([
            'user_id' => $user->id,
            'link_id' => $link->id,
            'featured_at' => null,
        ]);
        $content = 'The section 4 sums up the whole debate.';

        $response = $this->appRun('POST', "/links/{$link->id}/notes", [
            'csrf_token' => $this->csrfToken(forms\notes\NewNote::class),
            'content' => $content,
        ]);

        $this->assertResponseCode($response, 302, "/links/{$link->id}");
        $note = models\Note::findBy(['content' => $content]);
        $this->assertNotNull($note);
        $this->assertNull($note->featured_at);
        $existing_note = $existing_note->reload();
        $this->assertNull($existing_note->featured_at);
    }

    public function testCreateWorksIfLinkIsOwnedByOrganisationOfUser(): void
    {
        $user = $this->login();
        $organisation = OrganisationFactory::create();
        $organisation->addMember($user, 'member', 'support');
        $link = LinkFactory::create([
            'owner_id' => $organisation->defaultTeam()->owner()->id,
        ]);
        $content = $this->fake('paragraphs', 3, true);

        $response = $this->appRun('POST', "/links/{$link->id}/notes", [
            'csrf_token' => $this->csrfToken(forms\notes\NewNote::class),
            'content' => $content,
        ]);

        $this->assertResponseCode($response, 302, "/links/{$link->id}");
        $note = models\Note::take();
        $this->assertNotNull($note);
        $this->assertSame($content, $note->content);
        $this->assertSame($user->id, $note->user_id);
        $this->assertSame($link->id, $note->link_id);
    }

    public function testCreateRedirectsIfNotConnected(): void
    {
        $user = UserFactory::create();
        $link = LinkFactory::create([
            'owner_id' => $user->owner()->id,
        ]);
        $content = $this->fake('paragraphs', 3, true);

        $response = $this->appRun('POST', "/links/{$link->id}/notes", [
            'csrf_token' => $this->csrfToken(forms\notes\NewNote::class),
            'content' => $content,
        ]);

        $this->assertResponseCode($response, 302, "/login?redirect_to=%2Flinks%2F{$link->id}%2Fnotes");
        $this->assertSame(0, models\Note::count());
    }

    public function testCreateFailsIfLinkIsNotOwned(): void
    {
        $this->login();
        $other_user = UserFactory::create();
        $link = LinkFactory::create([
            'owner_id' => $other_user->owner()->id,
        ]);
        $content = $this->fake('paragraphs', 3, true);

        $this->assertSame(0, models\Note::count());

        $response = $this->appRun('POST', "/links/{$link->id}/notes", [
            'csrf_token' => $this->csrfToken(forms\notes\NewNote::class),
            'content' => $content,
        ]);

        $this->assertResponseCode($response, 403);
        $this->assertSame(0, models\Note::count());
    }

    public function testCreateFailsIfCsrfIsInvalid(): void
    {
        $user = $this->login();
        $link = LinkFactory::create([
            'owner_id' => $user->owner()->id,
        ]);
        $content = $this->fake('paragraphs', 3, true);

        $this->assertSame(0, models\Note::count());

        $response = $this->appRun('POST', "/links/{$link->id}/notes", [
            'csrf_token' => 'not the token',
            'content' => $content,
        ]);

        $this->assertResponseCode($response, 400);
        $this->assertResponseContains($response, 'A security verification failed');
        $this->assertSame(0, models\Note::count());
    }

    public function testCreateFailsIfContentIsEmpty(): void
    {
        $user = $this->login();
        $link = LinkFactory::create([
            'owner_id' => $user->owner()->id,
        ]);
        $content = '';

        $this->assertSame(0, models\Note::count());

        $response = $this->appRun('POST', "/links/{$link->id}/notes", [
            'csrf_token' => $this->csrfToken(forms\notes\NewNote::class),
            'content' => $content,
        ]);

        $this->assertResponseCode($response, 400);
        $this->assertResponseContains($response, 'The content is required');
        $this->assertSame(0, models\Note::count());
    }
}
