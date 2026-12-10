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
            // In tests, no need to check the URLs as requests are always
            // redirected to the mock server.
            $curl_resolve = null;
        } else {
            $url = self::hostToPunycode($url);
            $curl_resolve = $this->resolveAllowedDestination($url);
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
        // Redirects are followed manually below so each hop's destination
        // can be re-validated instead of trusting only the first one.
        curl_setopt($curl_handle, CURLOPT_FOLLOWLOCATION, false);
        // Only HTTP(S) requests are allowed (as a safety net as the scheme is
        // checked before).
        curl_setopt($curl_handle, CURLOPT_PROTOCOLS, CURLPROTO_HTTP | CURLPROTO_HTTPS);
        curl_setopt($curl_handle, CURLOPT_TIMEOUT, $this->timeout);
        curl_setopt($curl_handle, CURLOPT_USERAGENT, $user_agent);
        curl_setopt($curl_handle, CURLOPT_ENCODING, '');

        if ($curl_resolve) {
            curl_setopt($curl_handle, CURLOPT_RESOLVE, [$curl_resolve]);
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
            // The credentials are passed with a header (rather than with
            // CURLOPT_USERPWD) so they can be removed on redirections to
            // another origin (see below).
            $request_headers['Authorization'] ??= 'Basic ' . base64_encode($options['auth_basic']);
        }

        if (isset($options['force_ipv4']) && $options['force_ipv4']) {
            curl_setopt($curl_handle, CURLOPT_IPRESOLVE, CURL_IPRESOLVE_V4);
        }

        if (isset($options['interface'])) {
            curl_setopt($curl_handle, CURLOPT_INTERFACE, $options['interface']);
        }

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

        $max_redirects = 10;
        $current_url = $url;

        foreach (range(0, $max_redirects) as $redirect_count) {
            /** @var string|false */
            $data = curl_exec($curl_handle);
            $status = curl_getinfo($curl_handle, CURLINFO_RESPONSE_CODE);

            if ($data === false) {
                $error = curl_error($curl_handle);
                throw new HttpError($error);
            }

            // The URL that curl would follow, or false if the response isn't a
            // redirection.
            $redirect_url = curl_getinfo($curl_handle, CURLINFO_REDIRECT_URL);

            if (!$redirect_url) {
                break;
            }

            if ($redirect_count >= $max_redirects) {
                throw new HttpError("Too many redirects for {$url}.");
            }

            $redirect_url = self::hostToPunycode($redirect_url);

            // As curl does when following the redirections itself, don't
            // send the credentials to another origin.
            if (self::getUrlOrigin($current_url) !== self::getUrlOrigin($redirect_url)) {
                $request_headers = array_filter(
                    $request_headers,
                    fn(string $header): bool => preg_match('/^(Authorization|Cookie)\s*:/i', $header) !== 1
                );
                curl_setopt($curl_handle, CURLOPT_HTTPHEADER, $request_headers);
            }

            // As curl does when following the redirections itself, turn POST
            // requests into GET requests on 301, 302 and 303 responses (but
            // not on 307 and 308 which must keep the method).
            if ($method === 'post' && in_array($status, [301, 302, 303])) {
                $method = 'get';
                $request_headers = array_filter(
                    $request_headers,
                    fn(string $header): bool => preg_match('/^Content-Type\s*:/i', $header) !== 1
                );
                curl_setopt($curl_handle, CURLOPT_HTTPHEADER, $request_headers);
                curl_setopt($curl_handle, CURLOPT_HTTPGET, true);
            }

            $curl_resolve = null;
            if (!self::$mock_host) {
                $curl_resolve = $this->resolveAllowedDestination($redirect_url);
            }

            if ($curl_resolve) {
                curl_setopt($curl_handle, CURLOPT_RESOLVE, [$curl_resolve]);
            }

            curl_setopt($curl_handle, CURLOPT_URL, $redirect_url);

            $current_url = $redirect_url;
            $headers = '';
            $done = false;
        }

        return new Response($status, $data, $headers);
    }

    /**
     * Resolve the host of $url and return the CURLOPT_RESOLVE entry pinning
     * it to the IPs checked here, or null if the host is an IP.
     *
     * @throws HttpError
     *     If the scheme isn't http(s), or if the host is invalid, can't be
     *     resolved, or resolves to a non-public IP.
     */
    private function resolveAllowedDestination(string $url): ?string
    {
        $scheme = parse_url($url, PHP_URL_SCHEME);

        if (!is_string($scheme) || !in_array(strtolower($scheme), ['http', 'https'])) {
            throw new HttpError("Scheme not allowed for {$url}.");
        }

        $host = parse_url($url, PHP_URL_HOST);

        if (!$host) {
            throw new HttpError("Could not parse host from {$url}.");
        }

        // parse_url() keeps the brackets around an IPv6 host (e.g. "[::1]"),
        // unlike filter_var(..., FILTER_VALIDATE_IP) which expects them
        // stripped.
        $host = trim($host, '[]');

        $is_ip = filter_var($host, FILTER_VALIDATE_IP) !== false;

        if (!$is_ip) {
            // curl transforms some hosts before resolving them (e.g. it
            // percent-decodes them): only accept the hosts it doesn't
            // transform.
            if (preg_match('/^[a-z0-9._-]+$/i', $host) !== 1) {
                throw new HttpError("Host not allowed for {$url}.");
            }

            // curl interprets a host whose last part (the TLD) is a number as
            // an IPv4 address (e.g. "0x7f.1" is 127.0.0.1). So we require the
            // TLD to start with a letter.
            if (preg_match('/\.[a-z][a-z0-9-]*$/i', $host) !== 1) {
                throw new HttpError("Host not allowed for {$url}.");
            }
        }

        $ips = $is_ip ? [$host] : $this->resolveIps($host);

        if (!$ips) {
            throw new HttpError("Could not resolve host: {$host}");
        }

        foreach ($ips as $ip) {
            if (!self::isPublicIp($ip)) {
                throw new HttpError("Destination not allowed for {$url}: IP {$ip} is forbidden.");
            }
        }

        if ($is_ip) {
            // IP addresses don't need to be resolved, so there's nothing to pin.
            return null;
        }

        $port = parse_url($url, PHP_URL_PORT);
        if (!$port) {
            $port = strtolower($scheme) === 'https' ? 443 : 80;
        }

        // curl expects IPv6 addresses in brackets in CURLOPT_RESOLVE entries.
        $ips = array_map(
            fn(string $ip): string => str_contains($ip, ':') ? "[{$ip}]" : $ip,
            $ips
        );

        return "{$host}:{$port}:" . implode(',', $ips);
    }

    /**
     * Resolve a hostname to all its IPv4 and IPv6 addresses.
     *
     * @return string[]
     */
    private function resolveIps(string $host): array
    {
        $ips = [];

        // The A and AAAA records are requested separately as dns_get_record()
        // fails entirely if one of the requests fails.

        $a_records = @dns_get_record($host, DNS_A) ?: [];
        foreach ($a_records as $record) {
            if (isset($record['ip'])) {
                $ips[] = $record['ip'];
            }
        }

        $aaaa_records = @dns_get_record($host, DNS_AAAA) ?: [];
        foreach ($aaaa_records as $record) {
            if (isset($record['ipv6'])) {
                $ips[] = $record['ipv6'];
            }
        }

        return $ips;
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
     * Convert the host of $url to punycode.
     *
     * curl does the same conversion before resolving the host, so the URL
     * must be converted before being checked by resolveAllowedDestination().
     *
     * @param non-empty-string $url
     *
     * @return non-empty-string
     */
    private static function hostToPunycode(string $url): string
    {
        $host = parse_url($url, PHP_URL_HOST);

        if (!is_string($host)) {
            return $url;
        }

        $punycode_host = idn_to_ascii($host, IDNA_DEFAULT, INTL_IDNA_VARIANT_UTS46);
        $host_position = strpos($url, $host);

        if (!$punycode_host || $host_position === false) {
            // The host can be missing from the URL as parse_url() replaces the
            // control characters by "_" (e.g. "é\x01x.example.org" gives the
            // host "é_x.example.org").
            // The host is left as it is. If it isn't ASCII, it will be refused
            // by resolveAllowedDestination().
            return $url;
        }

        return substr_replace($url, $punycode_host, $host_position, strlen($host));
    }

    /**
     * Return the origin of a URL, i.e. its scheme, host and port.
     */
    private static function getUrlOrigin(string $url): string
    {
        $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        $port = parse_url($url, PHP_URL_PORT);

        if (!$port) {
            $port = match ($scheme) {
                'http' => 80,
                'https' => 443,
                default => 0,
            };
        }

        return "{$scheme}://{$host}:{$port}";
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
