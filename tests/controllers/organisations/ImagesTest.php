<?php

namespace App\controllers\organisations;

use App\forms;
use App\images;
use App\models;
use tests\factories\OrganisationFactory;

class ImagesTest extends \PHPUnit\Framework\TestCase
{
    use \Minz\Tests\ApplicationHelper;
    use \Minz\Tests\CsrfHelper;
    use \Minz\Tests\FilesHelper;
    use \Minz\Tests\InitializerHelper;
    use \Minz\Tests\ResponseAsserts;
    use \tests\FilesystemHelper;
    use \tests\LoginHelper;

    public function testEditRendersCorrectly(): void
    {
        $user = $this->login();
        $organisation = OrganisationFactory::create();
        $organisation->addMember($user, 'admin', 'support');

        $response = $this->appRun('GET', "/organisations/{$organisation->id}/image");

        $this->assertResponseCode($response, 200);
        $this->assertResponseTemplateName($response, 'organisations/images/edit.html.twig');
        $this->assertResponseContains($response, 'Organisation logo');
    }

    public function testEditFailsIfUserIsNotAdminOfTheOrganisation(): void
    {
        $user = $this->login();
        $organisation = OrganisationFactory::create();
        $organisation->addMember($user, 'member', 'support');

        $response = $this->appRun('GET', "/organisations/{$organisation->id}/image");

        $this->assertResponseCode($response, 403);
    }

    public function testUpdateSetsImageFilenameAndRedirects(): void
    {
        $image_filepath = \App\Configuration::$app_path . '/public/static/default-card.png';
        $tmp_filepath = $this->tmpCopyFile($image_filepath);
        $user = $this->login();
        $organisation = OrganisationFactory::create([
            'image_filename' => null,
        ]);
        $organisation->addMember($user, 'admin', 'support');
        $file = [
            'tmp_name' => $tmp_filepath,
            'name' => 'image.png',
            'error' => UPLOAD_ERR_OK,
        ];

        $response = $this->appRun('POST', "/organisations/{$organisation->id}/image", [
            'csrf_token' => $this->csrfToken(forms\organisations\EditOrganisationImage::class),
            'image' => $file,
        ]);

        $this->assertResponseCode($response, 302, "/organisations/{$organisation->id}/image");
        $organisation = $organisation->reload();
        $expected_filename = hash_file('sha256', $image_filepath) . '.webp';
        $this->assertSame($expected_filename, $organisation->image_filename);
        $this->assertTrue(file_exists(images\Storage::filepath('logos', $expected_filename)));
    }

    public function testUpdateRecordsAnEvent(): void
    {
        $image_filepath = \App\Configuration::$app_path . '/public/static/default-card.png';
        $tmp_filepath = $this->tmpCopyFile($image_filepath);
        $user = $this->login([
            'username' => 'Alix Hambourg',
        ]);
        $organisation = OrganisationFactory::create([
            'name' => 'Flus Corp',
            'image_filename' => null,
        ]);
        $organisation->addMember($user, 'admin', 'support');
        $file = [
            'tmp_name' => $tmp_filepath,
            'name' => 'image.png',
            'error' => UPLOAD_ERR_OK,
        ];

        $response = $this->appRun('POST', "/organisations/{$organisation->id}/image", [
            'csrf_token' => $this->csrfToken(forms\organisations\EditOrganisationImage::class),
            'image' => $file,
        ]);

        $this->assertResponseCode($response, 302, "/organisations/{$organisation->id}/image");
        $event = models\OrganisationEvent::requireBy([
            'organisation_id' => $organisation->id,
            'type' => 'logo_changed',
        ]);
        $this->assertSame('Flus Corp', $event->organisation_name);
        $this->assertSame('user', $event->actor_type);
        $this->assertSame($user->id, $event->actor_user_id);
        $this->assertSame('Alix Hambourg', $event->actor_label);
    }

    public function testUpdateDoesNotRecordAnEventIfTheImageDoesNotChange(): void
    {
        $image_filepath = \App\Configuration::$app_path . '/public/static/default-card.png';
        $tmp_filepath = $this->tmpCopyFile($image_filepath);
        $user = $this->login();
        $organisation = OrganisationFactory::create([
            'image_filename' => hash_file('sha256', $image_filepath) . '.webp',
        ]);
        $organisation->addMember($user, 'admin', 'support');
        $file = [
            'tmp_name' => $tmp_filepath,
            'name' => 'image.png',
            'error' => UPLOAD_ERR_OK,
        ];

        $response = $this->appRun('POST', "/organisations/{$organisation->id}/image", [
            'csrf_token' => $this->csrfToken(forms\organisations\EditOrganisationImage::class),
            'image' => $file,
        ]);

        $this->assertResponseCode($response, 302, "/organisations/{$organisation->id}/image");
        $this->assertFalse(models\OrganisationEvent::existsBy([
            'organisation_id' => $organisation->id,
            'type' => 'logo_changed',
        ]));
    }

    public function testUpdateFailsIfUserIsNotAdminOfTheOrganisation(): void
    {
        $image_filepath = \App\Configuration::$app_path . '/public/static/default-card.png';
        $tmp_filepath = $this->tmpCopyFile($image_filepath);
        $user = $this->login();
        $organisation = OrganisationFactory::create([
            'image_filename' => null,
        ]);
        $organisation->addMember($user, 'member', 'support');
        $file = [
            'tmp_name' => $tmp_filepath,
            'name' => 'image.png',
            'error' => UPLOAD_ERR_OK,
        ];

        $response = $this->appRun('POST', "/organisations/{$organisation->id}/image", [
            'csrf_token' => $this->csrfToken(forms\organisations\EditOrganisationImage::class),
            'image' => $file,
        ]);

        $this->assertResponseCode($response, 403);
        $organisation = $organisation->reload();
        $this->assertNull($organisation->image_filename);
    }

    public function testUpdateFailsIfCsrfIsInvalid(): void
    {
        $image_filepath = \App\Configuration::$app_path . '/public/static/default-card.png';
        $tmp_filepath = $this->tmpCopyFile($image_filepath);
        $user = $this->login();
        $organisation = OrganisationFactory::create([
            'image_filename' => null,
        ]);
        $organisation->addMember($user, 'admin', 'support');
        $file = [
            'tmp_name' => $tmp_filepath,
            'name' => 'image.png',
            'error' => UPLOAD_ERR_OK,
        ];

        $response = $this->appRun('POST', "/organisations/{$organisation->id}/image", [
            'csrf_token' => 'not the token',
            'image' => $file,
        ]);

        $this->assertResponseCode($response, 400);
        $this->assertResponseContains($response, 'A security verification failed');
        $organisation = $organisation->reload();
        $this->assertNull($organisation->image_filename);
    }

    public function testUpdateFailsIfFileIsMissing(): void
    {
        $user = $this->login();
        $organisation = OrganisationFactory::create([
            'image_filename' => null,
        ]);
        $organisation->addMember($user, 'admin', 'support');

        $response = $this->appRun('POST', "/organisations/{$organisation->id}/image", [
            'csrf_token' => $this->csrfToken(forms\organisations\EditOrganisationImage::class),
        ]);

        $this->assertResponseCode($response, 400);
        $this->assertResponseContains($response, 'The file is required.');
        $organisation = $organisation->reload();
        $this->assertNull($organisation->image_filename);
    }
}
