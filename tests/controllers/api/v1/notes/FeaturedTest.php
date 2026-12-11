<?php

namespace App\controllers\api\v1\notes;

use tests\factories\LinkFactory;
use tests\factories\NoteFactory;
use tests\factories\UserFactory;

class FeaturedTest extends \PHPUnit\Framework\TestCase
{
    use \Minz\Tests\InitializerHelper;
    use \Minz\Tests\TimeHelper;
    use \tests\ApiHelper;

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

        $response = $this->apiRun('POST', "/api/v1/notes/{$note->id}/featured");

        $this->assertResponseCode($response, 200);
        $note = $note->reload();
        $this->assertNotNull($note->featured_at);
        $this->assertSame(
            \Minz\Time::now()->getTimestamp(),
            $note->featured_at->getTimestamp(),
        );
        $featured_note = $featured_note->reload();
        $this->assertNull($featured_note->featured_at);
    }

    public function testCreateFailsIfNotConnected(): void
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

        $response = $this->apiRun('POST', "/api/v1/notes/{$note->id}/featured");

        $this->assertResponseCode($response, 401);
        $this->assertApiResponse($response, [
            'error' => 'The request is not authenticated.',
        ]);
        $note = $note->reload();
        $this->assertNull($note->featured_at);
    }

    public function testCreateFailsIfTheNoteDoesNotExist(): void
    {
        $this->login();

        $response = $this->apiRun('POST', '/api/v1/notes/not-an-id/featured');

        $this->assertResponseCode($response, 404);
        $this->assertApiResponse($response, [
            'error' => 'The note does not exist.',
        ]);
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

        $response = $this->apiRun('POST', "/api/v1/notes/{$note->id}/featured");

        $this->assertResponseCode($response, 403);
        $this->assertApiResponse($response, [
            'error' => 'You cannot feature notes for the link.',
        ]);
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

        $response = $this->apiRun('DELETE', "/api/v1/notes/{$note_1->id}/featured");

        $this->assertResponseCode($response, 200);
        $note_1 = $note_1->reload();
        $this->assertNull($note_1->featured_at);
        $note_2 = $note_2->reload();
        $this->assertNull($note_2->featured_at);
    }

    public function testDeleteFailsIfNotConnected(): void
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

        $response = $this->apiRun('DELETE', "/api/v1/notes/{$note->id}/featured");

        $this->assertResponseCode($response, 401);
        $this->assertApiResponse($response, [
            'error' => 'The request is not authenticated.',
        ]);
        $note = $note->reload();
        $this->assertNotNull($note->featured_at);
    }

    public function testDeleteFailsIfTheNoteDoesNotExist(): void
    {
        $this->login();

        $response = $this->apiRun('DELETE', '/api/v1/notes/not-an-id/featured');

        $this->assertResponseCode($response, 404);
        $this->assertApiResponse($response, [
            'error' => 'The note does not exist.',
        ]);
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

        $response = $this->apiRun('DELETE', "/api/v1/notes/{$note->id}/featured");

        $this->assertResponseCode($response, 403);
        $this->assertApiResponse($response, [
            'error' => 'You cannot unfeature notes for the link.',
        ]);
        $note = $note->reload();
        $this->assertNotNull($note->featured_at);
    }
}
