<?php

namespace App\controllers;

class PagesTest extends \PHPUnit\Framework\TestCase
{
    use \Minz\Tests\ApplicationHelper;
    use \Minz\Tests\InitializerHelper;
    use \Minz\Tests\ResponseAsserts;
    use \tests\FakerHelper;
    use \tests\LoginHelper;

    public function testHomeRedirectsToLoginIfNotConnected(): void
    {
        $response = $this->appRun('GET', '/');

        $this->assertResponseCode($response, 302, '/login');
    }

    public function testHomeRedirectsToJournalIfConnected(): void
    {
        $this->login();

        $response = $this->appRun('GET', '/');

        $this->assertResponseCode($response, 302, '/journal');
    }

    public function testTermsRendersCorrectlyWhenTermsExist(): void
    {
        $app_path = \App\Configuration::$app_path;
        $terms_path = $app_path . '/policies/terms.html';
        file_put_contents($terms_path, $this->fake('sentence'));

        $response = $this->appRun('GET', '/terms');

        @unlink($terms_path);
        $this->assertResponseCode($response, 200);
        $this->assertResponseContains($response, 'Terms of service');
    }

    public function testTermsFailsIfTermsDoNotExist(): void
    {
        $app_path = \App\Configuration::$app_path;
        $terms_path = $app_path . '/policies/terms.html';
        @unlink($terms_path);

        $response = $this->appRun('GET', '/terms');

        $this->assertResponseCode($response, 404);
    }

    public function testAddonsRendersCorrectly(): void
    {
        $response = $this->appRun('GET', '/addons');

        $this->assertResponseCode($response, 200);
        $this->assertResponseTemplateName($response, 'pages/addons.html.twig');
        $this->assertResponseContains($response, ' Keep Flus at hand in your browser');
    }

    public function testAboutRendersCorrectly(): void
    {
        $response = $this->appRun('GET', '/about');

        $this->assertResponseCode($response, 200);
        $this->assertResponseTemplateName($response, 'pages/about.html.twig');
        $this->assertResponseContains($response, 'About Flus');
    }

    public function testFetcherRendersCorrectly(): void
    {
        $response = $this->appRun('GET', '/about/fetcher');

        $this->assertResponseCode($response, 200);
        $this->assertResponseTemplateName($response, 'pages/fetcher.html.twig');
        $this->assertResponseContains($response, 'The Flus fetcher');
    }

    public function testFetcherRendersTheContactUrlWhenConfigured(): void
    {
        \App\Configuration::$application['contact_url'] = 'https://example.org/contact';

        $response = $this->appRun('GET', '/about/fetcher');

        $this->assertResponseCode($response, 200);
        $this->assertResponseContains($response, 'How to contact us');
        $this->assertResponseContains($response, 'https://example.org/contact');

        \App\Configuration::$application['contact_url'] = '';
    }

    public function testRobotsRendersCorrectlyWhenRegistrationsAreOpened(): void
    {
        \App\Configuration::$application['registrations_opened'] = true;

        $response = $this->appRun('GET', '/robots.txt');

        $this->assertResponseCode($response, 200);
        $this->assertResponseTemplateName($response, 'pages/robots.txt');
        $this->assertResponseEquals($response, <<<TXT
            User-agent: *
            Allow: /

            TXT);
    }

    public function testRobotsRendersCorrectlyWhenRegistrationsAreClosed(): void
    {
        \App\Configuration::$application['registrations_opened'] = false;

        $response = $this->appRun('GET', '/robots.txt');

        \App\Configuration::$application['registrations_opened'] = true;

        $this->assertResponseCode($response, 200);
        $this->assertResponseTemplateName($response, 'pages/robots.txt');
        $this->assertResponseEquals($response, <<<TXT
            User-agent: *
            Disallow: /

            TXT);
    }
}
