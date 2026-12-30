<?php

namespace App\controllers\api\v1;

use App\models;
use tests\factories\LinkFactory;
use tests\factories\NoteFactory;
use tests\factories\OrganisationFactory;
use tests\factories\UserFactory;

class NotesTest extends \PHPUnit\Framework\TestCase
{
    use \Minz\Tests\InitializerHelper;
    use \tests\ApiHelper;

    public function testUpdateChangesTheContent(): void
    {
        $user = $this->login();
        $old_content = 'My note';
        $new_content = 'The note';
        $link = LinkFactory::create([
            'owner_id' => $user->owner()->id,
        ]);
        $note = NoteFactory::create([
            'user_id' => $user->id,
            'link_id' => $link->id,
            'content' => $old_content,
        ]);

        $response = $this->apiRun('PATCH', "/api/v1/notes/{$note->id}", [
            'content' => $new_content,
        ]);

        $this->assertResponseCode($response, 200);
        $note = $note->reload();
        $this->assertSame($new_content, $note->content);
    }

    public function testUpdateFailsIfContentIsEmpty(): void
    {
        $user = $this->login();
        $old_content = 'My note';
        $new_content = '';
        $link = LinkFactory::create([
            'owner_id' => $user->owner()->id,
        ]);
        $note = NoteFactory::create([
            'user_id' => $user->id,
            'link_id' => $link->id,
            'content' => $old_content,
        ]);

        $response = $this->apiRun('PATCH', "/api/v1/notes/{$note->id}", [
            'content' => $new_content,
        ]);

        $this->assertResponseCode($response, 400);
        $this->assertApiError(
            $response,
            'content',
            ['presence', 'The content is required.']
        );
        $note = $note->reload();
        $this->assertSame($old_content, $note->content);
    }

    public function testUpdateFailsIfPermissionIsNotGiven(): void
    {
        $this->login();
        $old_content = 'My note';
        $new_content = 'The note';
        $other_user = UserFactory::create();
        $link = LinkFactory::create([
            'owner_id' => $other_user->owner()->id,
        ]);
        $note = NoteFactory::create([
            'user_id' => $other_user->id,
            'link_id' => $link->id,
            'content' => $old_content,
        ]);

        $response = $this->apiRun('PATCH', "/api/v1/notes/{$note->id}", [
            'content' => $new_content,
        ]);

        $this->assertResponseCode($response, 403);
        $this->assertApiResponse($response, [
            'error' => 'You cannot update the note.',
        ]);
        $note = $note->reload();
        $this->assertSame($old_content, $note->content);
    }

    public function testUpdateFailsIfNoteIsWrittenByAnotherMemberOfOrganisation(): void
    {
        $user = $this->login();
        $other_member = UserFactory::create();
        $organisation = OrganisationFactory::create();
        $organisation->addMember($user, 'member', 'support');
        $organisation->addMember($other_member, 'member', 'support');
        $link = LinkFactory::create([
            'owner_id' => $organisation->defaultTeam()->owner()->id,
        ]);
        $old_content = 'My note';
        $new_content = 'The note';
        $note = NoteFactory::create([
            'user_id' => $other_member->id,
            'link_id' => $link->id,
            'content' => $old_content,
        ]);

        $response = $this->apiRun('PATCH', "/api/v1/notes/{$note->id}", [
            'content' => $new_content,
        ]);

        $this->assertResponseCode($response, 403);
        $this->assertApiResponse($response, [
            'error' => 'You cannot update the note.',
        ]);
        $note = $note->reload();
        $this->assertSame($old_content, $note->content);
    }

    public function testUpdateFailsIfTheNoteDoesNotExist(): void
    {
        $user = $this->login();
        $old_content = 'My note';
        $new_content = 'The note';
        $note = NoteFactory::create([
            'user_id' => $user->id,
            'content' => $old_content,
        ]);

        $response = $this->apiRun('PATCH', "/api/v1/notes/not-an-id", [
            'content' => $new_content,
        ]);

        $this->assertResponseCode($response, 404);
        $this->assertApiResponse($response, [
            'error' => 'The note does not exist.',
        ]);
        $note = $note->reload();
        $this->assertSame($old_content, $note->content);
    }

    public function testUpdateFailsIfNotConnected(): void
    {
        $user = UserFactory::create();
        $old_content = 'My note';
        $new_content = 'The note';
        $note = NoteFactory::create([
            'user_id' => $user->id,
            'content' => $old_content,
        ]);

        $response = $this->apiRun('PATCH', "/api/v1/notes/{$note->id}", [
            'content' => $new_content,
        ]);

        $this->assertResponseCode($response, 401);
        $this->assertApiResponse($response, [
            'error' => 'The request is not authenticated.',
        ]);
        $note = $note->reload();
        $this->assertSame($old_content, $note->content);
    }

    public function testDeleteRemovesTheNote(): void
    {
        $user = $this->login();
        $link = LinkFactory::create([
            'owner_id' => $user->owner()->id,
        ]);
        $note = NoteFactory::create([
            'user_id' => $user->id,
            'link_id' => $link->id,
        ]);

        $response = $this->apiRun('DELETE', "/api/v1/notes/{$note->id}");

        $this->assertResponseCode($response, 200);
        $this->assertFalse(models\Note::exists($note->id));
    }

    public function testDeleteFailsIfPermissionIsNotGiven(): void
    {
        $this->login();
        $other_user = UserFactory::create();
        $link = LinkFactory::create([
            'owner_id' => $other_user->owner()->id,
        ]);
        $note = NoteFactory::create([
            'user_id' => $other_user->id,
            'link_id' => $link->id,
        ]);

        $response = $this->apiRun('DELETE', "/api/v1/notes/{$note->id}");

        $this->assertResponseCode($response, 403);
        $this->assertApiResponse($response, [
            'error' => 'You cannot delete the note.',
        ]);
        $this->assertTrue(models\Note::exists($note->id));
    }

    public function testDeleteFailsIfNoteIsWrittenByAnotherMemberOfOrganisation(): void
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
        ]);

        $response = $this->apiRun('DELETE', "/api/v1/notes/{$note->id}");

        $this->assertResponseCode($response, 403);
        $this->assertApiResponse($response, [
            'error' => 'You cannot delete the note.',
        ]);
        $this->assertTrue(models\Note::exists($note->id));
    }

    public function testDeleteFailsIfTheNoteDoesNotExist(): void
    {
        $user = $this->login();
        $note = NoteFactory::create([
            'user_id' => $user->id,
        ]);

        $response = $this->apiRun('DELETE', "/api/v1/notes/not-an-id");

        $this->assertResponseCode($response, 404);
        $this->assertApiResponse($response, [
            'error' => 'The note does not exist.',
        ]);
        $this->assertTrue(models\Note::exists($note->id));
    }

    public function testDeleteFailsIfNotConnected(): void
    {
        $user = UserFactory::create();
        $note = NoteFactory::create([
            'user_id' => $user->id,
        ]);

        $response = $this->apiRun('PATCH', "/api/v1/notes/{$note->id}");

        $this->assertResponseCode($response, 401);
        $this->assertApiResponse($response, [
            'error' => 'The request is not authenticated.',
        ]);
        $this->assertTrue(models\Note::exists($note->id));
    }
}
