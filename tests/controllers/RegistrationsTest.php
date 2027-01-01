<?php

namespace App\controllers;

use App\auth;
use App\forms;
use App\models;
use App\services;
use tests\factories\UserFactory;

class RegistrationsTest extends \PHPUnit\Framework\TestCase
{
    use \Minz\Tests\ApplicationHelper;
    use \Minz\Tests\CsrfHelper;
    use \Minz\Tests\InitializerHelper;
    use \Minz\Tests\MailerAsserts;
    use \Minz\Tests\ResponseAsserts;
    use \Minz\Tests\TimeHelper;
    use \tests\FakerHelper;
    use \tests\LoginHelper;

    public function testNewRendersCorrectly(): void
    {
        $response = $this->appRun('GET', '/registration');

        $this->assertResponseCode($response, 200);
    }

    public function testNewRedirectsToHomeIfConnected(): void
    {
        $this->login();

        $response = $this->appRun('GET', '/registration');

        $this->assertResponseCode($response, 302, '/');
    }

    public function testNewSetsTheAltchaCSPHeadersIfCaptchaIsEnabled(): void
    {
        \App\Configuration::$application['registration_captcha'] = true;

        $response = $this->appRun('GET', '/registration');

        \App\Configuration::$application['registration_captcha'] = false;
        $this->assertResponseCode($response, 200);
        $this->assertResponseHeaders($response, [
            'Content-Security-Policy' => [
                'default-src' => "'self'",
                'worker-src' => "'self' blob:",
                'style-src' => "'self' 'unsafe-inline'",
            ],
        ]);
    }

    public function testNewDoesNotSetTheAltchaCSPHeadersIfCaptchaIsDisabled(): void
    {
        $response = $this->appRun('GET', '/registration');

        $this->assertResponseCode($response, 200);
        $this->assertInstanceOf(\Minz\Response::class, $response);
        $csp = $response->headers(true)['Content-Security-Policy'];
        $this->assertIsArray($csp);
        $this->assertArrayNotHasKey('worker-src', $csp);
    }

    public function testNewRedirectsToLoginIfRegistrationsAreClosed(): void
    {
        \App\Configuration::$application['registrations_opened'] = false;

        $response = $this->appRun('GET', '/registration');

        \App\Configuration::$application['registrations_opened'] = true;
        $this->assertResponseCode($response, 302, '/login');
    }

    public function testCreateCreatesAUserAndRedirects(): void
    {
        $this->assertSame(0, models\User::count());

        $response = $this->appRun('POST', '/registration', [
            'csrf_token' => $this->csrfToken(forms\Registration::class),
            'username' => $this->fake('name'),
            'email' => $this->fake('email'),
            'password' => $this->fake('password'),
        ]);

        $this->assertSame(1, models\User::count());
        $this->assertResponseCode($response, 302, '/onboarding');
    }

    public function testCreateRedirectsToRedirectTo(): void
    {
        $response = $this->appRun('POST', '/registration', [
            'csrf_token' => $this->csrfToken(forms\Registration::class),
            'username' => $this->fake('name'),
            'email' => $this->fake('email'),
            'password' => $this->fake('password'),
            'redirect_to' => '/about',
        ]);

        $this->assertSame(1, models\User::count());
        $this->assertResponseCode($response, 302, '/about');
    }

    public function testCreateRedirectsToOnboardingIfRedirectToIsExternal(): void
    {
        $response = $this->appRun('POST', '/registration', [
            'csrf_token' => $this->csrfToken(forms\Registration::class),
            'username' => $this->fake('name'),
            'email' => $this->fake('email'),
            'password' => $this->fake('password'),
            'redirect_to' => 'https://example.org',
        ]);

        $this->assertSame(1, models\User::count());
        $this->assertResponseCode($response, 302, '/onboarding');
    }

    public function testCreateCreatesARegistrationValidationToken(): void
    {
        $this->freeze();

        $this->assertSame(0, models\Token::count());

        $this->appRun('POST', '/registration', [
            'csrf_token' => $this->csrfToken(forms\Registration::class),
            'username' => $this->fake('name'),
            'email' => $this->fake('email'),
            'password' => $this->fake('password'),
        ]);

        // it also creates a session token
        $this->assertSame(2, models\Token::count());

        $user = models\User::take();
        $this->assertNotNull($user);
        $token = models\Token::findBy(['token' => $user->validation_token]);
        $this->assertNotNull($token);
        $this->assertEquals(
            \Minz\Time::fromNow(1, 'day')->getTimestamp(),
            $token->expired_at->getTimestamp()
        );
    }

    public function testCreateSendsAValidationEmail(): void
    {
        /** @var string */
        $email = $this->fake('email');

        $this->assertEmailsCount(0);

        $this->appRun('POST', '/registration', [
            'csrf_token' => $this->csrfToken(forms\Registration::class),
            'username' => $this->fake('name'),
            'email' => $email,
            'password' => $this->fake('password'),
        ]);

        $this->assertEmailsCount(1);

        $token = models\Token::take();
        $this->assertNotNull($token);
        $email_sent = \Minz\Tests\Mailer::take();
        $this->assertNotNull($email_sent);
        $this->assertEmailSubject($email_sent, '[Flus] Confirm your account');
        $this->assertEmailContainsTo($email_sent, $email);
        $this->assertEmailContainsBody($email_sent, $token->token);
    }

    public function testCreateLogsTheUserIn(): void
    {
        /** @var string */
        $email = $this->fake('email');

        $user = auth\CurrentUser::get();
        $this->assertNull($user);
        $this->assertSame(0, models\Session::count());

        $this->appRun('POST', '/registration', [
            'csrf_token' => $this->csrfToken(forms\Registration::class),
            'username' => $this->fake('name'),
            'email' => $email,
            'password' => $this->fake('password'),
        ]);

        $user = auth\CurrentUser::get();
        $this->assertNotNull($user);
        $this->assertSame($email, $user->email);
        $this->assertSame(1, models\Session::count());
        $session = models\Session::take();
        $this->assertNotNull($session);
        $this->assertNotSame('unknown', $session->name);
        $this->assertNotSame('unknown', $session->ip);
    }

    public function testCreateReturnsACookie(): void
    {
        $response = $this->appRun('POST', '/registration', [
            'csrf_token' => $this->csrfToken(forms\Registration::class),
            'username' => $this->fake('name'),
            'email' => $this->fake('email'),
            'password' => $this->fake('password'),
        ]);

        $session = models\Session::take();
        $this->assertNotNull($session);
        $this->assertInstanceOf(\Minz\Response::class, $response);
        $cookie = $response->cookies()['session_token'];
        $this->assertSame($session->token, $cookie['value']);
        $this->assertSame('Lax', $cookie['options']['samesite']);
    }

    public function testCreateTakesAcceptTermsIfExist(): void
    {
        $app_path = \App\Configuration::$app_path;
        $terms_path = $app_path . '/policies/terms.html';
        file_put_contents($terms_path, $this->fake('sentence'));

        $response = $this->appRun('POST', '/registration', [
            'csrf_token' => $this->csrfToken(forms\Registration::class),
            'username' => $this->fake('name'),
            'email' => $this->fake('email'),
            'password' => $this->fake('password'),
            'accept_terms' => true,
        ]);

        @unlink($terms_path);
        $this->assertSame(1, models\User::count());
        $this->assertResponseCode($response, 302, '/onboarding');
    }

    public function testCreateAddFollowsIfDefaultFeedsExist(): void
    {
        $default_feeds_path = \App\Configuration::$data_path . '/default-feeds.opml.xml';
        file_put_contents($default_feeds_path, <<<OPML
            <?xml version="1.0" encoding="UTF-8"?>
            <opml version="2.0">
                <head></head>
                <body>
                    <outline
                        type="rss"
                        text="Carnet de Flus"
                        xmlUrl="https://flus.fr/carnet/feeds/all.atom.xml"
                        htmlUrl="https://flus.fr/carnet/"
                    />
                </body>
            </opml>
            OPML
        );
        /** @var string */
        $email = $this->fake('email');

        $response = $this->appRun('POST', '/registration', [
            'csrf_token' => $this->csrfToken(forms\Registration::class),
            'username' => $this->fake('name'),
            'email' => $email,
            'password' => $this->fake('password'),
        ]);

        @unlink($default_feeds_path);
        $this->assertResponseCode($response, 302, '/onboarding');
        $user = models\User::findBy(['email' => $email]);
        $feed = models\Feed::findBy([
            'feed_url' => 'https://flus.fr/carnet/feeds/all.atom.xml',
        ]);
        $this->assertNotNull($user);
        $this->assertNotNull($feed);
        $this->assertTrue($user->isFollowing($feed));
    }

    public function testCreateImportsReadLaterIfDefaultReadLaterExist(): void
    {
        $default_read_later_path = \App\Configuration::$data_path . '/default-read-later.atom.xml';
        file_put_contents($default_read_later_path, <<<TXT
            <?xml version="1.0" encoding="UTF-8"?>
            <feed xmlns="http://www.w3.org/2005/Atom">
              <title>To read</title>
              <entry>
                <title>Bilan 2021</title>
                <id>tag:localhost,2022-01-28:links/1723190948473041017</id>
                <link href="https://flus.fr/carnet/bilan-2021.html" rel="alternate" type="text/html"/>
                <published>2022-01-28T09:42:30+00:00</published>
                <updated>2022-01-28T09:42:30+00:00</updated>
              </entry>
            </feed>
            TXT
        );
        /** @var string */
        $email = $this->fake('email');

        $response = $this->appRun('POST', '/registration', [
            'csrf_token' => $this->csrfToken(forms\Registration::class),
            'username' => $this->fake('name'),
            'email' => $email,
            'password' => $this->fake('password'),
        ]);

        @unlink($default_read_later_path);
        $this->assertResponseCode($response, 302, '/onboarding');
        $user = models\User::findBy(['email' => $email]);
        $this->assertNotNull($user);
        $links = models\Link::listBy([
            'user_id' => $user->id,
        ]);
        $this->assertSame(1, count($links));
        $this->assertSame('Bilan 2021', $links[0]->title);
        $this->assertSame('https://flus.fr/carnet/bilan-2021.html', $links[0]->url);
        $this->assertTrue($user->hasReadLater($links[0]));
    }

    public function testCreateRedirectsToHomeIfConnected(): void
    {
        $this->login();

        $this->assertSame(1, models\User::count());

        $response = $this->appRun('POST', '/registration', [
            'csrf_token' => $this->csrfToken(forms\Registration::class),
            'username' => $this->fake('name'),
            'email' => $this->fake('email'),
            'password' => $this->fake('password'),
        ]);

        $this->assertSame(1, models\User::count());
        $this->assertResponseCode($response, 302, '/');
    }

    public function testCreateCreatesDefaultCollections(): void
    {
        $this->assertSame(0, models\LinkList::count());

        $response = $this->appRun('POST', '/registration', [
            'csrf_token' => $this->csrfToken(forms\Registration::class),
            'username' => $this->fake('name'),
            'email' => $this->fake('email'),
            'password' => $this->fake('password'),
        ]);

        $this->assertResponseCode($response, 302, '/onboarding');
        $this->assertGreaterThan(0, models\LinkList::count());
        $user = auth\CurrentUser::get();
        $this->assertNotNull($user);
        $journal = models\Journal::findBy([
            'user_id' => $user->id,
        ]);
        $this->assertNotNull($journal);
    }

    public function testCreateWorksIfCaptchaIsSolved(): void
    {
        \App\Configuration::$application['registration_captcha'] = true;

        $response = $this->appRun('POST', '/registration', [
            'csrf_token' => $this->csrfToken(forms\Registration::class),
            'username' => $this->fake('name'),
            'email' => $this->fake('email'),
            'password' => $this->fake('password'),
            'altcha' => $this->solveAltcha(),
        ]);

        \App\Configuration::$application['registration_captcha'] = false;
        $this->assertSame(1, models\User::count());
        $this->assertResponseCode($response, 302, '/onboarding');
    }

    public function testCreateRedirectsIfRegistrationsAreClosed(): void
    {
        \App\Configuration::$application['registrations_opened'] = false;

        $response = $this->appRun('POST', '/registration', [
            'csrf_token' => $this->csrfToken(forms\Registration::class),
            'username' => $this->fake('name'),
            'email' => $this->fake('email'),
            'password' => $this->fake('password'),
        ]);

        \App\Configuration::$application['registrations_opened'] = true;
        $this->assertResponseCode($response, 302, '/login');
        $this->assertSame(0, models\User::count());
    }

    public function testCreateFailsIfCsrfIsWrong(): void
    {
        $response = $this->appRun('POST', '/registration', [
            'csrf_token' => 'not the token',
            'username' => $this->fake('name'),
            'email' => $this->fake('email'),
            'password' => $this->fake('password'),
        ]);

        $this->assertSame(0, models\User::count());
        $this->assertResponseCode($response, 400);
        $this->assertResponseContains($response, 'A security verification failed');
    }

    public function testCreateFailsIfUsernameIsMissing(): void
    {
        $response = $this->appRun('POST', '/registration', [
            'csrf_token' => $this->csrfToken(forms\Registration::class),
            'email' => $this->fake('email'),
            'password' => $this->fake('password'),
        ]);

        $this->assertSame(0, models\User::count());
        $this->assertResponseCode($response, 400);
        $this->assertResponseContains($response, 'The username is required');
    }

    public function testCreateFailsIfUsernameIsTooLong(): void
    {
        $response = $this->appRun('POST', '/registration', [
            'csrf_token' => $this->csrfToken(forms\Registration::class),
            'username' => $this->fake('sentence', 50, false),
            'email' => $this->fake('email'),
            'password' => $this->fake('password'),
        ]);

        $this->assertSame(0, models\User::count());
        $this->assertResponseCode($response, 400);
        $this->assertResponseContains($response, 'The username must be less than 50 characters');
    }

    public function testCreateFailsIfUsernameContainsAnAt(): void
    {
        /** @var string */
        $username = $this->fake('name');
        $response = $this->appRun('POST', '/registration', [
            'csrf_token' => $this->csrfToken(forms\Registration::class),
            'username' => $username . '@',
            'email' => $this->fake('email'),
            'password' => $this->fake('password'),
        ]);

        $this->assertSame(0, models\User::count());
        $this->assertResponseCode($response, 400);
        $this->assertResponseContains($response, 'The username cannot contain the character ‘@’.');
    }

    public function testCreateFailsIfEmailIsMissing(): void
    {
        $response = $this->appRun('POST', '/registration', [
            'csrf_token' => $this->csrfToken(forms\Registration::class),
            'username' => $this->fake('name'),
        ]);

        $this->assertSame(0, models\User::count());
        $this->assertResponseCode($response, 400);
        $this->assertResponseContains($response, 'The address email is required');
    }

    public function testCreateFailsIfEmailIsInvalid(): void
    {
        $response = $this->appRun('POST', '/registration', [
            'csrf_token' => $this->csrfToken(forms\Registration::class),
            'username' => $this->fake('name'),
            'email' => $this->fake('word'),
            'password' => $this->fake('password'),
        ]);

        $this->assertSame(0, models\User::count());
        $this->assertResponseCode($response, 400);
        $this->assertResponseContains($response, 'The address email is invalid');
    }

    public function testCreateFailsIfEmailAlreadyExistsAndValidated(): void
    {
        /** @var string */
        $email = $this->fake('email');
        UserFactory::create([
            'email' => $email,
            'validated_at' => \Minz\Time::now(),
        ]);

        $response = $this->appRun('POST', '/registration', [
            'csrf_token' => $this->csrfToken(forms\Registration::class),
            'username' => $this->fake('name'),
            'email' => $email,
            'password' => $this->fake('password'),
        ]);

        $this->assertSame(1, models\User::count());
        $this->assertResponseCode($response, 400);
        $this->assertResponseContains($response, 'An account already exists with this email address');
    }

    public function testCreateFailsIfPasswordIsMissing(): void
    {
        $response = $this->appRun('POST', '/registration', [
            'csrf_token' => $this->csrfToken(forms\Registration::class),
            'username' => $this->fake('name'),
            'email' => $this->fake('email'),
        ]);

        $this->assertSame(0, models\User::count());
        $this->assertResponseCode($response, 400);
        $this->assertResponseContains($response, 'The password is required');
    }

    public function testCreateFailsIfAcceptTermsIsFalseAndTermsExist(): void
    {
        $app_path = \App\Configuration::$app_path;
        $terms_path = $app_path . '/policies/terms.html';
        file_put_contents($terms_path, $this->fake('sentence'));

        $response = $this->appRun('POST', '/registration', [
            'csrf_token' => $this->csrfToken(forms\Registration::class),
            'username' => $this->fake('name'),
            'email' => $this->fake('email'),
            'password' => $this->fake('password'),
            'accept_terms' => false,
        ]);

        @unlink($terms_path);
        $this->assertSame(0, models\User::count());
        $this->assertResponseCode($response, 400);
        $this->assertResponseContains($response, 'You must accept the terms of service');
    }

    public function testCreateFailsAndSetsTheAltchaCSPHeadersIfCaptchaIsEnabled(): void
    {
        \App\Configuration::$application['registration_captcha'] = true;

        $response = $this->appRun('POST', '/registration', [
            'csrf_token' => $this->csrfToken(forms\Registration::class),
            'username' => $this->fake('name'),
            'email' => $this->fake('email'),
            'password' => $this->fake('password'),
        ]);

        \App\Configuration::$application['registration_captcha'] = false;
        $this->assertSame(0, models\User::count());
        $this->assertResponseCode($response, 400);
        $this->assertResponseContains($response, 'The captcha has not been completed');
        $this->assertResponseHeaders($response, [
            'Content-Security-Policy' => [
                'default-src' => "'self'",
                'worker-src' => "'self' blob:",
                'style-src' => "'self' 'unsafe-inline'",
            ],
        ]);
    }

    public function testCreateFailsIfCaptchaSolutionIsReused(): void
    {
        \App\Configuration::$application['registration_captcha'] = true;
        $altcha = $this->solveAltcha();
        $altcha_service = new services\AltchaService();
        $altcha_service->verifySolution($altcha);

        $response = $this->appRun('POST', '/registration', [
            'csrf_token' => $this->csrfToken(forms\Registration::class),
            'username' => $this->fake('name'),
            'email' => $this->fake('email'),
            'password' => $this->fake('password'),
            'altcha' => $altcha,
        ]);

        \App\Configuration::$application['registration_captcha'] = false;
        $this->assertSame(0, models\User::count());
        $this->assertResponseCode($response, 400);
        $this->assertResponseContains($response, 'The captcha is invalid');
    }

    /**
     * Return the value of the altcha field, as the Altcha widget would send it
     * once the challenge is solved.
     */
    private function solveAltcha(): string
    {
        $altcha_service = new services\AltchaService();
        $challenge = $altcha_service->buildChallenge(cost: 1);
        $solution = $altcha_service->solveChallenge($challenge);
        $payload = $altcha_service->buildPayload($challenge, $solution);
        return $payload->toBase64();
    }
}
