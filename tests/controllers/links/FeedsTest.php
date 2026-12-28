<?php

namespace App\controllers\links;

use tests\factories\CollectionFactory;
use tests\factories\LinkFactory;
use tests\factories\NoteFactory;
use tests\factories\UserFactory;

class FeedsTest extends \PHPUnit\Framework\TestCase
{
    use \Minz\Tests\ApplicationHelper;
    use \Minz\Tests\InitializerHelper;
    use \Minz\Tests\ResponseAsserts;
    use \tests\FakerHelper;

    public function testShowRendersCorrectly(): void
    {
        /** @var string */
        $title = $this->fake('words', 3, true);
        $other_user = UserFactory::create();
        $link = LinkFactory::create([
            'owner_id' => $other_user->owner()->id,
            'title' => $title,
            'is_hidden' => false,
        ]);
        $collection = CollectionFactory::create([
            'owner_id' => $other_user->owner()->id,
            'is_public' => true,
        ]);
        $collection->addLinks([$link], by: $other_user);
        NoteFactory::create([
            'link_id' => $link->id,
            'content' => '**foo bar**',
        ]);

        $response = $this->appRun('GET', "/links/{$link->id}/feed.atom.xml");

        $this->assertResponseCode($response, 200);
        $this->assertResponseTemplateName($response, 'links/feeds/show.atom.xml.twig');
        $this->assertResponseContains($response, '<strong>foo bar</strong>');
        $this->assertResponseHeaders($response, [
            'Content-Type' => 'application/xml',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function testShowFailsIfLinkIsInaccessible(): void
    {
        /** @var string */
        $title = $this->fake('words', 3, true);
        $link = LinkFactory::create([
            'title' => $title,
            'is_hidden' => true,
        ]);
        /** @var string */
        $content = $this->fake('paragraphs', 3, true);
        NoteFactory::create([
            'link_id' => $link->id,
            'content' => $content,
        ]);

        $response = $this->appRun('GET', "/links/{$link->id}/feed.atom.xml");

        $this->assertResponseCode($response, 403);
    }

    public function testAliasRedirectsToShow(): void
    {
        $link = LinkFactory::create();

        $response = $this->appRun('GET', "/links/{$link->id}/feed");

        $this->assertResponseCode($response, 301, "/links/{$link->id}/feed.atom.xml");
    }
}
