<?php

namespace App\controllers\api\v1\links;

use tests\factories\LinkFactory;
use tests\factories\UserFactory;

class LaterTest extends \PHPUnit\Framework\TestCase
{
    use \Minz\Tests\InitializerHelper;
    use \tests\ApiHelper;

    public function testCreateMarksTheLinkToReadLater(): void
    {
        $user = $this->login();
        $link = LinkFactory::create([
            'owner_id' => $user->owner()->id,
        ]);

        $this->assertFalse($user->hasReadLater($link));

        $response = $this->apiRun('POST', "/api/v1/links/{$link->id}/later");

        $this->assertResponseCode($response, 200);
        $this->assertTrue($user->hasReadLater($link));
    }

    public function testCreateFailsIfTheLinkIsNotOwned(): void
    {
        $user = $this->login();
        $link = LinkFactory::create([
            'owner_id' => UserFactory::create()->owner()->id,
        ]);

        $this->assertFalse($user->hasReadLater($link));

        $response = $this->apiRun('POST', "/api/v1/links/{$link->id}/later");

        $this->assertResponseCode($response, 403);
        $this->assertFalse($user->hasReadLater($link));
        $this->assertApiResponse($response, [
            'error' => 'You cannot update the link.',
        ]);
    }

    public function testCreateFailsIfTheLinkDoesNotExist(): void
    {
        $this->login();

        $response = $this->apiRun('POST', '/api/v1/links/not-an-id/later');

        $this->assertResponseCode($response, 404);
        $this->assertApiResponse($response, [
            'error' => 'The link does not exist.',
        ]);
    }

    public function testCreateFailsIfNotConnected(): void
    {
        $user = UserFactory::create();
        $link = LinkFactory::create([
            'owner_id' => $user->owner()->id,
        ]);

        $this->assertFalse($user->hasReadLater($link));

        $response = $this->apiRun('POST', "/api/v1/links/{$link->id}/later");

        $this->assertResponseCode($response, 401);
        $this->assertFalse($user->hasReadLater($link));
        $this->assertApiResponse($response, [
            'error' => 'The request is not authenticated.',
        ]);
    }
}
