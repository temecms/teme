<?php

/**
 * One service an account can be connected on: where to sign in, where its
 * keys are exchanged, what to ask for, and where its requests go. Core
 * declares some, and plugins declare more in `contributes.accountProviders`.
 *
 * @package Teme
 * @since   1.23.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Accounts;

use InvalidArgumentException;

final readonly class AccountProvider
{
    /** Sign in by sending the person to the service, with the site's own app key and secret. */
    public const string OAUTH2 = 'oauth2';

    /** The same, with a proof key, so the secret is optional. */
    public const string OAUTH2_PKCE = 'oauth2-pkce';

    /** The site owner keeps the app's client id and secret under App keys. */
    public const string KEYS = 'keys';

    /** Teme registers the app on the service itself, once for each server. */
    public const string DYNAMIC = 'dynamic';

    /** What `core` owns. */
    public const string CORE = 'core';

    /**
     * @param  string  $key  the provider's id, such as mastodon
     * @param  string  $name  what people read, such as Mastodon
     * @param  string  $signIn  OAUTH2 or OAUTH2_PKCE
     * @param  string  $authorizeUrl  where the person signs in: absolute, or a path on the person's server when $serverField
     * @param  string  $tokenUrl  where the code is exchanged for a key, in the same form
     * @param  list<string>  $scopes  what Teme asks the service for
     * @param  bool  $refresh  whether the key expires and is renewed with a renewal key
     * @param  bool  $serverField  whether the person names their own server, as Mastodon needs
     * @param  string|null  $apiBase  where requests go when there is no server: an absolute https address
     * @param  string|null  $profileUrl  who is signed in, asked once after connecting: absolute, or a path on the server
     * @param  string|null  $profileLabel  a template over that answer for the account's name, such as {display_name}
     * @param  string|null  $profileHandle  a template for its handle, such as @{acct}@{server}
     * @param  string  $registration  KEYS, or DYNAMIC when Teme registers its app on the service itself
     * @param  string|null  $registrationUrl  where an app is registered: absolute, or a path on the server
     * @param  bool  $registrationForm  whether the registration is sent as a form (Mastodon's own) rather than as JSON (RFC 7591)
     * @param  string  $owner  CORE, or the plugin's code that declared it
     */
    public function __construct(
        public string $key,
        public string $name,
        public string $signIn,
        public string $authorizeUrl,
        public string $tokenUrl,
        public array $scopes,
        public bool $refresh = false,
        public bool $serverField = false,
        public ?string $apiBase = null,
        public ?string $profileUrl = null,
        public ?string $profileLabel = null,
        public ?string $profileHandle = null,
        public string $registration = self::KEYS,
        public ?string $registrationUrl = null,
        public bool $registrationForm = false,
        public string $owner = self::CORE,
    ) {}

    /**
     * Whether Teme registers its own app on the service.
     */
    public function registersItself(): bool
    {
        return $this->registration === self::DYNAMIC && $this->registrationUrl !== null;
    }

    /**
     * The address where an app is registered on this server.
     */
    public function registrationFor(?string $server): string
    {
        return $this->resolve((string) $this->registrationUrl, $server);
    }

    /**
     * Whether the sign-in uses a proof key.
     */
    public function usesPkce(): bool
    {
        return $this->signIn === self::OAUTH2_PKCE;
    }

    /**
     * The address of the sign-in page for this server.
     *
     * @throws InvalidArgumentException when the provider needs a server and none is given
     */
    public function authorizeFor(?string $server): string
    {
        return $this->resolve($this->authorizeUrl, $server);
    }

    /**
     * The address where the code is exchanged for a key.
     */
    public function tokenFor(?string $server): string
    {
        return $this->resolve($this->tokenUrl, $server);
    }

    /**
     * The address that tells who is signed in, or null when the provider has none.
     */
    public function profileFor(?string $server): ?string
    {
        return $this->profileUrl === null ? null : $this->resolve($this->profileUrl, $server);
    }

    /**
     * The address requests to this account go to, without a path.
     */
    public function baseFor(?string $server): string
    {
        if ($this->serverField) {
            return 'https://'.$this->serverOrFail($server);
        }

        return rtrim((string) $this->apiBase, '/');
    }

    /**
     * Fills a template such as @{acct}@{server} from an answer and a server.
     *
     * @param  array<string, mixed>  $answer
     */
    public static function fill(string $template, array $answer, ?string $server): string
    {
        return (string) preg_replace_callback('/\{([a-z_][a-z0-9_.]*)\}/i', function (array $found) use ($answer, $server): string {
            if ($found[1] === 'server') {
                return (string) $server;
            }

            $value = $answer;

            foreach (explode('.', $found[1]) as $part) {
                if (! is_array($value) || ! array_key_exists($part, $value)) {
                    return '';
                }

                $value = $value[$part];
            }

            return is_scalar($value) ? (string) $value : '';
        }, $template);
    }

    private function resolve(string $address, ?string $server): string
    {
        return $this->serverField ? 'https://'.$this->serverOrFail($server).$address : $address;
    }

    private function serverOrFail(?string $server): string
    {
        if ($server === null || $server === '') {
            throw new InvalidArgumentException($this->name.' needs the name of the person’s server.');
        }

        return $server;
    }
}
