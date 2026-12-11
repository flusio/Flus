<?php

namespace App\controllers;

use App\models;
use tests\factories\LinkFactory;
use tests\factories\UserFactory;

class ReadTest extends \PHPUnit\Framework\TestCase
{
    use \Minz\Tests\ApplicationHelper;
    use \Minz\Tests\InitializerHelper;
    use \Minz\Tests\ResponseAsserts;
    use \tests\FakerHelper;
    use \tests\LoginHelper;

    public function testIndexRendersCorrectly(): void
    {
        $user = $this->login();
        /** @var string */
        $link_title = $this->fake('words', 3, true);
        $link = LinkFactory::create([
            'owner_id' => $user->owner()->id,
            'title' => $link_title,
        ]);
        $user->markAsRead($link);

        $response = $this->appRun('GET', '/read');

        $this->assertResponseCode($response, 200);
        $this->assertResponseTemplateName($response, 'read/index.html.twig');
        $this->assertResponseContains($response, $link_title);
    }

    public function testIndexRedirectsIfNotConnected(): void
    {
        $user = UserFactory::create();
        $link = LinkFactory::create([
            'owner_id' => $user->owner()->id,
        ]);
        $user->markAsRead($link);

        $response = $this->appRun('GET', '/read');

        $this->assertResponseCode($response, 302, '/login?redirect_to=%2Fread');
    }
}
