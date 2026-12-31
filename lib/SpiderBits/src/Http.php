<?php

namespace SpiderBits;

/**
 * HTTP made easy.
 *
 * @phpstan-type Options array{
 *     'user_agent'?: non-empty-string,
 *     'auth_basic'?: non-empty-string,
 *     'force_ipv4'?: bool,
 *     'interface'?: ?non-empty-string,
 *     'max_size'?: int,
 *     'headers'?: array<string, string>,
 * }
 *
 * @author  Marien Fressinaud <dev@marienfressinaud.fr>
 * @license http://www.gnu.org/licenses/agpl-3.0.en.html AGPL
 */
class Http
{
    /**
     * The non-public IP ranges that filter_var() doesn't reject with
     * FILTER_FLAG_GLOBAL_RANGE.
     *
     * @see https://github.com/FreshRSS/FreshRSS/blob/edge/app/Utils/httpUtil.php
     */
    private const array SSRF_EXTRA_BLOCKED_RANGES = [
        // IPv4/IPv6 transition mechanisms.
        '::/96', // deprecated IPv4-compatible addresses (https://www.rfc-editor.org/rfc/rfc4291)
        '::ffff:0:0:0/96', // SIIT IPv4-translated addresses (https://www.rfc-editor.org/rfc/rfc2765)
        '64:ff9b:1::/48', // Local-Use IPv4/IPv6 Translation Prefix (https://www.rfc-editor.org/rfc/rfc8215)
        '192.88.99.0/24', // deprecated 6to4 anycast (https://www.rfc-editor.org/rfc/rfc7526)
        '2002::/16', // 6to4 (https://www.rfc-editor.org/rfc/rfc3056)

        // Multicast
        '224.0.0.0/4', // IPv4 multicast (https://www.rfc-editor.org/rfc/rfc1112)
        'ff00::/8', // IPv6 multicast (https://www.rfc-editor.org/rfc/rfc4291)

        // Special-purpose IPv6 ranges
        '100:0:0:1::/64', // Dummy IPv6 Prefix (https://www.rfc-editor.org/rfc/rfc9780)
        '3fff::/20', // Documentation (https://www.rfc-editor.org/rfc/rfc9637)
        '5f00::/16', // SRv6 SIDs (https://www.rfc-editor.org/rfc/rfc9602)
        'fec0::/10', // deprecated site-local (https://www.rfc-editor.org/rfc/rfc3879)
    ];

    /**
     * The NAT64 well-known prefix, used to reach IPv4 hosts from IPv6-only
     * networks (e.g. 64:ff9b::808:808 is 8.8.8.8).
     *
     * @see https://www.rfc-editor.org/rfc/rfc6052
     */
    private const string SSRF_NAT64_RANGE = '64:ff9b::/96';

    public int $timeout = 5;

    /** @var non-empty-string */
    public string $user_agent = 'SpiderBits/0.0.1 (' . PHP_OS . '; https://github.com/flusio/SpiderBits)';

    /** @var array<string, string> */
    public array $headers = [];

    public static string $mock_host = '';

    /**
     * Non-public IPs or CIDR ranges that can be requested anyway, optionally
     * followed by a port (e.g. 10.0.0.0/8, 192.168.1.10:8080, [fd00::10]:8080).
     *
     * @var string[]
     */
    public static array $allowed_internal_ips = [];

    /**
     * Make a GET HTTP request.
     *
     * @param non-empty-string $url
     * @param array<string, mixed> $parameters
     * @param Options $options
     *
     * @throws \SpiderBits\HttpError
     */
    public function get(string $url, array $parameters = [], array $options = []): Response
    {
        if ($parameters) {
            $parameters_query = http_build_query($parameters);
            if (!str_contains($url, '?')) {
                $url .= '?' . $parameters_query;
            } else {
                $url .= '&' . $parameters_query;
            }
        }

        return $this->request('get', $url, [], $options);
    }

    /**
     * Make a POST HTTP request.
     *
     * @param non-empty-string $url
     * @param array<string, mixed> $parameters
     * @param Options $options
     *
     * @throws \SpiderBits\HttpError
     */
    public function post(string $url, array $parameters = [], array $options = []): Response
    {
        return $this->request('post', $url, $parameters, $options);
    }

    /**
     * Generic method that uses Curl to make HTTP requests.
     *
     * @param 'get'|'post' $method
     * @param non-empty-string $url
     * @param array<string, mixed> $parameters
     * @param Options $options
     *
     * @throws \SpiderBits\HttpError
     */
    private function request(string $method, string $url, array $parameters = [], array $options = []): Response
    {
        if (self::$mock_host) {
            $encoded_url = urlencode($url);
            $url = self::$mock_host . '?url=' . $encoded_url;
        }

        if (isset($options['user_agent'])) {
            $user_agent = $options['user_agent'];
        } else {
            $user_agent = $this->user_agent;
        }

        if (isset($options['headers'])) {
            $request_headers = array_merge($this->headers, $options['headers']);
        } else {
            $request_headers = $this->headers;
        }

        $curl_handle = curl_init();
        curl_setopt($curl_handle, CURLOPT_URL, $url);
        curl_setopt($curl_handle, CURLOPT_HEADER, false);
        curl_setopt($curl_handle, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($curl_handle, CURLOPT_FOLLOWLOCATION, true);
        curl_setopt($curl_handle, CURLOPT_MAXREDIRS, 10);
        // Only HTTP(S) requests are allowed, redirections included.
        curl_setopt($curl_handle, CURLOPT_PROTOCOLS, CURLPROTO_HTTP | CURLPROTO_HTTPS);
        curl_setopt($curl_handle, CURLOPT_REDIR_PROTOCOLS, CURLPROTO_HTTP | CURLPROTO_HTTPS);
        curl_setopt($curl_handle, CURLOPT_TIMEOUT, $this->timeout);
        curl_setopt($curl_handle, CURLOPT_USERAGENT, $user_agent);
        curl_setopt($curl_handle, CURLOPT_ENCODING, '');

        // The IP and port refused by the CURLOPT_PREREQFUNCTION, if any.
        $forbidden_ip = null;
        $forbidden_port = null;

        if (!self::$mock_host) {
            // curl calls this function for each request (redirections included),
            // once connected and before sending the request.
            curl_setopt(
                $curl_handle,
                CURLOPT_PREREQFUNCTION,
                function (
                    $curl,
                    string $primary_ip,
                    string $local_ip,
                    int $primary_port,
                    int $local_port
                ) use (
                    &$forbidden_ip,
                    &$forbidden_port
                ): int {
                    if (self::isAllowedDestination($primary_ip, $primary_port)) {
                        return CURL_PREREQFUNC_OK;
                    }

                    $forbidden_ip = $primary_ip;
                    $forbidden_port = $primary_port;

                    return CURL_PREREQFUNC_ABORT;
                }
            );
        }

        if ($method === 'post') {
            if ($this->isJsonContentType($request_headers)) {
                $postfields = json_encode($parameters);

                if ($postfields === false) {
                    throw new HttpError('Parameters cannot be JSON encoded.');
                }
            } else {
                $postfields = http_build_query($parameters);
            }

            curl_setopt($curl_handle, CURLOPT_POST, true);
            curl_setopt($curl_handle, CURLOPT_POSTFIELDS, $postfields);
        }

        if (isset($options['auth_basic'])) {
            curl_setopt($curl_handle, CURLOPT_HTTPAUTH, CURLAUTH_BASIC);
            curl_setopt($curl_handle, CURLOPT_USERPWD, $options['auth_basic']);
        }

        if (isset($options['force_ipv4']) && $options['force_ipv4']) {
            curl_setopt($curl_handle, CURLOPT_IPRESOLVE, CURL_IPRESOLVE_V4);
        }

        if (isset($options['interface'])) {
            curl_setopt($curl_handle, CURLOPT_INTERFACE, $options['interface']);
        }

        $body = '';

        if (isset($options['max_size'])) {
            $max_size = $options['max_size'];
            curl_setopt($curl_handle, CURLOPT_BUFFERSIZE, 16 * 1024);
            curl_setopt($curl_handle, CURLOPT_NOPROGRESS, false);
            curl_setopt(
                $curl_handle,
                CURLOPT_PROGRESSFUNCTION,
                fn($resource, $download_size, $downloaded, $upload_size, $uploaded): int => (
                    $downloaded > $max_size ? 1 : 0
                )
            );
            // The progress function counts the compressed bytes, while this one
            // receives the decompressed data: a small response can be huge
            // once decompressed.
            curl_setopt(
                $curl_handle,
                CURLOPT_WRITEFUNCTION,
                function ($curl, string $chunk) use (&$body, $max_size): int {
                    if (strlen($body) + strlen($chunk) > $max_size) {
                        return 0;
                    }

                    $body .= $chunk;

                    return strlen($chunk);
                }
            );
        }

        $request_headers = array_map(
            fn(string $name, string $value): string => "{$name}: {$value}",
            array_keys($request_headers),
            $request_headers
        );
        curl_setopt($curl_handle, CURLOPT_HTTPHEADER, $request_headers);

        $headers = '';
        $done = false;
        curl_setopt(
            $curl_handle,
            CURLOPT_HEADERFUNCTION,
            function ($curl, string $current_header) use (&$headers, &$done): int {
                if ($done) {
                    // we want to drop headers from previous requests (e.g. on
                    // 302 responses for instance)
                    $headers = '';
                    $done = false;
                }

                $headers .= $current_header;

                if ($current_header === "\r\n") {
                    $done = true;
                }

                return strlen($current_header);
            }
        );

        $data = curl_exec($curl_handle);
        $status = curl_getinfo($curl_handle, CURLINFO_RESPONSE_CODE);

        if ($forbidden_ip !== null) {
            throw new HttpError(
                "Destination not allowed for {$url}: IP {$forbidden_ip} on port {$forbidden_port} is forbidden."
            );
        }

        if ($data === false) {
            $error = curl_error($curl_handle);
            throw new HttpError($error);
        }

        if ($data === true) {
            // The data has been handled by the CURLOPT_WRITEFUNCTION.
            $data = $body;
        }

        return new Response($status, $data, $headers);
    }

    /**
     * Return whether $ip can be requested on $port, i.e. if it's a public IP
     * or if it matches an entry of self::$allowed_internal_ips.
     */
    private static function isAllowedDestination(string $ip, int $port): bool
    {
        if (self::isPublicIp($ip)) {
            return true;
        }

        $packed_ip = inet_pton($ip);

        if ($packed_ip === false) {
            return false;
        }

        return array_any(
            self::$allowed_internal_ips,
            function (string $allowed_entry) use ($ip, $port, $packed_ip): bool {
                // The entries follow the URL syntax: an IPv6 with a port must
                // be written in brackets (e.g. "[fd00::10]:8080"), while an
                // IPv4 is followed by its port (e.g. "192.168.1.10:8080").
                if (preg_match('/^\[(?<address>[^\]]+)\](:(?<port>\d+))?$/', $allowed_entry, $matches)) {
                    $allowed_address = $matches['address'];
                    $allowed_port = $matches['port'] ?? '';
                } elseif (preg_match('/^(?<address>[^:]+):(?<port>\d+)$/', $allowed_entry, $matches)) {
                    $allowed_address = $matches['address'];
                    $allowed_port = $matches['port'];
                } else {
                    $allowed_address = $allowed_entry;
                    $allowed_port = '';
                }

                if ($allowed_port !== '' && intval($allowed_port) !== $port) {
                    return false;
                }

                if (str_contains($allowed_address, '/')) {
                    [$subnet, $mask_bits] = explode('/', $allowed_address, 2);
                    $packed_subnet = inet_pton($subnet);

                    if ($packed_subnet === false) {
                        return false;
                    }

                    // 32 for an IPv4, 128 for an IPv6.
                    $max_mask_bits = strlen($packed_subnet) * 8;

                    // isIpInRange() reads the mask with intval(): an invalid
                    // mask (e.g. empty) would become 0 and match every IP.
                    if (!ctype_digit($mask_bits) || intval($mask_bits) > $max_mask_bits) {
                        return false;
                    }

                    return self::isIpInRange($ip, $allowed_address);
                } else {
                    return inet_pton($allowed_address) === $packed_ip;
                }
            }
        );
    }

    /**
     * Return whether $ip (IPv4 or IPv6) is a public IP, i.e. not a private,
     * loopback, link-local or otherwise reserved address.
     */
    public static function isPublicIp(string $ip): bool
    {
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_GLOBAL_RANGE) === false) {
            return false;
        }

        foreach (self::SSRF_EXTRA_BLOCKED_RANGES as $range) {
            if (self::isIpInRange($ip, $range)) {
                return false;
            }
        }

        // A NAT64 address can map to any IPv4 address, so check the IPv4
        // address it maps to (e.g. 64:ff9b::7f00:1 maps to 127.0.0.1).
        if (self::isIpInRange($ip, self::SSRF_NAT64_RANGE)) {
            // The IPv6 address as 16 bytes.
            $ipv6_bytes = inet_pton($ip);

            if ($ipv6_bytes === false) {
                return false;
            }

            // The IPv4 address is stored in the last 4 bytes.
            $ipv4_bytes = substr($ipv6_bytes, -4);
            $ipv4 = inet_ntop($ipv4_bytes);

            return $ipv4 !== false && self::isPublicIp($ipv4);
        }

        return true;
    }

    /**
     * Return whether $ip is in the given range (CIDR notation, e.g.
     * 192.168.0.0/16).
     */
    private static function isIpInRange(string $ip, string $range): bool
    {
        [$subnet, $mask_bits] = explode('/', $range);

        $ip_bits = self::ipToBits($ip);
        $subnet_bits = self::ipToBits($subnet);

        if ($ip_bits === '' || strlen($ip_bits) !== strlen($subnet_bits)) {
            // Invalid IP, or IPv4 and IPv6 are mixed.
            return false;
        }

        $mask_bits = intval($mask_bits);

        $ip_prefix = substr($ip_bits, 0, $mask_bits);
        $subnet_prefix = substr($subnet_bits, 0, $mask_bits);

        return $ip_prefix === $subnet_prefix;
    }

    /**
     * Return the binary representation (as a string of 0 and 1) of an IPv4
     * or IPv6 address, or an empty string if the IP is invalid.
     */
    private static function ipToBits(string $ip): string
    {
        $packed_ip = inet_pton($ip);

        if ($packed_ip === false) {
            return '';
        }

        $bits = '';

        foreach (str_split($packed_ip) as $byte) {
            $bits .= sprintf('%08b', ord($byte));
        }

        return $bits;
    }

    /**
     * Return whether a content-type header is defined as application/json or not.
     *
     * @param array<string, string> $headers
     */
    private function isJsonContentType(array $headers): bool
    {
        foreach ($headers as $name => $value) {
            if (strtolower($name) === 'content-type') {
                return $value === 'application/json';
            }
        }

        return false;
    }
}
