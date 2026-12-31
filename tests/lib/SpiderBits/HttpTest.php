<?php

namespace SpiderBits;

class HttpTest extends \PHPUnit\Framework\TestCase
{
    use \tests\FakerHelper;
    use \tests\HttpHelper;

    /** @var non-empty-string */
    private string $mock_url;

    private string $mock_ip;

    private int $mock_port;

    /**
     * The mock server is served on an internal IP (127.0.0.1 or the IP of a
     * Docker container). The tests of the IP checks request it directly,
     * without setting Http::$mock_host, so the requests go through these
     * checks.
     */
    #[\PHPUnit\Framework\Attributes\Before]
    public function setMockServerAddress(): void
    {
        /** @var non-empty-string */
        $mock_url = \App\Configuration::$application['mock_host'] ?? '';
        /** @var string */
        $mock_hostname = parse_url($mock_url, PHP_URL_HOST);

        $this->mock_url = $mock_url;
        $this->mock_ip = gethostbyname($mock_hostname);
        $this->mock_port = parse_url($mock_url, PHP_URL_PORT) ?: 80;
    }

    #[\PHPUnit\Framework\Attributes\After]
    public function clearAllowedInternalIps(): void
    {
        Http::$allowed_internal_ips = [];
    }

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

    public function testGetWithMaxSizeReturnsDecompressedData(): void
    {
        $http = new Http();
        /** @var non-empty-string */
        $url = $this->fake('url');
        $data = str_repeat('a', 100 * 1024);
        $this->mockHttpWithResponse(
            $url,
            "HTTP/1.1 200 OK\r\nContent-Encoding: gzip\r\n\r\n" . gzencode($data)
        );

        $response = $http->get($url, options: ['max_size' => 100 * 1024]);

        $this->assertSame(200, $response->status);
        $this->assertSame($data, $response->data);
    }

    public function testGetFailsIfDecompressedDataExceedsMaxSize(): void
    {
        $this->expectException(HttpError::class);

        $http = new Http();
        /** @var non-empty-string */
        $url = $this->fake('url');
        $data = str_repeat('a', 100 * 1024 + 1);
        $this->mockHttpWithResponse(
            $url,
            "HTTP/1.1 200 OK\r\nContent-Encoding: gzip\r\n\r\n" . gzencode($data)
        );

        $http->get($url, options: ['max_size' => 100 * 1024]);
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

    public function testGetAllowsInternalIpFromAllowlist(): void
    {
        Http::$allowed_internal_ips = [$this->mock_ip];
        $http = new Http();

        $response = $http->get($this->mock_url);

        $this->assertSame(200, $response->status);
    }

    public function testGetAllowsInternalIpFromAllowedRange(): void
    {
        [$first_byte] = explode('.', $this->mock_ip);
        Http::$allowed_internal_ips = ["{$first_byte}.0.0.0/8"];
        $http = new Http();

        $response = $http->get($this->mock_url);

        $this->assertSame(200, $response->status);
    }

    public function testGetAllowsInternalIpFromAllowlistWithPort(): void
    {
        Http::$allowed_internal_ips = ["{$this->mock_ip}:{$this->mock_port}"];
        $http = new Http();

        $response = $http->get($this->mock_url);

        $this->assertSame(200, $response->status);
    }

    public function testGetRejectsInternalIp(): void
    {
        $this->expectException(HttpError::class);
        $this->expectExceptionMessage("IP {$this->mock_ip} on port {$this->mock_port} is forbidden.");
        $http = new Http();

        $http->get($this->mock_url);
    }

    public function testGetRejectsInternalIpFromAllowlistWithAnotherPort(): void
    {
        $other_port = $this->mock_port + 1;
        Http::$allowed_internal_ips = ["{$this->mock_ip}:{$other_port}"];
        $this->expectException(HttpError::class);
        $this->expectExceptionMessage("IP {$this->mock_ip} on port {$this->mock_port} is forbidden.");
        $http = new Http();

        $http->get($this->mock_url);
    }

    public function testGetRejectsInternalIpFromRangeWithInvalidMask(): void
    {
        [$first_byte] = explode('.', $this->mock_ip);
        Http::$allowed_internal_ips = ["{$first_byte}.0.0.0/"];
        $this->expectException(HttpError::class);
        $this->expectExceptionMessage("IP {$this->mock_ip} on port {$this->mock_port} is forbidden.");
        $http = new Http();

        $http->get($this->mock_url);
    }

    public function testGetRejectsDisallowedProtocol(): void
    {
        $this->expectException(HttpError::class);
        $this->expectExceptionMessage('Protocol "file"');

        $http = new Http();

        $http->get('file:///etc/passwd');
    }

    public function testGetRejectsMissingScheme(): void
    {
        // Without a scheme, curl guesses the protocol from the host (e.g. FTP
        // for "ftp.example.org").
        $this->expectException(HttpError::class);
        $this->expectExceptionMessage('Protocol "ftp"');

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
