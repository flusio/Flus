<?php

namespace App\migrations;

use App\models;
use App\utils;
use tests\factories\LinkFactory;
use tests\factories\UserFactory;

class Migration202612110002FixStaleUrlHashesTest extends \PHPUnit\Framework\TestCase
{
    use \tests\MigrationsHelper;

    public function testMigrateFixesTheStaleUrlHashes(): void
    {
        $this->migrateUntil(Migration202612110002FixStaleUrlHashes::class);
        $user = UserFactory::create();
        $old_url = 'HTTPS://example.com/report';
        $new_url = 'https://example.com/report';
        $link = LinkFactory::create([
            'owner_id' => $user->owner()->id,
            'url' => $old_url,
        ]);
        $feed_link = LinkFactory::create([
            'owner_id' => models\SystemOwner::get()->id,
            'url' => $new_url,
        ]);
        models\UrlStatus::markAsReadLater($user, $link->reload());
        models\UrlStatus::markAsRead($user, $feed_link->reload());
        $migration = new Migration202612110002FixStaleUrlHashes();

        $result = $migration->migrate();

        $this->assertTrue($result);
        $link = $link->reload();
        $this->assertSame($new_url, $link->url);
        $this->assertSame(utils\Belt::hashUrl($new_url), $link->url_hash);
        $this->assertFalse(models\UrlStatus::existsBy([
            'user_id' => $user->id,
            'url_hash' => utils\Belt::hashUrl($old_url),
        ]));
        $url_status = models\UrlStatus::requireBy([
            'user_id' => $user->id,
            'url_hash' => utils\Belt::hashUrl($new_url),
        ]);
        $this->assertTrue($url_status->isRead());
        $this->assertTrue($url_status->isReadLater());
    }

    public function testMigrateDoesNothingIfTheLinksAreAlreadyDeduplicated(): void
    {
        $this->migrateUntil(Migration202612110002FixStaleUrlHashes::class);
        \Minz\Database::get()->exec(<<<'SQL'
            CREATE UNIQUE INDEX idx_links_owner_id_url_hash
            ON links (owner_id, url_hash) WHERE owner_id <> 'system'
        SQL);
        $user = UserFactory::create();
        $old_url = 'HTTPS://example.com/report';
        $link = LinkFactory::create([
            'owner_id' => $user->owner()->id,
            'url' => $old_url,
        ]);
        $migration = new Migration202612110002FixStaleUrlHashes();

        $result = $migration->migrate();

        $this->assertTrue($result);
        $this->assertSame($old_url, $link->reload()->url);
    }
}
