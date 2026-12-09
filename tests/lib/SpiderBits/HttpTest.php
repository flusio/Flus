<?php

namespace SpiderBits;

class HttpTest extends \PHPUnit\Framework\TestCase
{
    use \tests\FakerHelper;
    use \tests\HttpHelper;

    public function testGetWithParameters(): void
    {
        $http = new Http();
        /** @var non-empty-string */
        $url = $this->fake('url');
        $parameters = [
            'foo' => 'bar',
            'baz' => 'quz',
        ];
        $expected_url = $url . '?foo=bar&baz=quz';
        $this->mockHttpWithEcho($expected_url);

        $response = $http->get($url, $parameters);

        $this->assertSame(200, $response->status);
        $data = json_decode($response->data, true);
        $this->assertIsArray($data);
        $this->assertIsArray($data['args']);
        $this->assertSame($expected_url, $data['url']);
        $this->assertSame($parameters['foo'], $data['args']['foo']);
        $this->assertSame($parameters['baz'], $data['args']['baz']);
    }

    public function testGetWithMixedParameters(): void
    {
        $http = new Http();
        /** @var non-empty-string */
        $url = $this->fake('url');
        $url = $url . '/get?foo=bar';
        $parameters = [
            'baz' => 'quz',
        ];
        $expected_url = $url . '&baz=quz';
        $this->mockHttpWithEcho($expected_url);

        $response = $http->get($url, $parameters);

        $this->assertSame(200, $response->status);
        $data = json_decode($response->data, true);
        $this->assertIsArray($data);
        $this->assertSame($expected_url, $data['url']);
    }

    public function testGetWithAuthBasic(): void
    {
        $http = new Http();
        $user = 'john';
        $pass = 'secret';
        /** @var non-empty-string */
        $url = $this->fake('url');
        $this->mockHttpWithEcho($url);

        $response = $http->get($url, [], [
            'auth_basic' => $user . ':' . $pass,
        ]);

        $this->assertSame(200, $response->status);
        $data = json_decode($response->data, true);
        $this->assertIsArray($data);
        $this->assertSame($user, $data['user']);
    }

    public function testGetWithSettingHeaders(): void
    {
        $http = new Http();
        $headers = [
            'X-Custom' => 'foo',
        ];
        /** @var non-empty-string */
        $url = $this->fake('url');
        $this->mockHttpWithEcho($url);

        $response = $http->get($url, [], [
            'headers' => $headers,
        ]);

        $this->assertSame(200, $response->status);
        $data = json_decode($response->data, true);
        $this->assertIsArray($data);
        $this->assertIsArray($data['headers']);
        $this->assertSame('foo', $data['headers']['HTTP_X_CUSTOM']);
    }

    public function testGetWithSettingGlobalHeaders(): void
    {
        $http = new Http();
        $http->headers = [
            'X-Custom' => 'foo',
        ];
        /** @var non-empty-string */
        $url = $this->fake('url');
        $this->mockHttpWithEcho($url);

        $response = $http->get($url);

        $this->assertSame(200, $response->status);
        $data = json_decode($response->data, true);
        $this->assertIsArray($data);
        $this->assertIsArray($data['headers']);
        $this->assertSame('foo', $data['headers']['HTTP_X_CUSTOM']);
    }

    public function testGetWithSettingUserAgent(): void
    {
        $http = new Http();
        /** @var non-empty-string */
        $user_agent = $this->fake('userAgent');
        /** @var non-empty-string */
        $url = $this->fake('url');
        $this->mockHttpWithEcho($url);

        $response = $http->get($url, [], [
            'user_agent' => $user_agent,
        ]);

        $this->assertSame(200, $response->status);
        $data = json_decode($response->data, true);
        $this->assertIsArray($data);
        $this->assertIsArray($data['headers']);
        $this->assertSame($user_agent, $data['headers']['HTTP_USER_AGENT']);
    }

    public function testGetFailing(): void
    {
        $this->expectException(HttpError::class);
        $this->expectExceptionMessage('Could not resolve host: not-a-host.invalid');

        $http = new Http();

        $http->get('https://not-a-host.invalid');
    }

    public function testGetRejectsLoopbackDestination(): void
    {
        $this->expectException(HttpError::class);
        $this->expectExceptionMessage('Destination not allowed');

        $http = new Http();

        $http->get('http://127.0.0.1/');
    }

    public function testGetRejectsPrivateDestination(): void
    {
        $this->expectException(HttpError::class);
        $this->expectExceptionMessage('Destination not allowed');

        $http = new Http();

        $http->get('http://192.168.1.1/');
    }

    public function testGetRejectsLinkLocalDestination(): void
    {
        // e.g. the cloud-provider instance metadata address.
        $this->expectException(HttpError::class);
        $this->expectExceptionMessage('Destination not allowed');

        $http = new Http();

        $http->get('http://169.254.169.254/');
    }

    public function testGetRejectsLoopbackIpv6Destination(): void
    {
        $this->expectException(HttpError::class);
        $this->expectExceptionMessage('Destination not allowed');

        $http = new Http();

        $http->get('http://[::1]/');
    }

    public function testGetRejectsPercentEncodedHost(): void
    {
        // curl decodes the host before resolving it, so it wouldn't resolve
        // the same name as the one that is checked.
        $this->expectException(HttpError::class);
        $this->expectExceptionMessage('Host not allowed');

        $http = new Http();

        $http->get('http://f%6fo.example.org/');
    }

    public function testGetRejectsHostEndingWithNumber(): void
    {
        // curl interprets this host as the IPv4 address 127.0.0.1.
        $this->expectException(HttpError::class);
        $this->expectExceptionMessage('Host not allowed');

        $http = new Http();

        $http->get('http://0x7f.1/');
    }

    public function testGetRejectsDisallowedScheme(): void
    {
        $this->expectException(HttpError::class);
        $this->expectExceptionMessage('Scheme not allowed');

        $http = new Http();

        $http->get('file:///etc/passwd');
    }

    public function testGetRejectsMissingScheme(): void
    {
        // Without a scheme, curl guesses the protocol from the host (e.g. FTP
        // for "ftp.example.org").
        $this->expectException(HttpError::class);
        $this->expectExceptionMessage('Scheme not allowed');

        $http = new Http();

        $http->get('ftp.example.org');
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('provideDisallowedIps')]
    public function testIsPublicIpRejectsPrivateAndReservedRanges(string $ip): void
    {
        $this->assertFalse(Http::isPublicIp($ip));
    }

    /**
     * @return array<array{string}>
     */
    public static function provideDisallowedIps(): array
    {
        return [
            ['127.0.0.1'],
            ['127.1.2.3'],
            ['10.0.0.1'],
            ['172.16.0.1'],
            ['192.168.1.1'],
            ['169.254.169.254'],
            ['0.0.0.0'],
            ['240.0.0.1'],
            ['::1'],
            ['fe80::1'],
            ['fc00::1'],
            ['::ffff:127.0.0.1'],
            ['100.64.0.1'],
            ['198.18.0.1'],
            ['224.0.0.1'],
            ['2001:db8::1'],
            ['2002:7f00:1::1'],
            ['fec0::1'],
            ['ff02::1'],
            ['64:ff9b::7f00:1'],
            ['64:ff9b::a9fe:a9fe'],
            ['::7f00:1'],
            ['::ffff:0:7f00:1'],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('provideAllowedIps')]
    public function testIsPublicIpAllowsPublicRanges(string $ip): void
    {
        $this->assertTrue(Http::isPublicIp($ip));
    }

    /**
     * @return array<array{string}>
     */
    public static function provideAllowedIps(): array
    {
        return [
            ['8.8.8.8'],
            ['93.184.216.34'],
            ['2606:4700:4700::1111'],
            ['64:ff9b::808:808'],
        ];
    }

    public function testPostWithParameters(): void
    {
        $http = new Http();
        /** @var non-empty-string */
        $url = $this->fake('url');
        $parameters = [
            'foo' => 'bar',
            'baz' => 'quz',
        ];
        $this->mockHttpWithEcho($url);

        $response = $http->post($url, $parameters);

        $this->assertSame(200, $response->status);
        $data = json_decode($response->data, true);
        $this->assertIsArray($data);
        $this->assertIsArray($data['form']);
        $this->assertSame($parameters['foo'], $data['form']['foo']);
        $this->assertSame($parameters['baz'], $data['form']['baz']);
    }

    public function testPostWithJsonParameters(): void
    {
        $http = new Http();
        /** @var non-empty-string */
        $url = $this->fake('url');
        $parameters = [
            'foo' => 'bar',
            'baz' => 'quz',
        ];
        $this->mockHttpWithEcho($url);

        $response = $http->post($url, $parameters, [
            'headers' => [
                'Content-Type' => 'application/json',
            ],
        ]);

        $this->assertSame(200, $response->status);
        $data = json_decode($response->data, true);
        $this->assertIsArray($data);
        $this->assertIsString($data['php://input']);

        $input_data = json_decode($data['php://input'], associative: true);
        $this->assertIsArray($input_data);
        $this->assertSame($parameters['foo'], $input_data['foo']);
        $this->assertSame($parameters['baz'], $input_data['baz']);
    }
}
