<?php

/**
 * The providers a plugin declares in `contributes.accountProviders`: a
 * service people can connect an account on, with where to sign in and where
 * its keys are exchanged. Teme keeps the keys; the plugin never sees one.
 *
 * @package Teme
 * @since   1.23.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Accounts;

use App\Domain\Plugins\HostPattern;
use App\Domain\Plugins\Manifest;

final class DeclaredAccountProviders
{
    /** A provider's key. */
    public const string KEY = '/^[a-z][a-z0-9-]{1,31}$/D';

    /** At most this many providers a plugin declares. */
    public const int MOST = 5;

    /** At most this many scopes a provider asks for. */
    public const int MOST_SCOPES = 20;

    /** One scope: what the service names it. */
    public const string SCOPE = '/^[A-Za-z0-9:._\/-]{1,80}$/D';

    /** A path on the person's server. */
    private const string PATH = '/^\/[A-Za-z0-9\/_.~%-]{0,198}$/D';

    /**
     * The providers the plugin declares, those whose shape is right.
     *
     * @return list<AccountProvider>
     */
    public static function of(Manifest $manifest): array
    {
        $raw = $manifest->contributes()['accountProviders'] ?? null;

        if (! is_array($raw) || ! array_is_list($raw) || self::errors($raw) !== []) {
            return [];
        }

        $providers = [];

        foreach ($raw as $item) {
            /** @var array<string, mixed> $item */
            $profile = is_array($item['profile'] ?? null) ? $item['profile'] : [];

            $providers[] = new AccountProvider(
                key: (string) $item['key'],
                name: (string) $item['name'],
                signIn: (string) $item['signIn'],
                authorizeUrl: (string) $item['authorizeUrl'],
                tokenUrl: (string) $item['tokenUrl'],
                scopes: array_values(array_map(strval(...), (array) ($item['scopes'] ?? []))),
                refresh: (bool) ($item['refresh'] ?? false),
                serverField: (bool) ($item['serverField'] ?? false),
                apiBase: isset($item['apiBase']) ? (string) $item['apiBase'] : null,
                profileUrl: isset($profile['url']) ? (string) $profile['url'] : null,
                profileLabel: isset($profile['label']) ? (string) $profile['label'] : null,
                profileHandle: isset($profile['handle']) ? (string) $profile['handle'] : null,
                registration: (string) ($item['registration'] ?? AccountProvider::KEYS),
                registrationUrl: isset($item['registrationUrl']) ? (string) $item['registrationUrl'] : null,
                owner: $manifest->code(),
            );
        }

        return $providers;
    }

    /**
     * Returns why the declared providers can't be used, or nothing when they can.
     *
     * @return list<string>
     */
    public static function errors(mixed $providers): array
    {
        if (! is_array($providers) || ! array_is_list($providers) || $providers === [] || count($providers) > self::MOST) {
            return [__('A plugin declares 1 to 5 account providers.')];
        }

        $errors = [];
        $keys = [];

        foreach ($providers as $provider) {
            if (! is_array($provider)) {
                $errors[] = __('Each account provider is an object.');

                continue;
            }

            $key = $provider['key'] ?? null;

            if (! is_string($key) || preg_match(self::KEY, $key) !== 1 || in_array($key, $keys, true) || $key === AccountProviders::MASTODON) {
                $errors[] = __('An account provider needs a key of 2 to 32 lower-case letters, digits and hyphens, starting with a letter, no two alike, and not one Teme has.');
            } else {
                $keys[] = $key;
            }

            $name = $provider['name'] ?? null;

            if (! is_string($name) || trim($name) === '' || mb_strlen($name) > 40) {
                $errors[] = __('An account provider needs a name of 1 to 40 characters.');
            }

            if (! in_array($provider['signIn'] ?? null, [AccountProvider::OAUTH2, AccountProvider::OAUTH2_PKCE], true)) {
                $errors[] = __('An account provider signs in with oauth2 or oauth2-pkce.');
            }

            $scopes = $provider['scopes'] ?? [];

            if (! is_array($scopes) || ! array_is_list($scopes) || count($scopes) > self::MOST_SCOPES || array_filter($scopes, fn (mixed $scope): bool => ! is_string($scope) || preg_match(self::SCOPE, $scope) !== 1) !== []) {
                $errors[] = __('An account provider asks for at most 20 scopes, each the service’s own name for it.');
            }

            foreach (['refresh', 'serverField'] as $flag) {
                if (array_key_exists($flag, $provider) && ! is_bool($provider[$flag])) {
                    $errors[] = __('An account provider’s :flag is true or false.', ['flag' => $flag]);
                }
            }

            $onServer = ($provider['serverField'] ?? false) === true;
            $profile = $provider['profile'] ?? null;

            foreach (['authorizeUrl', 'tokenUrl'] as $field) {
                if (! self::addressIsRight($provider[$field] ?? null, $onServer)) {
                    $errors[] = $onServer
                        ? __('An account provider’s :field is a path on the person’s server, starting with a slash.', ['field' => $field])
                        : __('An account provider’s :field is an https address with no port, name or password.', ['field' => $field]);
                }
            }

            if ($onServer) {
                if (array_key_exists('apiBase', $provider)) {
                    $errors[] = __('An account provider with serverField sends requests to the person’s server, so it has no apiBase.');
                }
            } elseif (! self::addressIsRight($provider['apiBase'] ?? null, false)) {
                $errors[] = __('An account provider without serverField needs an apiBase: the https address its requests go to.');
            }

            $registration = $provider['registration'] ?? AccountProvider::KEYS;

            if (! in_array($registration, [AccountProvider::KEYS, AccountProvider::DYNAMIC], true)) {
                $errors[] = __('An account provider’s registration is keys or dynamic.');
            } elseif ($registration === AccountProvider::DYNAMIC && ! self::addressIsRight($provider['registrationUrl'] ?? null, $onServer)) {
                $errors[] = __('An account provider with dynamic registration needs a registrationUrl in the same form as its tokenUrl.');
            } elseif ($registration === AccountProvider::KEYS && array_key_exists('registrationUrl', $provider)) {
                $errors[] = __('An account provider has a registrationUrl only with dynamic registration.');
            }

            if ($profile !== null) {
                if (! is_array($profile) || array_is_list($profile) || array_diff(array_keys($profile), ['url', 'label', 'handle']) !== []
                    || ! self::addressIsRight($profile['url'] ?? null, $onServer)
                    || ! is_string($profile['label'] ?? null) || trim($profile['label']) === '' || mb_strlen($profile['label']) > 100
                    || ! is_string($profile['handle'] ?? null) || trim($profile['handle']) === '' || mb_strlen($profile['handle']) > 100) {
                    $errors[] = __('An account provider’s profile holds a url, and a label and a handle written as templates such as {name} and @{acct}@{server}.');
                }
            }
        }

        return $errors;
    }

    /**
     * Whether $address is a path on the person's server, or an https address.
     */
    private static function addressIsRight(mixed $address, bool $onServer): bool
    {
        if (! is_string($address)) {
            return false;
        }

        if ($onServer) {
            return preg_match(self::PATH, $address) === 1 && ! str_starts_with($address, '//');
        }

        $parts = parse_url($address);

        return is_array($parts)
            && ($parts['scheme'] ?? null) === 'https'
            && is_string($parts['host'] ?? null)
            && preg_match(HostPattern::PATTERN, $parts['host']) === 1
            && ! str_starts_with($parts['host'], '*.')
            && array_intersect_key($parts, array_flip(['port', 'user', 'pass', 'query', 'fragment'])) === []
            && strlen($address) <= 300
            && preg_match('/\s/', $address) !== 1;
    }
}
