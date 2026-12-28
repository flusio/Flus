<?php

namespace SpiderBits;

/**
 * @author  Marien Fressinaud <dev@marienfressinaud.fr>
 * @license http://www.gnu.org/licenses/agpl-3.0.en.html AGPL
 */
class Response implements \Stringable
{
    /**
     * The C1 control characters and the characters that Windows-1252 encodes
     * with the same code.
     */
    private const array C1_CONTROLS_TO_WINDOWS_1252 = [
        "\u{0080}" => '€',
        "\u{0082}" => '‚',
        "\u{0083}" => 'ƒ',
        "\u{0084}" => '„',
        "\u{0085}" => '…',
        "\u{0086}" => '†',
        "\u{0087}" => '‡',
        "\u{0088}" => 'ˆ',
        "\u{0089}" => '‰',
        "\u{008A}" => 'Š',
        "\u{008B}" => '‹',
        "\u{008C}" => 'Œ',
        "\u{008E}" => 'Ž',
        "\u{0091}" => '‘',
        "\u{0092}" => '’',
        "\u{0093}" => '“',
        "\u{0094}" => '”',
        "\u{0095}" => '•',
        "\u{0096}" => '–',
        "\u{0097}" => '—',
        "\u{0098}" => '˜',
        "\u{0099}" => '™',
        "\u{009A}" => 'š',
        "\u{009B}" => '›',
        "\u{009C}" => 'œ',
        "\u{009E}" => 'ž',
        "\u{009F}" => 'Ÿ',
    ];

    public int $status;

    public string $data;

    public string $raw_headers;

    /** @var string[] */
    public array $headers;

    public bool $success;

    /**
     * Construct a Response from a raw string
     */
    public static function fromText(string $raw_response): self
    {
        $result = preg_match('/^(?P<headers>.+?)\R\R(?P<body>.+)?$/sm', $raw_response, $matches);
        if (!$result) {
            $headers = $raw_response;
            $body = '';
        } else {
            $headers = $matches['headers'];
            $body = $matches['body'] ?? '';
        }

        preg_match('/^HTTP\/\d+(\.\d+)?\s+(?P<status>\d{3}).*$/m', $headers, $matches);
        if (isset($matches['status'])) {
            $status = intval($matches['status']);
        } else {
            $status = 0;
        }

        return new self($status, $body, $headers);
    }

    public function __construct(int $status, string $data, string $raw_headers)
    {
        $this->status = $status;
        $this->data = $data;
        $this->raw_headers = trim($raw_headers);
        $this->headers = self::parseHeaders($this->raw_headers);
        $this->success = $status >= 200 && $status < 300;
    }

    /**
     * Return the Response as a string which can be parsed by the fromText()
     * method.
     */
    public function __toString(): string
    {
        return $this->raw_headers . "\r\n\r\n" . $this->data;
    }

    /**
     * Return a header value
     *
     * @template T of ?string
     *
     * @param T $default
     *
     * @return string|T
     */
    public function header(string $name, ?string $default = null): ?string
    {
        $name = strtolower($name);
        if (isset($this->headers[$name])) {
            return $this->headers[$name];
        } else {
            return $default;
        }
    }

    /**
     * Return the encoding of the data.
     */
    public function encoding(): string
    {
        /** @var string */
        $content_type = $this->header('content-type', '');
        $is_html = str_contains($content_type, 'text/html');
        $charset = self::extractCharsetFromContentType($content_type);

        if ($charset) {
            $encoding = $charset;
        } elseif ($this->data) {
            $encoding = $this->encodingFromData($this->data, $is_html);
        } else {
            $encoding = 'utf-8';
        }

        // Don't trust websites that declare "iso-8859-1": it should be treated
        // as "windows-1252" according to HTML5 spec!
        // See https://en.wikipedia.org/wiki/Windows-1252
        // Also https://encoding.spec.whatwg.org/#names-and-labels
        if ($is_html && strtolower($encoding) === 'iso-8859-1') {
            $encoding = 'windows-1252';
        }

        return strtolower($encoding);
    }

    /**
     * @param non-empty-string $data
     */
    private function encodingFromData(string $data, bool $is_html): string
    {
        $data = mb_substr($data, 0, 5000); // look only in the first 5000 characters

        $result = preg_match(
            '/^\s*<\?xml\s+(?:(?:.*?)\s)?encoding=[\'"](?P<encoding>.+?)[\'"]/i',
            $data,
            $matches
        );

        if ($result) {
            // The document declares a XML encoding.
            return $matches['encoding'];
        }

        if (!$is_html) {
            // The document isn't declared as HTML, return UTF-8 by default.
            return 'utf-8';
        }

        $dom = Dom::fromText($data);

        $node_charset = $dom->select('//meta/attribute::charset');
        if ($node_charset) {
            // The HTML document declares a meta charset attribute.
            return $node_charset->text();
        }

        $node_http_equiv = $dom->select('//meta[@http-equiv = "Content-Type"]/attribute::content');
        if ($node_http_equiv) {
            $charset = self::extractCharsetFromContentType($node_http_equiv->text());
            if ($charset) {
                // The HTML document declares a meta http-equiv attribute and a charset.
                return $charset;
            }
        }

        return 'utf-8';
    }

    /**
     * Return the data encoded in UTF-8.
     *
     * SpiderBits does its best to convert the data to actual utf8. It gets the
     * encoding from the Content-Type header and/or, for HTML, from the meta
     * tags.
     *
     * The C1 control characters are replaced by the characters having the
     * same code in Windows-1252: if these characters are present in a UTF-8
     * response, it most probably means that Windows-1252 has been encoded to
     * UTF-8 as if it was ISO-8859-1.
     *
     * If the content fails to be decoded, an empty string is returned.
     */
    public function utf8Data(): string
    {
        try {
            $data = mb_convert_encoding($this->data, 'utf-8', $this->encoding());
        } catch (\ValueError) {
            $data = mb_convert_encoding($this->data, 'utf-8', 'utf-8');
        }

        if (!$data) {
            return '';
        }

        return strtr($data, self::C1_CONTROLS_TO_WINDOWS_1252);
    }

    /**
     * Parse the raw headers (i.e. as a string) and return corresponding array
     * where keys are fields names and values are fields contents.
     *
     * The fields names are lowercased. Multiple fields with the same name are
     * combined into a single field with values seperated by commas.
     *
     * @see https://tools.ietf.org/html/rfc2616
     *
     * @return string[]
     */
    public static function parseHeaders(string $raw_headers): array
    {
        $headers = [];

        $raw_fields = preg_split('/\R/', $raw_headers);
        if ($raw_fields === false) {
            return [];
        }

        foreach ($raw_fields as $raw_field) {
            $exploded_field = explode(':', $raw_field, 2);
            if (count($exploded_field) < 2) {
                // this is most probably the status-line or an empty line
                continue;
            }

            $field_name = strtolower($exploded_field[0]);
            $field_content = trim($exploded_field[1]);
            if (isset($headers[$field_name])) {
                $headers[$field_name] .= ', ' . $field_content;
            } else {
                $headers[$field_name] = $field_content;
            }
        }

        return $headers;
    }

    /**
     * Return the charset contained in the given content type header, if any.
     */
    public static function extractCharsetFromContentType(string $content_type): ?string
    {
        $result = preg_match('/charset=(?P<charset>[\w\-\."]+)/i', $content_type, $matches);

        if ($result !== 1) {
            return null;
        }

        $charset = $matches['charset'];
        return trim($charset, '"');
    }

    /**
     * Returns the date after which the response is considered as stale.
     *
     * The expiration duration is calculated based on HTTP headers of the
     * response. When the server asks to wait with a Retry-After header (429
     * and 503 responses), this header takes precedence over the cache headers.
     *
     * @see https://httpwg.org/specs/rfc9111.html
     * @see https://httpwg.org/specs/rfc9110.html#field.retry-after
     */
    public function getRetryAfter(
        int $default_duration = 60 * 60,
        int $min_duration = 60 * 15,
        int $max_duration = 60 * 60 * 24 * 7,
    ): \DateTimeImmutable {
        $age = $this->header('Age', '0');
        $expires = $this->header('Expires', '');
        $retry_after = $this->header('Retry-After');

        $cache_control_directives = $this->getCacheControlDirectives();

        $duration = $default_duration;

        $is_asked_to_wait = in_array($this->status, [429, 503]) && $retry_after !== null;

        if ($is_asked_to_wait) {
            $retry_at = self::parseHttpDate($retry_after);

            if ($retry_at === null) {
                $duration = (int) $retry_after;
            } else {
                $retry_at_timestamp = $retry_at->getTimestamp();
                $now_timestamp = \Minz\Time::now()->getTimestamp();

                $duration = $retry_at_timestamp - $now_timestamp;
            }
        } elseif (isset($cache_control_directives['max-age'])) {
            $max_age = (int) $cache_control_directives['max-age'];
            $age = (int) $age;
            $duration = $max_age - $age;
        } elseif ($expires) {
            $expired_at = self::parseHttpDate($expires);

            $expired_at ??= \Minz\Time::now();

            $expires_timestamp = $expired_at->getTimestamp();
            $now_timestamp = \Minz\Time::now()->getTimestamp();

            $duration = $expires_timestamp - $now_timestamp;
        }

        $duration = max($min_duration, $duration);
        $duration = min($max_duration, $duration);
        return \Minz\Time::fromNow($duration, 'seconds');
    }

    /**
     * Parses the "Cache-Control" HTTP header and returns an array with the
     * different cache directives.
     *
     * @return array<string, string|true>
     */
    public function getCacheControlDirectives(): array
    {
        $directives = [];

        $cache_control = $this->header('Cache-Control', '');
        $cache_control_parts = explode(',', $cache_control);

        foreach ($cache_control_parts as $part) {
            $part = trim($part);

            if (str_contains($part, '=')) {
                [$directive, $value] = explode('=', $part, 2);
            } else {
                $directive = $part;
                $value = true;
            }

            $directive = strtolower($directive);

            $directives[$directive] = $value;
        }

        return $directives;
    }

    /**
     * Parses an HTTP date header.
     */
    public static function parseHttpDate(string $expires): ?\DateTimeImmutable
    {
        $rfc7231_format = 'D, d M Y H:i:s \\G\\M\\T';
        $formats = [
            $rfc7231_format,
            \DateTimeInterface::RFC850,
            // Ignore the ANSI C's asctime() format as obsolete and more
            // difficult to parse.
        ];

        foreach ($formats as $format) {
            $expired_at = \DateTimeImmutable::createFromFormat($format, $expires);

            if ($expired_at) {
                return $expired_at;
            }
        }

        return null;
    }
}
