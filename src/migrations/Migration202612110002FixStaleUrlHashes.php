<?php

namespace App\migrations;

use App\utils;
use SpiderBits\Url;

class Migration202612110002FixStaleUrlHashes
{
    public function migrate(): bool
    {
        $database = \Minz\Database::get();

        // This index can only be created once the owner_id columns are filled
        // and the links deduplicated: by the next migrations, or by the
        // `migrations owners` command of Flus 3.0.x.
        $statement = $database->query(<<<'SQL'
            SELECT 1 WHERE to_regclass('idx_links_owner_id_url_hash') IS NOT NULL
        SQL);

        if ($statement->fetchColumn() !== false) {
            return true;
        }

        // The URLs sanitized with older rules have a hash which doesn't match
        // the one of the same URL sanitized today. They are sanitized again,
        // so the deduplication of the next migration finds them.

        $list_links_statement = $database->prepare(<<<'SQL'
            SELECT id, url, url_hash FROM links
            WHERE id > :last_id
            ORDER BY id
            LIMIT 1000
        SQL);

        // Merge the statuses of the users having a status under both hashes.
        $merge_statuses_statement = $database->prepare(<<<'SQL'
            UPDATE url_statuses AS new_hash_status
            SET created_at = LEAST(new_hash_status.created_at, old_hash_status.created_at),
                read_at = LEAST(new_hash_status.read_at, old_hash_status.read_at),
                read_later_at = LEAST(new_hash_status.read_later_at, old_hash_status.read_later_at),
                dismissed_at = LEAST(new_hash_status.dismissed_at, old_hash_status.dismissed_at)
            FROM url_statuses AS old_hash_status
            WHERE old_hash_status.user_id = new_hash_status.user_id
            AND old_hash_status.url_hash = :old_url_hash
            AND new_hash_status.url_hash = :new_url_hash
        SQL);

        $delete_merged_statuses_statement = $database->prepare(<<<'SQL'
            DELETE FROM url_statuses AS old_hash_status
            USING url_statuses AS new_hash_status
            WHERE old_hash_status.user_id = new_hash_status.user_id
            AND old_hash_status.url_hash = :old_url_hash
            AND new_hash_status.url_hash = :new_url_hash
        SQL);

        $move_statuses_statement = $database->prepare(<<<'SQL'
            UPDATE url_statuses
            SET url_hash = :new_url_hash
            WHERE url_hash = :old_url_hash
        SQL);

        // The database computes the new url_hash of the links.
        $change_urls_statement = $database->prepare(<<<'SQL'
            UPDATE links
            SET url = :new_url
            WHERE url_hash = :old_url_hash
        SQL);

        $last_id = '';

        while (true) {
            $list_links_statement->execute([':last_id' => $last_id]);

            /** @var list<array{id: string, url: string, url_hash: string}> $links */
            $links = $list_links_statement->fetchAll();

            if (!$links) {
                break;
            }

            foreach ($links as $link) {
                $sanitized_url = Url::sanitize($link['url']);

                if ($sanitized_url === $link['url'] || !Url::isValid($sanitized_url)) {
                    continue;
                }

                $merge_statuses_statement->execute([
                    ':old_url_hash' => $link['url_hash'],
                    ':new_url_hash' => utils\Belt::hashUrl($sanitized_url),
                ]);

                $delete_merged_statuses_statement->execute([
                    ':old_url_hash' => $link['url_hash'],
                    ':new_url_hash' => utils\Belt::hashUrl($sanitized_url),
                ]);

                $move_statuses_statement->execute([
                    ':old_url_hash' => $link['url_hash'],
                    ':new_url_hash' => utils\Belt::hashUrl($sanitized_url),
                ]);

                $change_urls_statement->execute([
                    ':old_url_hash' => $link['url_hash'],
                    ':new_url' => $sanitized_url,
                ]);
            }

            $last_id = $links[count($links) - 1]['id'];
        }

        return true;
    }

    public function rollback(): bool
    {
        // Do nothing on purpose.
        return true;
    }
}
