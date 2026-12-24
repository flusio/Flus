<?php

namespace App;

/**
 * @phpstan-type ConfigurationApplication array{
 *     'support_email': string,
 *     'contact_url': string,
 *     'brand': string,
 *     'cache_path': string,
 *     'media_path': string,
 *     'demo': bool,
 *     'registrations_opened': bool,
 *     'registration_captcha': bool,
 *     'feed_what_is_new': string,
 *     'subscriptions_enabled': bool,
 *     'subscriptions_host': string,
 *     'subscriptions_private_key': string,
 *     'feeds_links_keep_minimum': int,
 *     'feeds_links_keep_maximum': int,
 *     'feeds_links_keep_period': int,
 *     'job_feeds_sync_count': int,
 *     'job_links_sync_count': int,
 *     'cleaner_work_mem': string,
 *     'server_ips': non-empty-string[],
 *     'http_allowed_internal_ips': non-empty-string[],
 *     'cli_locale': string,
 *     'plausible_url': string,
 *     'bileto_url': string,
 *     'bileto_api_token': string,
 *     'password_hash_cost': int,
 *     'mock_host'?: string,
 * }
 *
 * @author Marien Fressinaud <dev@marienfressinaud.fr>
 * @license http://www.gnu.org/licenses/agpl-3.0.en.html AGPL
 */
class Configuration extends \Minz\Configuration
{
    /**
     * @var ConfigurationApplication
     */
    public static array $application;

    public static function isEnvironment(string $environment): bool
    {
        return self::$environment === $environment;
    }

    public static function areRegistrationsOpened(): bool
    {
        return self::$application['registrations_opened'];
    }

    public static function areSubscriptionsEnabled(): bool
    {
        return self::$application['subscriptions_enabled'];
    }

    public static function isDemoEnabled(): bool
    {
        return self::$application['demo'];
    }

    /**
     * Return the URL if it can be used as a public contact link, or an empty
     * string otherwise. Only the http, https and mailto schemes are accepted.
     */
    public static function sanitizeContactUrl(string $url): string
    {
        $url = trim($url);
        $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));

        if (!in_array($scheme, ['http', 'https', 'mailto'])) {
            return '';
        }

        return $url;
    }
}
