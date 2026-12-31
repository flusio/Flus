<?php

namespace App\jobs\scheduled;

use App\http;
use App\models;
use App\services;

/**
 * Job to clean the system.
 *
 * @author  Marien Fressinaud <dev@marienfressinaud.fr>
 * @license http://www.gnu.org/licenses/agpl-3.0.en.html AGPL
 */
class Cleaner extends \Minz\Job
{
    /**
     * Install the job in database.
     */
    public static function install(): void
    {
        $cleaner_job = new self();

        if (!\Minz\Job::existsBy(['name' => $cleaner_job->name])) {
            $perform_at = \Minz\Time::relative('tomorrow 1:00');
            $cleaner_job->performLater($perform_at);
        }
    }

    public function __construct()
    {
        parent::__construct();
        $this->frequency = '+1 day';
    }

    public function perform(): void
    {
        $http_cache = new http\Cache();
        $http_cache->clearExpiredItems();

        http\FetchLog::deleteOlderThan(\Minz\Time::ago(3, 'days'));
        http\FetchError::deleteOlderThan(\Minz\Time::ago(7, 'days'));
        models\Token::deleteExpired();
        models\Session::deleteExpired();
        models\AltchaUsedChallenge::deleteExpired();
        models\SentEmail::deleteOlderThan(\Minz\Time::ago(1, 'day'));
        models\FailedLogin::deleteOlderThan(\Minz\Time::ago(1, 'day'));

        // The users to delete who are members of an organisation are deleted
        // one by one, so that their removal from it is recorded in the
        // administration logs. The others are deleted at once.
        $not_validated_since = \Minz\Time::ago(1, 'month');

        $users = models\User::listOrganisationMembersNotValidatedOlderThan($not_validated_since);
        foreach ($users as $user) {
            $user->remove();
        }

        models\User::deleteNotValidatedOlderThan($not_validated_since);

        $inactive_since = \Minz\Time::ago(12, 'months');
        $notified_since = \Minz\Time::ago(1, 'month');
        $except_subscribed = \App\Configuration::areSubscriptionsEnabled();

        $users = models\User::listOrganisationMembersInactiveAndNotified(
            $inactive_since,
            $notified_since,
            $except_subscribed,
        );
        foreach ($users as $user) {
            $user->remove();
        }

        models\User::deleteInactiveAndNotified(
            $inactive_since,
            $notified_since,
            $except_subscribed,
        );

        // Must be done after the deletion of the users, as it can leave
        // organisations without members.
        $organisations = models\Organisation::listWithoutMember();
        foreach ($organisations as $organisation) {
            $organisation->remove('system');
        }

        models\OrganisationEvent::eraseExpiredIdentities();
        models\OrganisationEvent::deleteExpired();
        models\OrganisationEvent::deleteOfDeletedOrganisations();

        models\Feed::deleteUnfollowedOlderThan(\Minz\Time::ago(7, 'days'));

        models\Link::deleteDetachedOlderThan(\Minz\Time::ago(7, 'days'));

        models\MastodonStatus::deletePendingOlderThan(\Minz\Time::ago(7, 'days'));

        $feeds_links_keep_period = \App\Configuration::$application['feeds_links_keep_period'];
        $feeds_links_keep_minimum = \App\Configuration::$application['feeds_links_keep_minimum'];
        $feeds_links_keep_maximum = \App\Configuration::$application['feeds_links_keep_maximum'];
        models\Link::deleteFromFeeds(
            $feeds_links_keep_period,
            $feeds_links_keep_minimum,
            $feeds_links_keep_maximum,
        );

        if (\App\Configuration::$application['demo']) {
            // With these three delete, most of the other tables are deleted in cascade.
            models\Token::deleteAll();
            models\User::deleteAll();
            models\Organisation::deleteAll();

            // The events have no foreign key, so they are not deleted in cascade.
            models\OrganisationEvent::deleteAll();

            // Initialize a default user
            $user = models\User::demoUser();
            $user->save();
            services\UserService::initializeData($user);
        }
    }
}
