<?php

namespace App\migrations;

class Migration202612080002CreateAltchaUsedChallenges
{
    public function migrate(): bool
    {
        $database = \Minz\Database::get();

        $database->exec(<<<'SQL'
            CREATE TABLE altcha_used_challenges (
                signature TEXT PRIMARY KEY,
                created_at TIMESTAMPTZ NOT NULL,
                expired_at TIMESTAMPTZ NOT NULL
            );

            CREATE INDEX idx_altcha_used_challenges_expired_at ON altcha_used_challenges(expired_at);
        SQL);

        return true;
    }

    public function rollback(): bool
    {
        $database = \Minz\Database::get();

        $database->exec(<<<'SQL'
            DROP TABLE altcha_used_challenges;
        SQL);

        return true;
    }
}
