<?php

namespace App\controllers\my;

use App\auth;
use App\forms;
use App\images;
use App\models;
use App\utils;
use tests\factories\CollectionFactory;
use tests\factories\OrganisationFactory;
use tests\factories\UserFactory;

class AccountTest extends \PHPUnit\Framework\TestCase
{
    use \Minz\Tests\ApplicationHelper;
    use \Minz\Tests\CsrfHelper;
    use \Minz\Tests\InitializerHelper;
    use \Minz\Tests\ResponseAsserts;
    use \Minz\Tests\TimeHelper;
    use \tests\FakerHelper;
    use \tests\FilesystemHelper;
    use \tests\HttpHelper;
    use \tests\LoginHelper;

    #[\PHPUnit\Framework\Attributes\Before]
    public function initializeSubscriptionConfiguration(): void
    {
        \App\Configuration::$application['subscriptions_enabled'] = true;
    }

    #[\PHPUnit\Framework\Attributes\AfterClass]
    public static function resetSubscriptionConfiguration(): void
    {
        \App\Configuration::$application['subscriptions_enabled'] = false;
    }

    public function testShowRendersCorrectly(): void
    {
        /** @var string */
        $username = $this->fake('username');
        $this->login([
            'username' => $username,
        ]);

        $response = $this->appRun('GET', '/my/account');

        $this->assertResponseCode($response, 200);
        $this->assertResponseContains($response, $username);
        $this->assertResponseTemplateName($response, 'my/account/show.html.twig');
    }

    public function testShowRendersIfSubscriptionIsNotOverdue(): void
    {
        /** @var int */
        $weeks = $this->fake('randomDigitNotNull');
        $expired_at = \Minz\Time::fromNow($weeks, 'weeks');
        /** @var string */
        $account_id = $this->fake('regexify', '\w{32}');
        $this->login([
            'subscription_account_id' => $account_id,
            'subscription_expired_at' => $expired_at,
            'validated_at' => \Minz\Time::now(),
        ]);

        $response = $this->appRun('GET', '/my/account');

        $this->assertResponseCode($response, 200);
        $this->assertResponseContains($response, 'Your subscription will expire on');
    }

    public function testShowRendersIfSubscriptionIsOverdue(): void
    {
        /** @var int */
        $weeks = $this->fake('randomDigitNotNull');
        $expired_at = \Minz\Time::ago($weeks, 'weeks');
        /** @var string */
        $account_id = $this->fake('regexify', '\w{32}');
        $this->login([
            'subscription_account_id' => $account_id,
            'subscription_expired_at' => $expired_at,
            'validated_at' => \Minz\Time::now(),
        ]);
        $subscriptions_host = \App\Configuration::$application['subscriptions_host'];
        $subscription_api_url = "{$subscriptions_host}/api/account/expired-at?account_id={$account_id}";
        $this->mockHttpWithResponse($subscription_api_url, <<<TEXT
            HTTP/2 200
            Content-type: application/json

            {
                "expired_at": "{$expired_at->format(\Minz\Database\Column::DATETIME_FORMAT)}"
            }
            TEXT
        );

        $response = $this->appRun('GET', '/my/account');

        $this->assertResponseCode($response, 200);
        $this->assertResponseContains($response, 'Your subscription expired on');
    }

    public function testShowRendersIfSubscriptionIsExempted(): void
    {
        $expired_at = new \DateTimeImmutable('1970-01-01');
        /** @var string */
        $account_id = $this->fake('regexify', '\w{32}');
        $this->login([
            'subscription_account_id' => $account_id,
            'subscription_expired_at' => $expired_at,
            'validated_at' => \Minz\Time::now(),
        ]);

        $response = $this->appRun('GET', '/my/account');

        $this->assertResponseCode($response, 200);
        $this->assertResponseContains($response, 'You have a <strong>free subscription</strong>');
    }

    public function testShowRendersIfUserHasNoSubscriptionAccountId(): void
    {
        /** @var int */
        $weeks = $this->fake('randomDigitNotNull');
        $expired_at = \Minz\Time::fromNow($weeks, 'weeks');
        $this->login([
            'subscription_account_id' => null,
            'subscription_expired_at' => $expired_at,
            'validated_at' => \Minz\Time::now(),
        ]);

        $response = $this->appRun('GET', '/my/account');

        $this->assertResponseCode($response, 200);
        $this->assertResponseContains($response, 'Create your payment account');
    }

    public function testShowRendersIfUserIsNotValidated(): void
    {
        /** @var int */
        $weeks = $this->fake('randomDigitNotNull');
        $expired_at = \Minz\Time::fromNow($weeks, 'weeks');
        /** @var string */
        $account_id = $this->fake('regexify', '\w{32}');
        $this->login([
            'subscription_account_id' => $account_id,
            'subscription_expired_at' => $expired_at,
            'created_at' => \Minz\Time::now(),
            'validated_at' => null,
        ]);

        $response = $this->appRun('GET', '/my/account');

        $this->assertResponseCode($response, 200);
        $this->assertResponseContains($response, 'Validate your account');
    }

    public function testShowSyncsExpiredAtIfOverdue(): void
    {
        $subscriptions_host = \App\Configuration::$application['subscriptions_host'];
        /** @var int */
        $weeks = $this->fake('randomDigitNotNull');
        $old_expired_at = \Minz\Time::ago($weeks, 'weeks');
        /** @var \DateTimeImmutable */
        $new_expired_at = $this->fake('dateTime');
        /** @var string */
        $account_id = $this->fake('uuid');
        $subscription_api_url = "{$subscriptions_host}/api/account/expired-at?account_id={$account_id}";
        $this->mockHttpWithResponse($subscription_api_url, <<<TEXT
            HTTP/2 200
            Content-type: application/json

            {
                "expired_at": "{$new_expired_at->format(\Minz\Database\Column::DATETIME_FORMAT)}"
            }
            TEXT
        );
        $user = $this->login([
            'subscription_account_id' => $account_id,
            'subscription_expired_at' => $old_expired_at,
            'validated_at' => \Minz\Time::now(),
        ]);

        $this->appRun('GET', '/my/account');

        $user = $user->reload();
        $this->assertEquals($new_expired_at, $user->subscription_expired_at);
    }

    public function testShowRedirectsToLoginIfUserNotConnected(): void
    {
        $response = $this->appRun('GET', '/my/account');

        $this->assertResponseCode($response, 302, '/login?redirect_to=%2Fmy%2Faccount');
    }

    public function testDeletionRendersCorrectly(): void
    {
        $this->login();

        $response = $this->appRun('GET', '/my/account/deletion');

        $this->assertResponseCode($response, 200);
        $this->assertResponseTemplateName($response, 'my/account/deletion.html.twig');
    }

    public function testDeletionWarnsAboutTheOrganisationsDependingOnTheUser(): void
    {
        $user = $this->login();
        $other_user = UserFactory::create();
        $organisation_as_only_member = OrganisationFactory::create([
            'name' => 'Flus Corp',
        ]);
        $organisation_as_only_member->addMember($user, 'admin', 'support');
        $organisation_as_last_admin = OrganisationFactory::create([
            'name' => 'Acme Corp',
        ]);
        $organisation_as_last_admin->addMember($user, 'admin', 'support');
        $organisation_as_last_admin->addMember($other_user, 'member', 'support');
        $organisation_with_other_admin = OrganisationFactory::create([
            'name' => 'Example Org',
        ]);
        $organisation_with_other_admin->addMember($user, 'admin', 'support');
        $organisation_with_other_admin->addMember($other_user, 'admin', 'support');

        $response = $this->appRun('GET', '/my/account/deletion');

        $this->assertResponseCode($response, 200);
        $this->assertResponseContains($response, 'Flus Corp will soon be deleted with all its data');
        $this->assertResponseContains($response, 'Acme Corp will be left without admin');
        $this->assertResponseNotContains($response, 'Example Org');
    }

    public function testDeletionRedirectsToLoginIfUserNotConnected(): void
    {
        $response = $this->appRun('GET', '/my/account/deletion');

        $this->assertResponseCode($response, 302, '/login?redirect_to=%2Fmy%2Faccount%2Fdeletion');
    }

    public function testDeleteRedirectsToLoginAndDeletesTheUser(): void
    {
        /** @var string */
        $password = $this->fake('password');
        $user = $this->login([
            'password_hash' => models\User::passwordHash($password),
        ]);

        $response = $this->appRun('POST', '/my/account/deletion', [
            'csrf_token' => $this->csrfToken(forms\users\DeleteAccount::class),
            'password' => $password,
        ]);

        $this->assertResponseCode($response, 302, '/login');
        $success = utils\Notification::popSuccess();
        $this->assertSame('Your account and your data are now deleted.', $success);
        $this->assertFalse(models\User::exists($user->id));
        $this->assertNull(auth\CurrentUser::get());
    }

    public function testDeleteRecordsTheRemovalFromTheOrganisations(): void
    {
        $this->freeze();
        /** @var string */
        $password = $this->fake('password');
        $user = $this->login([
            'password_hash' => models\User::passwordHash($password),
            'username' => 'Alix Hambourg',
        ]);
        $organisation = OrganisationFactory::create();
        $organisation->addMember($user, 'admin', 'support');

        $response = $this->appRun('POST', '/my/account/deletion', [
            'csrf_token' => $this->csrfToken(forms\users\DeleteAccount::class),
            'password' => $password,
            'confirm_organisations' => true,
        ]);

        $this->assertResponseCode($response, 302, '/login');
        $this->assertFalse(models\User::exists($user->id));
        $event = models\OrganisationEvent::requireBy([
            'organisation_id' => $organisation->id,
            'type' => 'member_removed',
        ]);
        $this->assertSame(['via' => 'account_deletion'], $event->metadata);
        $this->assertSame('system', $event->actor_type);
        $this->assertSame('user', $event->target_type);
        $this->assertNull($event->target_user_id);
        $this->assertSame('Alix Hambourg', $event->target_label);
        $this->assertNotNull($event->target_erase_at);
        $this->assertSame(
            \Minz\Time::fromNow(1, 'month')->getTimestamp(),
            $event->target_erase_at->getTimestamp(),
        );
    }

    public function testDeleteRemovesTheAvatar(): void
    {
        $image_filepath = \App\Configuration::$app_path . '/public/static/og-card.png';
        $avatar_filename = hash_file('sha256', $image_filepath) . '.webp';
        $avatar_filepath = images\Storage::filepath('avatars', $avatar_filename);
        @mkdir(dirname($avatar_filepath), 0755, true);
        copy($image_filepath, $avatar_filepath);
        /** @var string */
        $password = $this->fake('password');
        $this->login([
            'password_hash' => models\User::passwordHash($password),
            'avatar_filename' => $avatar_filename,
        ]);

        $response = $this->appRun('POST', '/my/account/deletion', [
            'csrf_token' => $this->csrfToken(forms\users\DeleteAccount::class),
            'password' => $password,
        ]);

        $this->assertResponseCode($response, 302, '/login');
        $this->assertFalse(file_exists($avatar_filepath));
    }

    public function testDeleteRedirectsToLoginIfUserIsNotConnected(): void
    {
        $response = $this->appRun('POST', '/my/account/deletion', [
            'csrf_token' => $this->csrfToken(forms\users\DeleteAccount::class),
            'password' => $this->fake('password'),
        ]);

        $this->assertResponseCode($response, 302, '/login?redirect_to=%2Fmy%2Faccount%2Fdeletion');
    }

    public function testDeleteDeletesSessionsAssociatedToTheUser(): void
    {
        /** @var string */
        $password = $this->fake('password');
        $this->login([
            'password_hash' => models\User::passwordHash($password),
        ]);

        $this->assertSame(1, models\Session::count());

        $this->appRun('POST', '/my/account/deletion', [
            'csrf_token' => $this->csrfToken(forms\users\DeleteAccount::class),
            'password' => $password,
        ]);

        $this->assertSame(0, models\Session::count());
    }

    public function testDeleteFailsIfPasswordIsIncorrect(): void
    {
        /** @var string */
        $password = $this->fake('password');
        $user = $this->login([
            'password_hash' => models\User::passwordHash($password),
        ]);

        $response = $this->appRun('POST', '/my/account/deletion', [
            'csrf_token' => $this->csrfToken(forms\users\DeleteAccount::class),
            'password' => 'not the password',
        ]);

        $this->assertResponseCode($response, 400);
        $this->assertResponseContains($response, 'The password is incorrect.');
        $this->assertTrue(models\User::exists($user->id));
    }

    public function testDeleteFailsIfCsrfIsInvalid(): void
    {
        /** @var string */
        $password = $this->fake('password');
        $user = $this->login([
            'password_hash' => models\User::passwordHash($password),
        ]);

        $response = $this->appRun('POST', '/my/account/deletion', [
            'csrf_token' => 'not the token',
            'password' => $password,
        ]);

        $this->assertResponseCode($response, 400);
        $this->assertResponseContains($response, 'A security verification failed');
        $this->assertTrue(models\User::exists($user->id));
    }

    public function testDeleteFailsIfTheOrganisationsAreNotConfirmed(): void
    {
        /** @var string */
        $password = $this->fake('password');
        $user = $this->login([
            'password_hash' => models\User::passwordHash($password),
        ]);
        $organisation = OrganisationFactory::create();
        $organisation->addMember($user, 'admin', 'support');

        $response = $this->appRun('POST', '/my/account/deletion', [
            'csrf_token' => $this->csrfToken(forms\users\DeleteAccount::class),
            'password' => $password,
            'confirm_organisations' => false,
        ]);

        $this->assertResponseCode($response, 400);
        $this->assertResponseContains($response, 'You must confirm what will happen to your organisations.');
        $this->assertTrue(models\User::exists($user->id));
    }

    public function testDeleteFailsIfTryingToDeleteDemoAccount(): void
    {
        \App\Configuration::$application['demo'] = true;

        /** @var string */
        $password = $this->fake('password');
        $user = $this->login([
            'email' => models\User::DEMO_EMAIL,
            'password_hash' => models\User::passwordHash($password),
        ]);

        $response = $this->appRun('POST', '/my/account/deletion', [
            'csrf_token' => $this->csrfToken(forms\users\DeleteAccount::class),
            'password' => $password,
        ]);

        \App\Configuration::$application['demo'] = false;
        $this->assertResponseCode($response, 400);
        $this->assertResponseContains($response, 'Sorry but you cannot do that in the demo 😉');
        $this->assertTrue(models\User::exists($user->id));
    }
}
