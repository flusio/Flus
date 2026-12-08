<?php

namespace App\services;

use App\models;
use App\utils;

/**
 * @phpstan-import-type Options from models\MastodonAccount
 *
 * @author  Marien Fressinaud <dev@marienfressinaud.fr>
 * @license http://www.gnu.org/licenses/agpl-3.0.en.html AGPL
 */
class Mastodon
{
    public const SCOPES = 'write:statuses read:accounts';

    public models\MastodonServer $server;

    private \SpiderBits\Http $http;

    /**
     * Return an HTTP client.
     */
    private static function http(): \SpiderBits\Http
    {
        $http = new \SpiderBits\Http();

        $http->user_agent = utils\UserAgent::get();
        $http->timeout = 10;

        return $http;
    }

    /**
     * Get the Mastodon service for the given host.
     *
     * This method instantiates the service with a MastodonServer.
     * If there is no MastodonServer (i.e. the app is not known by the Mastodon
     * host), it is created.
     *
     * @throws MastodonError
     *     If the app cannot be created on the host.
     */
    public static function get(string $host): self
    {
        $host = rtrim($host, '/');
        $mastodon_server = models\MastodonServer::findBy(['host' => $host]);

        if (!$mastodon_server) {
            $mastodon_server = self::createApp($host);
            $mastodon_server->save();
        }

        return new self($mastodon_server);
    }

    /**
     * Create the app on the Mastodon host, and return the corresponding
     * MastodonServer.
     *
     * @throws MastodonError
     *     If the host fails to respond or returns an error.
     */
    public static function createApp(string $host): models\MastodonServer
    {
        $redirect_uris = \Minz\Url::absoluteFor('mastodon auth');
        $website = \Minz\Url::absoluteFor('home');

        $http = self::http();

        try {
            $response = $http->post($host . '/api/v1/apps', [
                'client_name' => \App\Configuration::$application['brand'],
                'redirect_uris' => $redirect_uris,
                'scopes' => self::SCOPES,
                'website' => $website,
            ]);
        } catch (\SpiderBits\HttpError $e) {
            throw new MastodonError(
                "Mastodon host {$host} failed to respond: {$e->getMessage()}",
                previous: $e,
            );
        }

        if ($response->status !== 200) {
            $data = $response->utf8Data();
            throw new MastodonError(
                "Mastodon host {$host} failed to create app: {$data}"
            );
        }

        $data = json_decode($response->data, true);

        if (
            !is_array($data) ||
            !is_string($data['client_id']) ||
            !is_string($data['client_secret'])
        ) {
            $data = $response->utf8Data();
            throw new MastodonError(
                "Mastodon host {$host} returned invalid JSON: {$data}"
            );
        }

        $client_id = $data['client_id'];
        $client_secret = $data['client_secret'];

        return new models\MastodonServer($host, $client_id, $client_secret);
    }

    /**
     * Instantiate the Mastodon service.
     */
    public function __construct(models\MastodonServer $server)
    {
        $this->server = $server;
        $this->http = self::http();
    }

    /**
     * Return the URL to redirect the user so it can authorize Flus.
     *
     * The state is returned by the Mastodon host when redirecting the user to
     * Flus. It must be checked to make sure that the authorization has been
     * requested by the same user.
     */
    public function authorizationUrl(string $state): string
    {
        $redirect_uri = \Minz\Url::absoluteFor('mastodon auth');

        $url = $this->server->host . '/oauth/authorize';
        $query = http_build_query([
            'client_id' => $this->server->client_id,
            'scope' => self::SCOPES,
            'redirect_uri' => $redirect_uri,
            'response_type' => 'code',
            'state' => $state,
        ]);

        return $url . '?' . $query;
    }

    /**
     * Get an access token for a user.
     *
     * @throws MastodonError
     *     If the host fails to respond or returns an error.
     */
    public function accessToken(string $code): string
    {
        $redirect_uri = \Minz\Url::absoluteFor('mastodon auth');

        $host = $this->server->host;
        $endpoint = $host . '/oauth/token';

        try {
            $response = $this->http->post($endpoint, [
                'client_id' => $this->server->client_id,
                'client_secret' => $this->server->client_secret,
                'redirect_uri' => $redirect_uri,
                'code' => $code,
                'grant_type' => 'authorization_code',
                'scope' => self::SCOPES,
            ]);
        } catch (\SpiderBits\HttpError $e) {
            throw new MastodonError(
                "Mastodon host {$host} failed to respond: {$e->getMessage()}",
                previous: $e,
            );
        }

        if ($response->status !== 200) {
            $data = $response->utf8Data();
            throw new MastodonError(
                "Mastodon host {$host} failed to return access token: {$data}"
            );
        }

        $data = json_decode($response->data, true);

        if (
            !is_array($data) ||
            !is_string($data['access_token'] ?? null)
        ) {
            $data = $response->utf8Data();
            throw new MastodonError(
                "Mastodon host {$host} returned invalid JSON: {$data}"
            );
        }

        return $data['access_token'];
    }

    /**
     * Get the username of the account.
     *
     * @throws MastodonError
     *     If the host fails to respond or returns an error.
     */
    public function getUsername(models\MastodonAccount $account): string
    {
        $host = $this->server->host;
        $endpoint = $host . '/api/v1/accounts/verify_credentials';

        try {
            $response = $this->http->get($endpoint, [], [
                'headers' => [
                    'Authorization' => "Bearer {$account->access_token}",
                ],
            ]);
        } catch (\SpiderBits\HttpError $e) {
            throw new MastodonError(
                "Mastodon host {$host} failed to respond: {$e->getMessage()}",
                previous: $e,
            );
        }

        if ($response->status !== 200) {
            $data = $response->utf8Data();
            throw new MastodonError(
                "Mastodon host {$host} failed to verify credentials: {$data}"
            );
        }

        $data = json_decode($response->data, true);

        if (
            !is_array($data) ||
            !is_string($data['username'] ?? null)
        ) {
            $data = $response->utf8Data();
            throw new MastodonError(
                "Mastodon host {$host} returned invalid JSON: {$data}"
            );
        }

        $hostname = parse_url($host, PHP_URL_HOST);
        return $data['username'] . '@' . $hostname;
    }

    /**
     * Post a status to the given account.
     *
     * It returns true if the status has already been posted.
     *
     * @throws MastodonInvalidAccessTokenError
     *     If the host rejects the access token of the account.
     * @throws MastodonError
     *     If the host returns any other error.
     */
    public function postStatus(models\MastodonStatus $status): bool
    {
        if ($status->isPosted()) {
            return true;
        }

        $account = $status->account();

        $parameters = [
            'visibility' => 'public',
            'status' => $status->content,
        ];

        $reply_to = $status->replyTo();
        if ($reply_to) {
            $parameters['in_reply_to_id'] = $reply_to->status_id;
        }

        $host = $this->server->host;
        $endpoint = $host . '/api/v1/statuses';

        try {
            $response = $this->http->post($endpoint, $parameters, [
                'headers' => [
                    'Authorization' => "Bearer {$account->access_token}",
                    'Idempotency-Key' => $status->id,
                ]
            ]);
        } catch (\SpiderBits\HttpError $e) {
            throw new MastodonError(
                "Mastodon host {$host} failed to respond: {$e->getMessage()}",
                previous: $e,
            );
        }

        $success = $response->success;

        if ($success) {
            $json = json_decode($response->data, associative: true);

            if (is_array($json) && is_string($json['id'] ?? '')) {
                $status->status_id = $json['id'] ?? '';
            }
            $status->posted_at = \Minz\Time::now();
            $status->save();
        } elseif ($response->status === 401) {
            $data = $response->utf8Data();
            throw new MastodonInvalidAccessTokenError(
                "Mastodon host {$host} rejected the access token: {$data}"
            );
        } else {
            $data = $response->utf8Data();
            throw new MastodonError(
                "Mastodon host {$host} returned error: {$data}"
            );
        }

        return $success;
    }

    /**
     * Post a thread of statuses where the given status is the first of the thread.
     *
     * @throws MastodonError
     *     If the given status is a reply to another status.
     */
    public function postThread(models\MastodonStatus $first_status): bool
    {
        if ($first_status->isReply()) {
            throw new MastodonError("Mastodon status {$first_status->id} is not the first status of its thread.");
        }

        $result = $this->postStatus($first_status);
        $next_status = $first_status->reply();

        while ($next_status !== null) {
            $result = $result && $this->postStatus($next_status);
            $next_status = $next_status->reply();
        }

        return $result;
    }

    /**
     * Return the max number of characters for the statuses of this server.
     *
     * @throws MastodonError
     *     If the host fails to respond or returns an error.
     */
    public function getServerMaxCharacters(): int
    {
        $host = $this->server->host;

        try {
            $response = $this->http->get($host . '/api/v2/instance');

            if (!$response->success) {
                // Older servers don't implement the v2 of the endpoint.
                $response = $this->http->get($host . '/api/v1/instance');
            }
        } catch (\SpiderBits\HttpError $e) {
            throw new MastodonError(
                "Mastodon host {$host} failed to respond: {$e->getMessage()}",
                previous: $e,
            );
        }

        if (!$response->success) {
            $data = $response->utf8Data();
            throw new MastodonError("Mastodon host {$host} returned error: {$data}");
        }

        $json = json_decode($response->data, associative: true);

        if (!is_array($json)) {
            $data = $response->utf8Data();
            throw new MastodonError("Mastodon host {$host} returned invalid JSON: {$data}");
        }

        $configuration = $json['configuration'] ?? [];

        if (!is_array($configuration)) {
            $configuration = [];
        }

        $statuses_configuration = $configuration['statuses'] ?? [];

        if (!is_array($statuses_configuration)) {
            $statuses_configuration = [];
        }

        $max_characters = $statuses_configuration['max_characters'] ?? 500;

        if (!is_int($max_characters)) {
            $max_characters = 500;
        }

        return $max_characters;
    }
}
