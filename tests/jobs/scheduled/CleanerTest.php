<?php

namespace App\jobs\scheduled;

use App\http;
use App\models;
use tests\factories\CollectionFactory;
use tests\factories\FeedFactory;
use tests\factories\FeedLinkFactory;
use tests\factories\FetchErrorFactory;
use tests\factories\FetchLogFactory;
use tests\factories\LinkFactory;
use tests\factories\MastodonAccountFactory;
use tests\factories\OrganisationEventFactory;
use tests\factories\OrganisationFactory;
use tests\factories\SessionFactory;
use tests\factories\TokenFactory;
use tests\factories\UserFactory;

class CleanerTest extends \PHPUnit\Framework\TestCase
{
    use \Minz\Tests\InitializerHelper;
    use \Minz\Tests\TimeHelper;
    use \tests\FakerHelper;
    use \tests\HttpHelper;

    #[\PHPUnit\Framework\Attributes\BeforeClass]
    public static function initEngine(): void
    {
        $router = \App\Router::load();
        \Minz\Engine::init($router);
    }

    #[\PHPUnit\Framework\Attributes\After]
    public function resetSubscriptionConfiguration(): void
    {
        \App\Configuration::$application['subscriptions_enabled'] = false;
    }

    public function testQueue(): void
    {
        $cleaner_job = new Cleaner();

        $this->assertSame('default', $cleaner_job->queue);
    }

    public function testSchedule(): void
    {
        /** @var \DateTimeImmutable */
        $now = $this->fake('dateTime');
        $this->freeze($now);

        $cleaner_job = new Cleaner();

        $this->assertSame('+1 day', $cleaner_job->frequency);
    }

    public function testPerformDeletesHttpCacheOutsideValidityInterval(): void
    {
        $this->freeze();
        $cache_item = self::$http_cache->getItem('foo');
        $cache_item->expiresAt(\Minz\Time::ago(1, 'day'));
        self::$http_cache->save($cache_item);
        $cleaner_job = new Cleaner();

        $this->assertTrue(self::$http_cache->hasItem('foo'));

        $cleaner_job->perform();

        $this->assertFalse(self::$http_cache->hasItem('foo'));
    }

    public function testPerformKeepsFilesWithinValidityInterval(): void
    {
        $this->freeze();
        $cache_item = self::$http_cache->getItem('foo');
        $cache_item->expiresAt(\Minz\Time::fromNow(1, 'day'));
        self::$http_cache->save($cache_item);
        $cleaner_job = new Cleaner();

        $this->assertTrue(self::$http_cache->hasItem('foo'));

        $cleaner_job->perform();

        $this->assertTrue(self::$http_cache->hasItem('foo'));
    }

    public function testPerformDeletesOldFetchLogs(): void
    {
        $this->freeze();
        $cleaner_job = new Cleaner();
        /** @var int */
        $days = $this->fake('numberBetween', 4, 9000);
        $created_at = \Minz\Time::ago($days, 'days');
        $fetch_log = FetchLogFactory::create([
            'created_at' => $created_at,
        ]);

        $cleaner_job->perform();

        $this->assertFalse(http\FetchLog::exists($fetch_log->id));
    }

    public function testPerformKeepsFreshFetchLogs(): void
    {
        $this->freeze();
        $cleaner_job = new Cleaner();
        /** @var int */
        $days = $this->fake('numberBetween', 0, 3);
        $created_at = \Minz\Time::ago($days, 'days');
        $fetch_log = FetchLogFactory::create([
            'created_at' => $created_at,
        ]);

        $cleaner_job->perform();

        $this->assertTrue(http\FetchLog::exists($fetch_log->id));
    }

    public function testPerformDeletesOldFetchErrors(): void
    {
        $this->freeze();
        $cleaner_job = new Cleaner();
        /** @var int */
        $days = $this->fake('numberBetween', 8, 9000);
        $created_at = \Minz\Time::ago($days, 'days');
        $fetch_error = FetchErrorFactory::create([
            'created_at' => $created_at,
        ]);

        $cleaner_job->perform();

        $this->assertFalse(http\FetchError::exists($fetch_error->id));
    }

    public function testPerformKeepsFreshFetchErrors(): void
    {
        $this->freeze();
        $cleaner_job = new Cleaner();
        /** @var int */
        $days = $this->fake('numberBetween', 0, 7);
        $created_at = \Minz\Time::ago($days, 'days');
        $fetch_error = FetchErrorFactory::create([
            'created_at' => $created_at,
        ]);

        $cleaner_job->perform();

        $this->assertTrue(http\FetchError::exists($fetch_error->id));
    }

    public function testPerformDeletesExpiredSession(): void
    {
        $this->freeze();
        $cleaner_job = new Cleaner();
        /** @var int */
        $days = $this->fake('numberBetween', 0, 9000);
        $expired_at = \Minz\Time::ago($days, 'days');
        $token = TokenFactory::create([
            'expired_at' => $expired_at,
        ]);
        $session = SessionFactory::create([
            'token' => $token->token,
        ]);

        $cleaner_job->perform();

        $this->assertFalse(models\Session::exists($session->id));
        $this->assertFalse(models\Token::exists($token->token));
    }

    public function testPerformKeepsCurrentSession(): void
    {
        $this->freeze();
        $cleaner_job = new Cleaner();
        /** @var int */
        $days = $this->fake('numberBetween', 1, 9000);
        $expired_at = \Minz\Time::fromNow($days, 'days');
        $token = TokenFactory::create([
            'expired_at' => $expired_at,
        ]);
        $session = SessionFactory::create([
            'token' => $token->token,
        ]);

        $cleaner_job->perform();

        $this->assertTrue(models\Session::exists($session->id));
        $this->assertTrue(models\Token::exists($token->token));
    }

    public function testPerformDeletesExpiredAltchaUsedChallenges(): void
    {
        $this->freeze();
        $cleaner_job = new Cleaner();
        /** @var string */
        $signature = $this->fake('sha256');
        models\AltchaUsedChallenge::markAsUsed($signature, \Minz\Time::ago(1, 'minute'));

        $cleaner_job->perform();

        $this->assertFalse(models\AltchaUsedChallenge::exists($signature));
    }

    public function testPerformKeepsNotExpiredAltchaUsedChallenges(): void
    {
        $this->freeze();
        $cleaner_job = new Cleaner();
        /** @var string */
        $signature = $this->fake('sha256');
        models\AltchaUsedChallenge::markAsUsed($signature, \Minz\Time::fromNow(5, 'minutes'));

        $cleaner_job->perform();

        $this->assertTrue(models\AltchaUsedChallenge::exists($signature));
    }

    public function testPerformDeletesOldFailedLogins(): void
    {
        $user = UserFactory::create();
        $this->freeze(\Minz\Time::ago(25, 'hours'));
        $old_failed_login = new models\FailedLogin($user);
        $old_failed_login->save();
        $this->unfreeze();
        $failed_login = new models\FailedLogin($user);
        $failed_login->save();
        $cleaner_job = new Cleaner();

        $cleaner_job->perform();

        $this->assertFalse(models\FailedLogin::exists($old_failed_login->id));
        $this->assertTrue(models\FailedLogin::exists($failed_login->id));
    }

    public function testPerformDeletesOldNotValidatedUsers(): void
    {
        /** @var \DateTimeImmutable */
        $now = $this->fake('dateTime');
        $this->freeze($now);
        $cleaner_job = new Cleaner();
        /** @var int */
        $months = $this->fake('numberBetween', 2, 12);
        $created_at = \Minz\Time::ago($months, 'months');
        $user = UserFactory::create([
            'created_at' => $created_at,
            'validated_at' => null,
        ]);

        $cleaner_job->perform();

        $this->assertFalse(models\User::exists($user->id));
    }

    public function testPerformRecordsTheRemovalOfOldNotValidatedUsersFromTheirOrganisations(): void
    {
        $this->freeze();
        $cleaner_job = new Cleaner();
        $user = UserFactory::create([
            'created_at' => \Minz\Time::ago(2, 'months'),
            'validated_at' => null,
            'username' => 'Alix Hambourg',
        ]);
        $organisation = OrganisationFactory::create();
        $organisation->addMember($user, 'member', 'support');

        $cleaner_job->perform();

        $this->assertFalse(models\User::exists($user->id));
        $event = models\OrganisationEvent::requireBy([
            'organisation_id' => $organisation->id,
            'type' => 'member_removed',
        ]);
        $this->assertSame(['via' => 'account_deletion'], $event->metadata);
        $this->assertSame('system', $event->actor_type);
        $this->assertSame('Alix Hambourg', $event->target_label);
        $this->assertNotNull($event->target_erase_at);
    }

    public function testPerformKeepsOldValidatedUsers(): void
    {
        /** @var \DateTimeImmutable */
        $now = $this->fake('dateTime');
        $this->freeze($now);
        $cleaner_job = new Cleaner();
        /** @var int */
        $months = $this->fake('numberBetween', 2, 12);
        $created_at = \Minz\Time::ago($months, 'months');
        $user = UserFactory::create([
            'created_at' => $created_at,
            'validated_at' => \Minz\Time::now(),
        ]);

        $cleaner_job->perform();

        $this->assertTrue(models\User::exists($user->id));
    }

    public function testPerformKeepsRecentNotValidatedUsers(): void
    {
        /** @var \DateTimeImmutable */
        $now = $this->fake('dateTime');
        $this->freeze($now);
        $cleaner_job = new Cleaner();
        /** @var int */
        $months = $this->fake('numberBetween', 0, 1);
        $created_at = \Minz\Time::ago($months, 'months');
        $user = UserFactory::create([
            'created_at' => $created_at,
            'validated_at' => null,
        ]);

        $cleaner_job->perform();

        $this->assertTrue(models\User::exists($user->id));
    }

    public function testPerformKeepsOldUsersWithAnInvalidatedEmail(): void
    {
        $this->freeze();
        $cleaner_job = new Cleaner();
        $user = UserFactory::create([
            'created_at' => \Minz\Time::ago(1, 'year'),
            'validated_at' => null,
            'email_invalidated_at' => \Minz\Time::ago(2, 'months'),
        ]);

        $cleaner_job->perform();

        $this->assertTrue(models\User::exists($user->id));
    }

    public function testPerformDeletesInactiveAndNotifiedUsers(): void
    {
        $this->freeze();
        $cleaner_job = new Cleaner();
        $inactivity_months = 12;
        $notified_months = 1;
        $user = UserFactory::create([
            'last_activity_at' => \Minz\Time::ago($inactivity_months, 'months'),
            'deletion_notified_at' => \Minz\Time::ago($notified_months, 'months'),
            'validated_at' => \Minz\Time::now(),
        ]);

        $cleaner_job->perform();

        $this->assertFalse(models\User::exists($user->id));
    }

    public function testPerformRecordsTheRemovalOfInactiveAndNotifiedUsersFromTheirOrganisations(): void
    {
        $this->freeze();
        $cleaner_job = new Cleaner();
        $user = UserFactory::create([
            'last_activity_at' => \Minz\Time::ago(12, 'months'),
            'deletion_notified_at' => \Minz\Time::ago(1, 'month'),
            'validated_at' => \Minz\Time::now(),
            'username' => 'Alix Hambourg',
        ]);
        $organisation = OrganisationFactory::create();
        $organisation->addMember($user, 'admin', 'support');

        $cleaner_job->perform();

        $this->assertFalse(models\User::exists($user->id));
        $event = models\OrganisationEvent::requireBy([
            'organisation_id' => $organisation->id,
            'type' => 'member_removed',
        ]);
        $this->assertSame(['via' => 'account_deletion'], $event->metadata);
        $this->assertSame('system', $event->actor_type);
        $this->assertSame('Alix Hambourg', $event->target_label);
        $this->assertNotNull($event->target_erase_at);
        $this->assertTrue(models\OrganisationEvent::existsBy([
            'organisation_id' => $organisation->id,
            'type' => 'organisation_without_admin',
        ]));
    }

    public function testPerformDeletesInactiveAndNotifiedUsersWithOverdueSubscription(): void
    {
        \App\Configuration::$application['subscriptions_enabled'] = true;
        $this->freeze();
        $cleaner_job = new Cleaner();
        $inactivity_months = 12;
        $notified_months = 1;
        $subscription_expired_at = \Minz\Time::ago(1, 'month');
        $user = UserFactory::create([
            'last_activity_at' => \Minz\Time::ago($inactivity_months, 'months'),
            'deletion_notified_at' => \Minz\Time::ago($notified_months, 'months'),
            'validated_at' => \Minz\Time::now(),
            'subscription_expired_at' => $subscription_expired_at,
        ]);

        $cleaner_job->perform();

        $this->assertFalse(models\User::exists($user->id));
    }

    public function testPerformKeepsInactiveAndNotifiedUsersWithActiveSubscription(): void
    {
        \App\Configuration::$application['subscriptions_enabled'] = true;
        $this->freeze();
        $cleaner_job = new Cleaner();
        $inactivity_months = 12;
        $notified_months = 1;
        $subscription_expired_at = \Minz\Time::fromNow(1, 'month');
        $user = UserFactory::create([
            'last_activity_at' => \Minz\Time::ago($inactivity_months, 'months'),
            'deletion_notified_at' => \Minz\Time::ago($notified_months, 'months'),
            'validated_at' => \Minz\Time::now(),
            'subscription_expired_at' => $subscription_expired_at,
        ]);

        $cleaner_job->perform();

        $this->assertTrue(models\User::exists($user->id));
    }

    public function testPerformKeepsInactiveAndNotifiedUsersWithExemptedSubscription(): void
    {
        \App\Configuration::$application['subscriptions_enabled'] = true;
        $this->freeze();
        $cleaner_job = new Cleaner();
        $inactivity_months = 12;
        $notified_months = 1;
        $subscription_expired_at = new \DateTimeImmutable('1970-01-01');
        $user = UserFactory::create([
            'last_activity_at' => \Minz\Time::ago($inactivity_months, 'months'),
            'deletion_notified_at' => \Minz\Time::ago($notified_months, 'months'),
            'validated_at' => \Minz\Time::now(),
            'subscription_expired_at' => $subscription_expired_at,
        ]);

        $cleaner_job->perform();

        $this->assertTrue(models\User::exists($user->id));
    }

    public function testPerformKeepsInactiveButNotNotifiedUsers(): void
    {
        $this->freeze();
        $cleaner_job = new Cleaner();
        $inactivity_months = 12;
        $user = UserFactory::create([
            'last_activity_at' => \Minz\Time::ago($inactivity_months, 'months'),
            'deletion_notified_at' => null,
            'validated_at' => \Minz\Time::now(),
        ]);

        $cleaner_job->perform();

        $this->assertTrue(models\User::exists($user->id));
    }

    public function testPerformKeepsRecentNotifiedUser(): void
    {
        $this->freeze();
        $cleaner_job = new Cleaner();
        $inactivity_months = 12;
        $notified_months = 0;
        $user = UserFactory::create([
            'last_activity_at' => \Minz\Time::ago($inactivity_months, 'months'),
            'deletion_notified_at' => \Minz\Time::ago($notified_months, 'months'),
            'validated_at' => \Minz\Time::now(),
        ]);

        $cleaner_job->perform();

        $this->assertTrue(models\User::exists($user->id));
    }

    public function testPerformKeepsRecentInactiveButNotifiedUsers(): void
    {
        $this->freeze();
        $cleaner_job = new Cleaner();
        $inactivity_months = 11;
        $notified_months = 1;
        $user = UserFactory::create([
            'last_activity_at' => \Minz\Time::ago($inactivity_months, 'months'),
            'deletion_notified_at' => \Minz\Time::ago($notified_months, 'months'),
            'validated_at' => \Minz\Time::now(),
        ]);

        $cleaner_job->perform();

        $this->assertTrue(models\User::exists($user->id));
    }

    public function testPerformKeepsActiveUsers(): void
    {
        $this->freeze();
        $cleaner_job = new Cleaner();
        $inactivity_months = 0;
        $user = UserFactory::create([
            'last_activity_at' => \Minz\Time::ago($inactivity_months, 'months'),
            'deletion_notified_at' => null,
        ]);

        $cleaner_job->perform();

        $this->assertTrue(models\User::exists($user->id));
    }

    public function testPerformDeletesOrganisationsLeftWithoutMember(): void
    {
        $this->freeze();
        $cleaner_job = new Cleaner();
        $user = UserFactory::create([
            'last_activity_at' => \Minz\Time::ago(12, 'months'),
            'deletion_notified_at' => \Minz\Time::ago(1, 'month'),
            'validated_at' => \Minz\Time::now(),
        ]);
        $organisation = OrganisationFactory::create();
        $organisation->addMember($user, 'admin', 'support');

        $cleaner_job->perform();

        $this->assertFalse(models\User::exists($user->id));
        $this->assertFalse(models\Organisation::exists($organisation->id));
    }

    public function testPerformRecordsTheDeletionOfOrganisationsLeftWithoutMember(): void
    {
        $this->freeze();
        $cleaner_job = new Cleaner();
        $organisation = OrganisationFactory::create([
            'name' => 'Flus Corp',
        ]);

        $cleaner_job->perform();

        $this->assertFalse(models\Organisation::exists($organisation->id));
        $event = models\OrganisationEvent::requireBy([
            'organisation_id' => $organisation->id,
            'type' => 'organisation_deleted',
        ]);
        $this->assertSame('Flus Corp', $event->organisation_name);
        $this->assertSame('system', $event->actor_type);
        $this->assertNull($event->actor_user_id);
    }

    public function testPerformErasesTheIdentitiesOfOrganisationEventsWhenDue(): void
    {
        $this->freeze();
        $cleaner_job = new Cleaner();
        $former_member = UserFactory::create([
            'validated_at' => \Minz\Time::now(),
            'last_activity_at' => \Minz\Time::now(),
        ]);
        $organisation = OrganisationFactory::create();
        $event = OrganisationEventFactory::record(
            $organisation,
            'member_removed',
            actor: $former_member,
            target: $former_member,
            values: [
                'metadata' => ['via' => 'self'],
                'actor_erase_at' => \Minz\Time::ago(1, 'day'),
                'target_erase_at' => \Minz\Time::ago(1, 'day'),
            ],
        );

        $cleaner_job->perform();

        $event = $event->reload();
        $this->assertSame('user', $event->actor_type);
        $this->assertNull($event->actor_user_id);
        $this->assertNull($event->actor_label);
        $this->assertNull($event->actor_erase_at);
        $this->assertSame('user', $event->target_type);
        $this->assertNull($event->target_user_id);
        $this->assertNull($event->target_label);
        $this->assertNull($event->target_erase_at);
    }

    public function testPerformErasesTheEmailsOfOrganisationEventsWhenDue(): void
    {
        $this->freeze();
        $cleaner_job = new Cleaner();
        $admin = UserFactory::create([
            'validated_at' => \Minz\Time::now(),
            'last_activity_at' => \Minz\Time::now(),
            'username' => 'Alix Hambourg',
        ]);
        $organisation = OrganisationFactory::create();
        $event = OrganisationEventFactory::record(
            $organisation,
            'invitation_sent',
            actor: $admin,
            target: 'charlie@example.org',
            values: [
                'target_erase_at' => \Minz\Time::ago(1, 'day'),
            ],
        );

        $cleaner_job->perform();

        $event = $event->reload();
        $this->assertSame('email', $event->target_type);
        $this->assertNull($event->target_label);
        $this->assertNull($event->target_erase_at);
        $this->assertSame($admin->id, $event->actor_user_id);
        $this->assertSame('Alix Hambourg', $event->actor_label);
    }

    public function testPerformKeepsTheIdentitiesOfOrganisationEventsWhenNotDue(): void
    {
        $this->freeze();
        $cleaner_job = new Cleaner();
        $former_member = UserFactory::create([
            'validated_at' => \Minz\Time::now(),
            'last_activity_at' => \Minz\Time::now(),
            'username' => 'Alix Hambourg',
        ]);
        $organisation = OrganisationFactory::create();
        $event = OrganisationEventFactory::record(
            $organisation,
            'member_removed',
            actor: $former_member,
            target: $former_member,
            values: [
                'metadata' => ['via' => 'self'],
                'actor_erase_at' => \Minz\Time::fromNow(1, 'day'),
                'target_erase_at' => \Minz\Time::fromNow(1, 'day'),
            ],
        );

        $cleaner_job->perform();

        $event = $event->reload();
        $this->assertSame($former_member->id, $event->actor_user_id);
        $this->assertSame('Alix Hambourg', $event->actor_label);
        $this->assertNotNull($event->actor_erase_at);
        $this->assertSame($former_member->id, $event->target_user_id);
        $this->assertSame('Alix Hambourg', $event->target_label);
        $this->assertNotNull($event->target_erase_at);
    }

    public function testPerformDeletesOrganisationEventsOlderThanOneYear(): void
    {
        $this->freeze();
        $cleaner_job = new Cleaner();
        $organisation = OrganisationFactory::create();
        $event = OrganisationEventFactory::record(
            $organisation,
            'logo_changed',
            actor: 'support',
            values: [
                'created_at' => \Minz\Time::ago(1, 'year')->modify('-1 day'),
            ],
        );

        $cleaner_job->perform();

        $this->assertFalse(models\OrganisationEvent::exists($event->id));
    }

    public function testPerformKeepsOrganisationEventsOfTheLastYear(): void
    {
        $this->freeze();
        $cleaner_job = new Cleaner();
        $organisation = OrganisationFactory::create();
        $event = OrganisationEventFactory::record(
            $organisation,
            'logo_changed',
            actor: 'support',
            values: [
                'created_at' => \Minz\Time::ago(1, 'year')->modify('+1 day'),
            ],
        );

        $cleaner_job->perform();

        $this->assertTrue(models\OrganisationEvent::exists($event->id));
    }

    public function testPerformDeletesTheEventsOfOrganisationsDeletedMoreThanOneWeekAgo(): void
    {
        $this->freeze();
        $cleaner_job = new Cleaner();
        $organisation = OrganisationFactory::create();
        $event = OrganisationEventFactory::record(
            $organisation,
            'logo_changed',
            actor: 'support',
            values: [
                'created_at' => \Minz\Time::ago(1, 'month'),
            ],
        );
        $deletion_event = OrganisationEventFactory::record(
            $organisation,
            'organisation_deleted',
            actor: 'system',
            values: [
                'created_at' => \Minz\Time::ago(8, 'days'),
            ],
        );
        models\Organisation::delete($organisation->id);

        $cleaner_job->perform();

        $this->assertFalse(models\OrganisationEvent::exists($event->id));
        $this->assertFalse(models\OrganisationEvent::exists($deletion_event->id));
    }

    public function testPerformKeepsTheEventsOfOrganisationsDeletedLessThanOneWeekAgo(): void
    {
        $this->freeze();
        $cleaner_job = new Cleaner();
        $organisation = OrganisationFactory::create();
        $event = OrganisationEventFactory::record(
            $organisation,
            'logo_changed',
            actor: 'support',
            values: [
                'created_at' => \Minz\Time::ago(1, 'month'),
            ],
        );
        $deletion_event = OrganisationEventFactory::record(
            $organisation,
            'organisation_deleted',
            actor: 'system',
            values: [
                'created_at' => \Minz\Time::ago(6, 'days'),
            ],
        );
        models\Organisation::delete($organisation->id);

        $cleaner_job->perform();

        $this->assertTrue(models\OrganisationEvent::exists($event->id));
        $this->assertTrue(models\OrganisationEvent::exists($deletion_event->id));
    }

    public function testPerformKeepsOrganisationsLeftWithoutAdminButWithMembers(): void
    {
        $this->freeze();
        $cleaner_job = new Cleaner();
        $inactive_user = UserFactory::create([
            'last_activity_at' => \Minz\Time::ago(12, 'months'),
            'deletion_notified_at' => \Minz\Time::ago(1, 'month'),
            'validated_at' => \Minz\Time::now(),
        ]);
        $active_user = UserFactory::create([
            'last_activity_at' => \Minz\Time::now(),
            'deletion_notified_at' => null,
            'validated_at' => \Minz\Time::now(),
        ]);
        $organisation = OrganisationFactory::create();
        $organisation->addMember($inactive_user, 'admin', 'support');
        $organisation->addMember($active_user, 'member', 'support');

        $cleaner_job->perform();

        $this->assertFalse(models\User::exists($inactive_user->id));
        $organisation = models\Organisation::find($organisation->id);
        $this->assertNotNull($organisation);
        $this->assertTrue($organisation->isWithoutAdmin());
        $this->assertTrue($organisation->hasMember($active_user));
    }

    public function testPerformDeletesOldEnoughUnfollowedFeeds(): void
    {
        /** @var \DateTimeImmutable */
        $now = $this->fake('dateTime');
        $this->freeze($now);
        $cleaner_job = new Cleaner();
        /** @var int */
        $days = $this->fake('numberBetween', 8, 100);
        $created_at = \Minz\Time::ago($days, 'days');
        $feed = FeedFactory::create([
            'created_at' => $created_at,
        ]);

        $cleaner_job->perform();

        $this->assertFalse(models\Feed::exists($feed->id));
    }

    public function testPerformKeepsOldEnoughFollowedFeeds(): void
    {
        /** @var \DateTimeImmutable */
        $now = $this->fake('dateTime');
        $this->freeze($now);
        $cleaner_job = new Cleaner();
        $user = UserFactory::create();
        /** @var int */
        $days = $this->fake('numberBetween', 8, 100);
        $created_at = \Minz\Time::ago($days, 'days');
        $feed = FeedFactory::create([
            'created_at' => $created_at,
        ]);
        $user->follow($feed);

        $cleaner_job->perform();

        $this->assertTrue(models\Feed::exists($feed->id));
    }

    public function testPerformKeepsRecentUnfollowedFeeds(): void
    {
        /** @var \DateTimeImmutable */
        $now = $this->fake('dateTime');
        $this->freeze($now);
        $cleaner_job = new Cleaner();
        /** @var int */
        $days = $this->fake('numberBetween', 0, 7);
        $created_at = \Minz\Time::ago($days, 'days');
        $feed = FeedFactory::create([
            'created_at' => $created_at,
        ]);

        $cleaner_job->perform();

        $this->assertTrue(models\Feed::exists($feed->id));
    }

    public function testPerformDeletesOldEnoughNotStoredLinks(): void
    {
        /** @var \DateTimeImmutable */
        $now = $this->fake('dateTime');
        $this->freeze($now);
        $cleaner_job = new Cleaner();
        /** @var int */
        $days = $this->fake('numberBetween', 8, 100);
        $created_at = \Minz\Time::ago($days, 'days');
        $link = FeedLinkFactory::create([
            'created_at' => $created_at,
        ]);

        $cleaner_job->perform();

        $this->assertFalse(models\Link::exists($link->id));
    }

    public function testPerformKeepsOldEnoughLinksAttachedToFeeds(): void
    {
        /** @var \DateTimeImmutable */
        $now = $this->fake('dateTime');
        $this->freeze($now);
        $cleaner_job = new Cleaner();
        /** @var int */
        $days = $this->fake('numberBetween', 8, 100);
        $created_at = \Minz\Time::ago($days, 'days');
        $link = FeedLinkFactory::create([
            'created_at' => $created_at,
        ]);
        $feed = FeedFactory::create();
        $feed->addLinks([$link], by: null);
        // Follow the feed, otherwise the cleaner may delete it.
        $user = UserFactory::create();
        $user->follow($feed);

        $cleaner_job->perform();

        $this->assertTrue(models\Link::exists($link->id));
    }

    public function testPerformKeepsRecentNotStoredLinks(): void
    {
        /** @var \DateTimeImmutable */
        $now = $this->fake('dateTime');
        $this->freeze($now);
        $cleaner_job = new Cleaner();
        /** @var int */
        $days = $this->fake('numberBetween', 0, 7);
        $created_at = \Minz\Time::ago($days, 'days');
        $link = FeedLinkFactory::create([
            'created_at' => $created_at,
        ]);

        $cleaner_job->perform();

        $this->assertTrue(models\Link::exists($link->id));
    }

    public function testPerformKeepsOldEnoughNotStoredLinksIfOwnedByUser(): void
    {
        /** @var \DateTimeImmutable */
        $now = $this->fake('dateTime');
        $this->freeze($now);
        $cleaner_job = new Cleaner();
        $user = UserFactory::create();
        /** @var int */
        $days = $this->fake('numberBetween', 8, 100);
        $created_at = \Minz\Time::ago($days, 'days');
        $link = LinkFactory::create([
            'created_at' => $created_at,
            'owner_id' => $user->owner()->id,
        ]);

        $cleaner_job->perform();

        $this->assertTrue(models\Link::exists($link->id));
    }

    public function testPerformDeletesFeedsLinksInExcess(): void
    {
        \App\Configuration::$application['feeds_links_keep_maximum'] = 1;
        /** @var \DateTimeImmutable */
        $now = $this->fake('dateTime');
        $this->freeze($now);
        $cleaner_job = new Cleaner();
        $published_at_1 = \Minz\Time::ago(1, 'months');
        $published_at_2 = \Minz\Time::ago(2, 'months');
        $link_1 = FeedLinkFactory::create();
        $link_2 = FeedLinkFactory::create();
        $feed = FeedFactory::create();
        $feed->addLinks([$link_1], by: null, at: $published_at_1);
        $feed->addLinks([$link_2], by: null, at: $published_at_2);
        // follow the feed, otherwise the cleaner may delete it
        UserFactory::create()->follow($feed);

        $cleaner_job->perform();

        \App\Configuration::$application['feeds_links_keep_maximum'] = 0;

        $this->assertTrue(models\Link::exists($link_1->id));
        $this->assertFalse(models\Link::exists($link_2->id));
    }

    public function testPerformDeletesOldEnoughFeedsLinks(): void
    {
        \App\Configuration::$application['feeds_links_keep_period'] = 6;
        /** @var \DateTimeImmutable */
        $now = $this->fake('dateTime');
        $this->freeze($now);
        $cleaner_job = new Cleaner();
        /** @var int */
        $months = $this->fake('numberBetween', 7, 100);
        $published_at = \Minz\Time::ago($months, 'months');
        $link = FeedLinkFactory::create();
        $feed = FeedFactory::create();
        $feed->addLinks([$link], by: null, at: $published_at);
        // follow the feed, otherwise the cleaner may delete it
        UserFactory::create()->follow($feed);

        $cleaner_job->perform();

        \App\Configuration::$application['feeds_links_keep_period'] = 0;

        $this->assertFalse(models\Link::exists($link->id));
    }

    public function testPerformKeepsAllFeedsLinksIfMaximumIsZero(): void
    {
        \App\Configuration::$application['feeds_links_keep_maximum'] = 0;
        /** @var \DateTimeImmutable */
        $now = $this->fake('dateTime');
        $this->freeze($now);
        $cleaner_job = new Cleaner();
        $published_at_1 = \Minz\Time::ago(1, 'months');
        $published_at_2 = \Minz\Time::ago(2, 'months');
        $link_1 = FeedLinkFactory::create();
        $link_2 = FeedLinkFactory::create();
        $feed = FeedFactory::create();
        $feed->addLinks([$link_1], by: null, at: $published_at_1);
        $feed->addLinks([$link_2], by: null, at: $published_at_2);
        // follow the feed, otherwise the cleaner may delete it
        UserFactory::create()->follow($feed);

        $cleaner_job->perform();

        $this->assertTrue(models\Link::exists($link_1->id));
        $this->assertTrue(models\Link::exists($link_2->id));
    }

    public function testPerformKeepsRecentFeedsLinks(): void
    {
        \App\Configuration::$application['feeds_links_keep_period'] = 6;
        /** @var \DateTimeImmutable */
        $now = $this->fake('dateTime');
        $this->freeze($now);
        $cleaner_job = new Cleaner();
        /** @var int */
        $months = $this->fake('numberBetween', 0, 6);
        $published_at = \Minz\Time::ago($months, 'months');
        $link = FeedLinkFactory::create();
        $feed = FeedFactory::create();
        $feed->addLinks([$link], by: null, at: $published_at);
        // follow the feed, otherwise the cleaner may delete it
        UserFactory::create()->follow($feed);

        $cleaner_job->perform();

        \App\Configuration::$application['feeds_links_keep_period'] = 0;

        $this->assertTrue(models\Link::exists($link->id));
    }

    public function testPerformKeepsOldEnoughFeedsLinksInMinimumLimit(): void
    {
        \App\Configuration::$application['feeds_links_keep_period'] = 6;
        \App\Configuration::$application['feeds_links_keep_minimum'] = 1;
        /** @var \DateTimeImmutable */
        $now = $this->fake('dateTime');
        $this->freeze($now);
        $cleaner_job = new Cleaner();
        /** @var int */
        $months = $this->fake('numberBetween', 7, 100);
        $published_at_old = \Minz\Time::ago($months, 'months');
        $published_at_older = \Minz\Time::ago($months + 1, 'months');
        $link_1 = FeedLinkFactory::create();
        $link_2 = FeedLinkFactory::create();
        $link_3 = FeedLinkFactory::create();
        $feed_1 = FeedFactory::create();
        $feed_2 = FeedFactory::create();
        $feed_1->addLinks([$link_1], by: null, at: $published_at_older);
        $feed_1->addLinks([$link_2], by: null, at: $published_at_old);
        // Attach the last link to another collection to check that the
        // deletion is done per feed and not globally.
        $feed_2->addLinks([$link_3], by: null, at: $published_at_older);
        // follow the feeds, otherwise the cleaner may delete them
        $follower = UserFactory::create();
        $follower->follow($feed_1);
        $follower->follow($feed_2);

        $cleaner_job->perform();

        \App\Configuration::$application['feeds_links_keep_period'] = 0;
        \App\Configuration::$application['feeds_links_keep_minimum'] = 0;

        $this->assertSame(2, models\Link::count());
        $this->assertFalse(models\Link::exists($link_1->id));
        $this->assertTrue(models\Link::exists($link_2->id));
        $this->assertTrue(models\Link::exists($link_3->id));
    }

    public function testPerformDeletesOldPendingMastodonStatuses(): void
    {
        $this->freeze();
        $cleaner_job = new Cleaner();
        $link = LinkFactory::create();
        $mastodon_account = MastodonAccountFactory::create();
        $mastodon_status = $mastodon_account->buildMastodonStatus($link);
        /** @var int */
        $days = $this->fake('numberBetween', 8, 9000);
        $mastodon_status->created_at = \Minz\Time::ago($days, 'days');
        $mastodon_status->save();

        $cleaner_job->perform();

        $this->assertFalse(models\MastodonStatus::exists($mastodon_status->id));
    }

    public function testPerformKeepsRecentPendingMastodonStatuses(): void
    {
        $this->freeze();
        $cleaner_job = new Cleaner();
        $link = LinkFactory::create();
        $mastodon_account = MastodonAccountFactory::create();
        $mastodon_status = $mastodon_account->buildMastodonStatus($link);
        /** @var int */
        $days = $this->fake('numberBetween', 0, 7);
        $mastodon_status->created_at = \Minz\Time::ago($days, 'days');
        $mastodon_status->save();

        $cleaner_job->perform();

        $this->assertTrue(models\MastodonStatus::exists($mastodon_status->id));
    }

    public function testPerformKeepsOldPostedMastodonStatuses(): void
    {
        $this->freeze();
        $cleaner_job = new Cleaner();
        $link = LinkFactory::create();
        $mastodon_account = MastodonAccountFactory::create();
        $mastodon_status = $mastodon_account->buildMastodonStatus($link);
        /** @var int */
        $days = $this->fake('numberBetween', 8, 9000);
        $mastodon_status->created_at = \Minz\Time::ago($days, 'days');
        $mastodon_status->posted_at = \Minz\Time::ago($days, 'days');
        $mastodon_status->save();

        $cleaner_job->perform();

        $this->assertTrue(models\MastodonStatus::exists($mastodon_status->id));
    }

    public function testPerformDeletesDataIfDemoIsEnabled(): void
    {
        $this->freeze();
        \App\Configuration::$application['demo'] = true;
        $cleaner_job = new Cleaner();
        /** @var int */
        $days = $this->fake('numberBetween', 1, 9000);
        $expired_at = \Minz\Time::fromNow($days, 'days');
        $token = TokenFactory::create([
            'expired_at' => $expired_at,
        ]);
        $user = UserFactory::create([
            'validation_token' => $token->token,
        ]);
        $collection = CollectionFactory::create([
            'owner_id' => $user->owner()->id,
        ]);
        LinkFactory::create([
            'owner_id' => $user->owner()->id,
        ]);
        $organisation = OrganisationFactory::create();
        $organisation->addMember($user, 'admin', 'support');

        $cleaner_job->perform();

        \App\Configuration::$application['demo'] = false;

        $this->assertSame(1, models\User::count()); // count the demo user
        $this->assertGreaterThan(0, models\LinkList::count());
        $this->assertSame(0, models\Token::count());
        $this->assertSame(0, models\Link::count());
        $this->assertSame(0, models\OrganisationEvent::count());
        $demo_user = models\User::take();
        $this->assertNotNull($demo_user);
        $this->assertNotSame($user->id, $demo_user->id);
        $this->assertSame(models\User::DEMO_EMAIL, $demo_user->email);
        $this->assertTrue($demo_user->verifyPassword(models\User::DEMO_PASSWORD));
        $this->assertFalse(models\Collection::exists($collection->id));
        $this->assertSame(0, models\Organisation::count());
        $journal = models\Journal::findBy([
            'user_id' => $demo_user->id,
        ]);
        $this->assertNotNull($journal);
    }

    public function testPerformKeepsDataIfDemoIsDisabled(): void
    {
        $this->freeze();
        \App\Configuration::$application['demo'] = false;
        $cleaner_job = new Cleaner();
        /** @var int */
        $days = $this->fake('numberBetween', 1, 9000);
        $expired_at = \Minz\Time::fromNow($days, 'days');
        $token = TokenFactory::create([
            'expired_at' => $expired_at,
        ]);
        $user = UserFactory::create([
            'validation_token' => $token->token,
        ]);
        $collection = CollectionFactory::create([
            'owner_id' => $user->owner()->id,
        ]);
        $link = LinkFactory::create([
            'owner_id' => $user->owner()->id,
        ]);

        $cleaner_job->perform();

        $this->assertSame(1, models\User::count());
        $this->assertSame(1, models\Collection::count());
        $this->assertSame(1, models\Token::count());
        $this->assertSame(1, models\Link::count());
        $this->assertTrue(models\User::exists($user->id));
        $this->assertTrue(models\Collection::exists($collection->id));
        $this->assertTrue(models\Link::exists($link->id));
        $this->assertTrue(models\Token::exists($token->token));
    }
}
