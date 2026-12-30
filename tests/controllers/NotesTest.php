<?php

namespace App\controllers;

use App\forms;
use App\models;
use App\utils;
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
    use \tests\FakerHelper;
    use \tests\LoginHelper;

    public function testEditRendersCorrectly(): void
    {
        $user = $this->login();
        /** @var string */
        $content = $this->fake('sentence');
        $link = LinkFactory::create([
            'owner_id' => $user->owner()->id,
        ]);
        $note = NoteFactory::create([
            'user_id' => $user->id,
            'link_id' => $link->id,
            'content' => $content,
        ]);

        $response = $this->appRun('GET', "/notes/{$note->id}/edit");

        $this->assertResponseCode($response, 200);
        $this->assertResponseTemplateName($response, 'notes/edit.html.twig');
        $this->assertResponseContains($response, $content);
    }

    public function testEditRedirectsToLoginIfNotConnected(): void
    {
        /** @var string */
        $content = $this->fake('sentence');
        $note = NoteFactory::create([
            'content' => $content,
        ]);

        $response = $this->appRun('GET', "/notes/{$note->id}/edit");

        $this->assertResponseCode($response, 302, "/login?redirect_to=%2Fnotes%2F{$note->id}%2Fedit");
    }

    public function testEditFailsIfNoteDoesNotExist(): void
    {
        $user = $this->login();
        /** @var string */
        $content = $this->fake('sentence');
        NoteFactory::create([
            'user_id' => $user->id,
            'content' => $content,
        ]);

        $response = $this->appRun('GET', '/notes/not-an-id/edit');

        $this->assertResponseCode($response, 404);
    }

    public function testEditFailsIfUserHasNoAccessToNote(): void
    {
        $this->login();
        $other_user = UserFactory::create();
        /** @var string */
        $content = $this->fake('sentence');
        $link = LinkFactory::create([
            'owner_id' => $other_user->owner()->id,
        ]);
        $note = NoteFactory::create([
            'user_id' => $other_user->id,
            'link_id' => $link->id,
            'content' => $content,
        ]);

        $response = $this->appRun('GET', "/notes/{$note->id}/edit");

        $this->assertResponseCode($response, 403);
    }

    public function testUpdateChangesContentAndRedirect(): void
    {
        $user = $this->login();
        /** @var string */
        $old_content = $this->fakeUnique('sentence');
        /** @var string */
        $new_content = $this->fakeUnique('sentence');
        $link = LinkFactory::create([
            'owner_id' => $user->owner()->id,
        ]);
        $note = NoteFactory::create([
            'user_id' => $user->id,
            'link_id' => $link->id,
            'content' => $old_content,
        ]);

        $response = $this->appRun('POST', "/notes/{$note->id}/edit", [
            'content' => $new_content,
            'csrf_token' => $this->csrfToken(forms\notes\EditNote::class),
        ]);

        $this->assertResponseCode($response, 302, "/links/{$note->link_id}#note-{$note->id}");
        $note = $note->reload();
        $this->assertSame($new_content, $note->content);
    }

    public function testUpdateChangesLinkTags(): void
    {
        $user = $this->login();
        $link = LinkFactory::create([
            'owner_id' => $user->owner()->id,
            'tags' => ['foo' => 'foo'],
        ]);
        $old_content = '#foo';
        $new_content = '#Bar';
        $note = NoteFactory::create([
            'user_id' => $user->id,
            'link_id' => $link->id,
            'content' => $old_content,
        ]);

        $response = $this->appRun('POST', "/notes/{$note->id}/edit", [
            'content' => $new_content,
            'csrf_token' => $this->csrfToken(forms\notes\EditNote::class),
        ]);

        $this->assertResponseCode($response, 302, "/links/{$link->id}#note-{$note->id}");
        $note = $note->reload();
        $this->assertSame($new_content, $note->content);
        $link = $link->reload();
        $this->assertEquals(['bar' => 'Bar'], $link->tags);
    }

    public function testUpdateWorksIfUserIsAuthorOfNoteOnLinkOfOrganisation(): void
    {
        $user = $this->login();
        $organisation = OrganisationFactory::create();
        $organisation->addMember($user, 'member', 'support');
        /** @var string */
        $old_content = $this->fakeUnique('sentence');
        /** @var string */
        $new_content = $this->fakeUnique('sentence');
        $link = LinkFactory::create([
            'owner_id' => $organisation->defaultTeam()->owner()->id,
        ]);
        $note = NoteFactory::create([
            'user_id' => $user->id,
            'link_id' => $link->id,
            'content' => $old_content,
        ]);

        $response = $this->appRun('POST', "/notes/{$note->id}/edit", [
            'content' => $new_content,
            'csrf_token' => $this->csrfToken(forms\notes\EditNote::class),
        ]);

        $this->assertResponseCode($response, 302, "/links/{$note->link_id}#note-{$note->id}");
        $note = $note->reload();
        $this->assertSame($new_content, $note->content);
    }

    public function testUpdateWorksIfUserIsAdminOfOrganisation(): void
    {
        $user = $this->login();
        $member = UserFactory::create();
        $organisation = OrganisationFactory::create();
        $organisation->addMember($user, 'admin', 'support');
        $organisation->addMember($member, 'member', 'support');
        /** @var string */
        $old_content = $this->fakeUnique('sentence');
        /** @var string */
        $new_content = $this->fakeUnique('sentence');
        $link = LinkFactory::create([
            'owner_id' => $organisation->defaultTeam()->owner()->id,
        ]);
        $note = NoteFactory::create([
            'user_id' => $member->id,
            'link_id' => $link->id,
            'content' => $old_content,
        ]);

        $response = $this->appRun('POST', "/notes/{$note->id}/edit", [
            'content' => $new_content,
            'csrf_token' => $this->csrfToken(forms\notes\EditNote::class),
        ]);

        $this->assertResponseCode($response, 302, "/links/{$note->link_id}#note-{$note->id}");
        $note = $note->reload();
        $this->assertSame($new_content, $note->content);
    }

    public function testUpdateRedirectsToLoginIfNotConnected(): void
    {
        $user = UserFactory::create();
        /** @var string */
        $old_content = $this->fakeUnique('sentence');
        /** @var string */
        $new_content = $this->fakeUnique('sentence');
        $note = NoteFactory::create([
            'user_id' => $user->id,
            'content' => $old_content,
        ]);

        $response = $this->appRun('POST', "/notes/{$note->id}/edit", [
            'content' => $new_content,
            'csrf_token' => $this->csrfToken(forms\notes\EditNote::class),
        ]);

        $this->assertResponseCode($response, 302, "/login?redirect_to=%2Fnotes%2F{$note->id}%2Fedit");
        $note = $note->reload();
        $this->assertSame($old_content, $note->content);
    }

    public function testUpdateFailsIfNoteDoesNotExist(): void
    {
        $user = $this->login();
        /** @var string */
        $old_content = $this->fakeUnique('sentence');
        /** @var string */
        $new_content = $this->fakeUnique('sentence');
        $note = NoteFactory::create([
            'user_id' => $user->id,
            'content' => $old_content,
        ]);

        $response = $this->appRun('POST', '/notes/not-an-id/edit', [
            'content' => $new_content,
            'csrf_token' => $this->csrfToken(forms\notes\EditNote::class),
        ]);

        $this->assertResponseCode($response, 404);
        $note = $note->reload();
        $this->assertSame($old_content, $note->content);
    }

    public function testUpdateFailsIfUserHasNoAccessToNote(): void
    {
        $this->login();
        $other_user = UserFactory::create();
        /** @var string */
        $old_content = $this->fakeUnique('sentence');
        /** @var string */
        $new_content = $this->fakeUnique('sentence');
        $link = LinkFactory::create([
            'owner_id' => $other_user->owner()->id,
        ]);
        $note = NoteFactory::create([
            'user_id' => $other_user->id,
            'link_id' => $link->id,
            'content' => $old_content,
        ]);

        $response = $this->appRun('POST', "/notes/{$note->id}/edit", [
            'content' => $new_content,
            'csrf_token' => $this->csrfToken(forms\notes\EditNote::class),
        ]);

        $this->assertResponseCode($response, 403);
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
        /** @var string */
        $old_content = $this->fakeUnique('sentence');
        /** @var string */
        $new_content = $this->fakeUnique('sentence');
        $link = LinkFactory::create([
            'owner_id' => $organisation->defaultTeam()->owner()->id,
        ]);
        $note = NoteFactory::create([
            'user_id' => $other_member->id,
            'link_id' => $link->id,
            'content' => $old_content,
        ]);

        $response = $this->appRun('POST', "/notes/{$note->id}/edit", [
            'content' => $new_content,
            'csrf_token' => $this->csrfToken(forms\notes\EditNote::class),
        ]);

        $this->assertResponseCode($response, 403);
        $note = $note->reload();
        $this->assertSame($old_content, $note->content);
    }

    public function testUpdateFailsIfAuthorIsNoLongerMemberOfOrganisation(): void
    {
        $user = $this->login();
        $admin = UserFactory::create();
        $organisation = OrganisationFactory::create();
        $organisation->addMember($admin, 'admin', 'support');
        $organisation->addMember($user, 'member', 'support');
        /** @var string */
        $old_content = $this->fakeUnique('sentence');
        /** @var string */
        $new_content = $this->fakeUnique('sentence');
        $link = LinkFactory::create([
            'owner_id' => $organisation->defaultTeam()->owner()->id,
        ]);
        $note = NoteFactory::create([
            'user_id' => $user->id,
            'link_id' => $link->id,
            'content' => $old_content,
        ]);
        $organisation->removeMember($user, $admin);

        $response = $this->appRun('POST', "/notes/{$note->id}/edit", [
            'content' => $new_content,
            'csrf_token' => $this->csrfToken(forms\notes\EditNote::class),
        ]);

        $this->assertResponseCode($response, 403);
        $note = $note->reload();
        $this->assertSame($old_content, $note->content);
    }

    public function testUpdateFailsIfContentIsEmpty(): void
    {
        $user = $this->login();
        /** @var string */
        $old_content = $this->fakeUnique('sentence');
        $new_content = '';
        $link = LinkFactory::create([
            'owner_id' => $user->owner()->id,
        ]);
        $note = NoteFactory::create([
            'user_id' => $user->id,
            'link_id' => $link->id,
            'content' => $old_content,
        ]);

        $response = $this->appRun('POST', "/notes/{$note->id}/edit", [
            'content' => $new_content,
            'csrf_token' => $this->csrfToken(forms\notes\EditNote::class),
        ]);

        $this->assertResponseCode($response, 400);
        $this->assertResponseContains($response, 'The content is required');
        $note = $note->reload();
        $this->assertSame($old_content, $note->content);
    }

    public function testUpdateFailsIfCsrfIsInvalid(): void
    {
        $user = $this->login();
        /** @var string */
        $old_content = $this->fakeUnique('sentence');
        /** @var string */
        $new_content = $this->fakeUnique('sentence');
        $link = LinkFactory::create([
            'owner_id' => $user->owner()->id,
        ]);
        $note = NoteFactory::create([
            'user_id' => $user->id,
            'link_id' => $link->id,
            'content' => $old_content,
        ]);

        $response = $this->appRun('POST', "/notes/{$note->id}/edit", [
            'content' => $new_content,
            'csrf_token' => 'not the token',
        ]);

        $this->assertResponseCode($response, 400);
        $this->assertResponseContains($response, 'A security verification failed');
        $note = $note->reload();
        $this->assertSame($old_content, $note->content);
    }

    public function testDeleteDeletesNoteAndRedirects(): void
    {
        $user = $this->login();
        $link = LinkFactory::create([
            'owner_id' => $user->owner()->id,
        ]);
        $note = NoteFactory::create([
            'user_id' => $user->id,
            'link_id' => $link->id,
        ]);

        $response = $this->appRun('POST', "/notes/{$note->id}/delete", [
            'csrf_token' => $this->csrfToken(forms\notes\DeleteNote::class),
        ]);

        $this->assertResponseCode($response, 302, '/');
        $this->assertFalse(models\Note::exists($note->id));
    }

    public function testDeleteChangesLinkTags(): void
    {
        $user = $this->login();
        $link = LinkFactory::create([
            'owner_id' => $user->owner()->id,
            'tags' => ['foo'],
        ]);
        $note = NoteFactory::create([
            'user_id' => $user->id,
            'link_id' => $link->id,
            'content' => '#foo',
        ]);

        $response = $this->appRun('POST', "/notes/{$note->id}/delete", [
            'csrf_token' => $this->csrfToken(forms\notes\DeleteNote::class),
        ]);

        $this->assertResponseCode($response, 302, '/');
        $this->assertFalse(models\Note::exists($note->id));
        $link = $link->reload();
        $this->assertEquals([], $link->tags);
    }

    public function testDeleteWorksIfUserIsAdminOfOrganisation(): void
    {
        $user = $this->login();
        $member = UserFactory::create();
        $organisation = OrganisationFactory::create();
        $organisation->addMember($user, 'admin', 'support');
        $organisation->addMember($member, 'member', 'support');
        $link = LinkFactory::create([
            'owner_id' => $organisation->defaultTeam()->owner()->id,
        ]);
        $note = NoteFactory::create([
            'user_id' => $member->id,
            'link_id' => $link->id,
        ]);

        $response = $this->appRun('POST', "/notes/{$note->id}/delete", [
            'csrf_token' => $this->csrfToken(forms\notes\DeleteNote::class),
        ]);

        $this->assertResponseCode($response, 302, '/');
        $this->assertFalse(models\Note::exists($note->id));
    }

    public function testDeleteRedirectsIfNotConnected(): void
    {
        $user = UserFactory::create();
        $note = NoteFactory::create([
            'user_id' => $user->id,
        ]);

        $response = $this->appRun('POST', "/notes/{$note->id}/delete", [
            'csrf_token' => $this->csrfToken(forms\notes\DeleteNote::class),
        ]);

        $this->assertResponseCode($response, 302, '/login?redirect_to=%2F');
        $this->assertTrue(models\Note::exists($note->id));
    }

    public function testDeleteFailsIfNoteIsNotOwned(): void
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

        $response = $this->appRun('POST', "/notes/{$note->id}/delete", [
            'csrf_token' => $this->csrfToken(forms\notes\DeleteNote::class),
        ]);

        $this->assertResponseCode($response, 403);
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

        $response = $this->appRun('POST', "/notes/{$note->id}/delete", [
            'csrf_token' => $this->csrfToken(forms\notes\DeleteNote::class),
        ]);

        $this->assertResponseCode($response, 403);
        $this->assertTrue(models\Note::exists($note->id));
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
        ]);

        $response = $this->appRun('POST', "/notes/{$note->id}/delete", [
            'csrf_token' => 'not the token',
        ]);

        $this->assertResponseCode($response, 302, '/');
        $this->assertTrue(models\Note::exists($note->id));
        $error = utils\Notification::popError();
        $this->assertStringContainsString('A security verification failed', $error);
    }
}
