<?php

/**
 * Teme's own requests to the services accounts are connected on: exchanging
 * a sign-in code or a renewal key for keys, asking who is signed in, and
 * sending a plugin's request as an account. Every one goes through the same
 * outbound checks a plugin's http does: https, port 443, a public address,
 * no redirect, a size cap, and only the one host the provider names.
 *
 * @package Teme
 * @since   1.23.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Accounts;

use App\Domain\Plugins\Doors\HostResolver;
use App\Domain\Plugins\Doors\PluginHttp;
use Carbon\CarbonImmutable;
use GuzzleHttp\Psr7\Uri;
use JsonException;
use SensitiveParameter;
use Teme\Contracts\Accounts\OutboundAnswer;
use Teme\Contracts\Accounts\OutboundRequest;
use Teme\Contracts\Http\HostRefused;
use Teme\Contracts\Http\HttpAnswer;
use Teme\Contracts\Http\RequestFailed;
use Throwable;

final readonly class AccountClient
{
    public function __construct(private HostResolver $resolver) {}

    /**
     * Trades a sign-in code for keys.
     *
     * @param  array<string, string>  $app  the site's own app: client_id and, when it has one, client_secret
     *
     * @throws AccountRefusedByService when the service refuses or gives no usable answer
     */
    public function exchangeCode(AccountProvider $provider, ?string $server, #[SensitiveParameter] string $code, string $redirectUri, array $app, ?string $verifier): AccountExchange
    {
        $fields = ['grant_type' => 'authorization_code', 'code' => $code, 'redirect_uri' => $redirectUri, ...$app];

        if ($verifier !== null) {
            $fields['code_verifier'] = $verifier;
        }

        return $this->keys($provider, $server, $fields);
    }

    /**
     * Trades a renewal key for new keys.
     *
     * @param  array<string, string>  $app
     *
     * @throws AccountRefusedByService
     */
    public function renew(AccountProvider $provider, ?string $server, #[SensitiveParameter] string $refreshToken, array $app): AccountExchange
    {
        $exchange = $this->keys($provider, $server, ['grant_type' => 'refresh_token', 'refresh_token' => $refreshToken, ...$app]);

        // A service that gives no new renewal key means the old one still works.
        return $exchange->refreshToken === null ? new AccountExchange($exchange->token, $refreshToken, $exchange->expiresAt) : $exchange;
    }

    /**
     * Registers Teme's app on the server, and returns the client id and the
     * secret the service gives (an empty secret when it gives none).
     *
     * @return array{client_id: string, client_secret: string}
     *
     * @throws AccountRefusedByService when the service refuses or gives no usable answer
     */
    public function register(AccountProvider $provider, ?string $server, string $clientName, string $redirectUri, string $website): array
    {
        $address = $provider->registrationFor($server);
        $scopes = implode(' ', $provider->scopes);

        try {
            $http = $this->http($address);

            if ($provider->registrationForm) {
                $answer = $http->postForm($address, ['client_name' => $clientName, 'redirect_uris' => $redirectUri, 'scopes' => $scopes, 'website' => $website], ['Accept' => 'application/json'], 10);
            } else {
                $body = json_encode(['client_name' => $clientName, 'redirect_uris' => [$redirectUri], 'scope' => $scopes, 'client_uri' => $website, 'grant_types' => ['authorization_code', 'refresh_token'], 'response_types' => ['code']], JSON_THROW_ON_ERROR);
                $answer = $http->postRaw($address, $body, 'application/json', ['Accept' => 'application/json'], 10);
            }
        } catch (HostRefused|RequestFailed|JsonException $failure) {
            throw new AccountRefusedByService($failure->getMessage());
        }

        $made = $answer->status >= 200 && $answer->status < 300 ? $this->decode($answer) : null;
        $id = is_array($made) ? ($made['client_id'] ?? null) : null;
        $secret = is_array($made) ? ($made['client_secret'] ?? '') : '';

        if (! is_string($id) || $id === '' || ! is_string($secret)) {
            throw new AccountRefusedByService(__(':provider didn’t register Teme’s app.', ['provider' => $provider->name]));
        }

        return ['client_id' => $id, 'client_secret' => $secret];
    }

    /**
     * Who is signed in, as the provider's profile templates name them; the
     * provider's own name and no handle when it declares no profile.
     *
     * @return array{label: string, handle: string}
     */
    public function identity(AccountProvider $provider, ?string $server, #[SensitiveParameter] string $token): array
    {
        $address = $provider->profileFor($server);

        if ($address === null || $provider->profileLabel === null || $provider->profileHandle === null) {
            return ['label' => $provider->name, 'handle' => ''];
        }

        try {
            $answer = $this->http($address)->get($address, ['Authorization' => 'Bearer '.$token, 'Accept' => 'application/json'], 10);
            $profile = $answer->status === 200 ? $answer->json() : null;
        } catch (HostRefused|RequestFailed|JsonException) {
            throw new AccountRefusedByService(__(':provider didn’t say who signed in.', ['provider' => $provider->name]));
        }

        if (! is_array($profile)) {
            throw new AccountRefusedByService(__(':provider didn’t say who signed in.', ['provider' => $provider->name]));
        }

        $handle = trim(AccountProvider::fill($provider->profileHandle, $profile, $server));
        $label = trim(AccountProvider::fill($provider->profileLabel, $profile, $server));

        return ['label' => $label === '' ? ($handle === '' ? $provider->name : $handle) : mb_substr($label, 0, 200), 'handle' => mb_substr($handle, 0, 200)];
    }

    /**
     * Sends a plugin's request as the account, signed here.
     *
     * @throws HostRefused when the address may not be reached
     * @throws RequestFailed when the service gives no answer
     */
    public function send(AccountProvider $provider, ?string $server, #[SensitiveParameter] string $token, OutboundRequest $request): OutboundAnswer
    {
        $base = $provider->baseFor($server);
        $url = $base.$request->path;
        $headers = [...$request->headers, 'Authorization' => 'Bearer '.$token];
        $http = $this->http($base);

        $answer = $request->method === 'GET'
            ? $http->get($url, $headers, 10)
            : $http->postRaw($url, (string) $request->body, $request->contentType, $headers, 10);

        return new OutboundAnswer($answer->status, $answer->body, $answer->headers);
    }

    /**
     * @param  array<string, string>  $fields
     */
    private function keys(AccountProvider $provider, ?string $server, array $fields): AccountExchange
    {
        $address = $provider->tokenFor($server);

        try {
            $answer = $this->http($address)->postForm($address, $fields, ['Accept' => 'application/json'], 10);
        } catch (HostRefused|RequestFailed $failure) {
            throw new AccountRefusedByService($failure->getMessage());
        }

        // Too slow or too many requests says to come back later, not that the key is no good (issue 1583).
        $final = $answer->status >= 400 && $answer->status < 500 && ! in_array($answer->status, [408, 429], true);

        if ($answer->status < 200 || $answer->status >= 300) {
            $said = $final ? $this->decode($answer) : null;
            $unknown = is_array($said) && ($said['error'] ?? null) === 'invalid_client';

            throw new AccountRefusedByService(__(':provider didn’t accept the sign-in.', ['provider' => $provider->name]), $final, $unknown);
        }

        $keys = $this->decode($answer);
        $token = is_array($keys) ? ($keys['access_token'] ?? null) : null;

        if (! is_string($token) || $token === '') {
            throw new AccountRefusedByService(__(':provider’s answer had no access key.', ['provider' => $provider->name]));
        }

        $refresh = $keys['refresh_token'] ?? null;
        $seconds = $keys['expires_in'] ?? null;

        return new AccountExchange(
            token: $token,
            refreshToken: is_string($refresh) && $refresh !== '' ? $refresh : null,
            expiresAt: is_numeric($seconds) && (int) $seconds > 0 ? CarbonImmutable::now()->addSeconds((int) $seconds) : null,
        );
    }

    private function decode(HttpAnswer $answer): mixed
    {
        try {
            return $answer->json();
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * The outbound door limited to one address's host.
     */
    private function http(string $address): PluginHttp
    {
        return new PluginHttp([strtolower((new Uri($address))->getHost())], $this->resolver);
    }
}
