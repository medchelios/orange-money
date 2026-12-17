<?php

namespace Tmoh\OrangeMoney;

use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory as Http;
use Illuminate\Http\Client\Response;
use Tmoh\OrangeMoney\Exceptions\AuthenticationException;

/**
 * Authenticated HTTP access to the partner API.
 */
class OrangeMoneyClient
{
    private const API_PREFIX = 'om_partner_api/v1';

    private const TOKEN_PATH = 'oauth/v3/token';

    public function __construct(
        private readonly Http $http,
        private readonly Cache $cache,
        private readonly string $baseUrl,
        private readonly string $clientId,
        private readonly string $clientSecret,
        private readonly int $timeout = 30,
    ) {}

    /**
     * @param  array<string, mixed>|null  $body  A body makes it a POST, otherwise a GET.
     *
     * @throws AuthenticationException
     * @throws ConnectionException
     */
    public function send(string $path, ?array $body = null): Response
    {
        $response = $this->request($path, $body, $this->token());

        // A 401 means Orange did not process anything: renewing the token and retrying once is safe.
        if ($response->status() === 401) {
            $this->cache->forget($this->cacheKey());
            $response = $this->request($path, $body, $this->token());
        }

        if ($response->status() === 401) {
            throw new AuthenticationException('Orange rejected the access token.');
        }

        return $response;
    }

    /**
     * @param  array<string, mixed>|null  $body
     */
    private function request(string $path, ?array $body, string $token): Response
    {
        $url = $this->url(self::API_PREFIX.'/'.ltrim($path, '/'));
        $request = $this->http->withToken($token)->acceptJson()->timeout($this->timeout);

        return $body === null ? $request->get($url) : $request->post($url, $body);
    }

    private function token(): string
    {
        $cached = $this->cache->get($this->cacheKey());

        if (is_string($cached)) {
            return $cached;
        }

        try {
            $response = $this->http
                ->withBasicAuth($this->clientId, $this->clientSecret)
                ->acceptJson()
                ->asForm()
                ->timeout($this->timeout)
                ->post($this->url(self::TOKEN_PATH), ['grant_type' => 'client_credentials']);
        } catch (ConnectionException $e) {
            throw new AuthenticationException('Orange could not be reached to get a token.', previous: $e);
        }

        $token = $response->json('access_token');

        if (! $response->successful() || ! is_string($token) || $token === '') {
            throw new AuthenticationException('No access token (HTTP '.$response->status().'). Check the client id and secret.');
        }

        $lifetime = (int) ($response->json('expires_in') ?? 3600);
        $this->cache->put($this->cacheKey(), $token, max(60, $lifetime - 60));

        return $token;
    }

    private function cacheKey(): string
    {
        return 'orange-money:token:'.sha1($this->baseUrl.'|'.$this->clientId);
    }

    private function url(string $path): string
    {
        return rtrim($this->baseUrl, '/').'/'.$path;
    }
}
