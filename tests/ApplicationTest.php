<?php

namespace App;

use tests\factories\OrganisationFactory;
use tests\factories\SessionFactory;
use tests\factories\TokenFactory;
use tests\factories\UserFactory;

class ApplicationTest extends \PHPUnit\Framework\TestCase
{
    use \Minz\Tests\InitializerHelper;
    use \Minz\Tests\ResponseAsserts;
    use \Minz\Tests\TimeHelper;
    use \tests\FakerHelper;
    use \tests\LoginHelper;

    public function testRunSetsTheDefaultLocale(): void
    {
        $request = new \Minz\Request('GET', '/');

        $application = new Application();
        $application->run($request);

        $this->assertSame('en_GB', utils\Locale::currentLocale());
    }

    public function testRunSetsTheLocaleFromSessionLocale(): void
    {
        $_SESSION['locale'] = 'fr_FR';
        $request = new \Minz\Request('GET', '/');

        $application = new Application();
        $application->run($request);

        $this->assertSame('fr_FR', utils\Locale::currentLocale());
    }

    public function testRunSetsTheLocaleFromConnectedUser(): void
    {
        $this->login([
            'locale' => 'fr_FR',
        ]);
        $request = new \Minz\Request('GET', '/');

        $application = new Application();
        $application->run($request);

        $this->assertSame('fr_FR', utils\Locale::currentLocale());
    }

    public function testRunSetsCurrentUserFromCookie(): void
    {
        $expired_at = \Minz\Time::fromNow(30, 'days');
        $token = TokenFactory::create([
            'expired_at' => $expired_at,
        ]);
        $user = UserFactory::create();
        SessionFactory::create([
            'user_id' => $user->id,
            'token' => $token->token,
        ]);

        $current_user = auth\CurrentUser::get();
        $this->assertNull($current_user);

        $request = new \Minz\Request('GET', '/', cookies: [
            'session_token' => $token->token,
        ]);
        $application = new Application();
        $application->run($request);

        $current_user = auth\CurrentUser::get();
        $this->assertNotNull($current_user);
        $this->assertSame($user->id, $current_user->id);
    }

    public function testRunRenewsSession(): void
    {
        $this->freeze();
        $token = TokenFactory::create([
            'expired_at' => \Minz\Time::fromNow(3, 'days'),
        ]);
        $user = UserFactory::create();
        SessionFactory::create([
            'user_id' => $user->id,
            'token' => $token->token,
            'scope' => 'browser',
            'created_at' => \Minz\Time::ago(10, 'days'),
        ]);
        $request = new \Minz\Request('GET', '/', cookies: [
            'session_token' => $token->token,
        ]);

        $application = new Application();
        /** @var \Minz\Response */
        $response = $application->run($request);

        $expected_expired_at = \Minz\Time::fromNow(2, 'weeks');
        $token = $token->reload();
        $this->assertSame($expected_expired_at->getTimestamp(), $token->expired_at->getTimestamp());
        $cookie = $response->cookies()['session_token'];
        $this->assertSame($token->token, $cookie['value']);
        $this->assertSame($expected_expired_at->getTimestamp(), $cookie['options']['expires']);
        $this->assertSame('Lax', $cookie['options']['samesite']);
    }

    public function testRunDoesNotRenewSessionRenewedRecently(): void
    {
        $this->freeze();
        $expired_at = \Minz\Time::fromNow(2, 'weeks')->modify('-1 hour');
        $token = TokenFactory::create([
            'expired_at' => $expired_at,
        ]);
        $user = UserFactory::create();
        SessionFactory::create([
            'user_id' => $user->id,
            'token' => $token->token,
            'scope' => 'browser',
            'created_at' => \Minz\Time::ago(10, 'days'),
        ]);
        $request = new \Minz\Request('GET', '/', cookies: [
            'session_token' => $token->token,
        ]);

        $application = new Application();
        /** @var \Minz\Response */
        $response = $application->run($request);

        $token = $token->reload();
        $this->assertSame($expired_at->getTimestamp(), $token->expired_at->getTimestamp());
        $this->assertArrayNotHasKey('session_token', $response->cookies());
    }

    public function testRunRenewsSessionUpToOneYearAfterItsCreation(): void
    {
        $this->freeze();
        $created_at = \Minz\Time::ago(360, 'days');
        $token = TokenFactory::create([
            'expired_at' => \Minz\Time::fromNow(1, 'day'),
        ]);
        $user = UserFactory::create();
        SessionFactory::create([
            'user_id' => $user->id,
            'token' => $token->token,
            'scope' => 'browser',
            'created_at' => $created_at,
        ]);
        $request = new \Minz\Request('GET', '/', cookies: [
            'session_token' => $token->token,
        ]);

        $application = new Application();
        $application->run($request);

        $token = $token->reload();
        $this->assertSame(
            $created_at->modify('+1 year')->getTimestamp(),
            $token->expired_at->getTimestamp(),
        );
    }

    public function testRunRefreshesLastActivity(): void
    {
        $last_activity = new \DateTimeImmutable('2024-11-01');
        $current_datetime = new \DateTimeImmutable('2024-11-30 12:42:42');
        $current_date = new \DateTimeImmutable('2024-11-30 00:00:00');
        $this->freeze($current_datetime);
        $user = $this->login([
            'last_activity_at' => $last_activity,
        ]);
        $request = new \Minz\Request('GET', '/journal');

        $application = new Application();
        $response = $application->run($request);

        $this->assertResponseCode($response, 200);
        $user = $user->reload();
        $this->assertEquals($current_date, $user->last_activity_at);
    }

    public function testRunRedirectsIfUserOlderThan1DaysNotValidated(): void
    {
        /** @var int */
        $days = $this->fake('numberBetween', 2, 42);
        $created_at = \Minz\Time::ago($days, 'days');
        $this->login([
            'created_at' => $created_at,
            'validated_at' => null,
        ]);
        $request = new \Minz\Request('GET', '/journal');

        $application = new Application();
        $response = $application->run($request);

        $this->assertResponseCode($response, 302, '/my/account/validation');
    }

    public function testRunDoesNotRedirectIfEmailInvalidatedLessThan1DayAgo(): void
    {
        $this->login([
            'created_at' => \Minz\Time::ago(1, 'year'),
            'validated_at' => null,
            'email_invalidated_at' => \Minz\Time::ago(2, 'hours'),
        ]);
        $request = new \Minz\Request('GET', '/journal');

        $application = new Application();
        $response = $application->run($request);

        $this->assertResponseCode($response, 200);
    }

    public function testRunRedirectsIfUserSubscriptionIsOverdue(): void
    {
        \App\Configuration::$application['subscriptions_enabled'] = true;
        /** @var int */
        $days = $this->fake('randomDigitNotNull');
        $expired_at = \Minz\Time::ago($days, 'days');
        $this->login([
            'subscription_expired_at' => $expired_at,
        ]);
        $request = new \Minz\Request('GET', '/journal');

        $application = new Application();
        $response = $application->run($request);

        \App\Configuration::$application['subscriptions_enabled'] = false;

        $this->assertResponseCode($response, 302, '/my/account');
    }

    public function testRunListsTheOrganisationsOfTheUser(): void
    {
        $user = $this->login();
        $organisation = OrganisationFactory::create([
            'name' => 'Flus Corp',
        ]);
        $organisation->addMember($user, 'member', 'support');
        $request = new \Minz\Request('GET', '/journal');

        $application = new Application();
        $response = $application->run($request);

        $this->assertResponseCode($response, 200);
        $this->assertResponseContains($response, 'Flus Corp');
        $this->assertResponseContains($response, "/organisations/{$organisation->id}");
    }

    public function testHeaders(): void
    {
        $request = new \Minz\Request('GET', '/');
        $application = new Application();

        $response = $application->run($request);

        $this->assertInstanceOf(\Minz\Response::class, $response);
        $headers = $response->headers(true);
        $this->assertSame('same-origin', $headers['Referrer-Policy']);
        $this->assertSame('nosniff', $headers['X-Content-Type-Options']);
        $this->assertSame('deny', $headers['X-Frame-Options']);
        $this->assertSame([
            'default-src' => "'self'",
            'style-src' => "'self' 'unsafe-inline'",
        ], $headers['Content-Security-Policy']);
    }
}
