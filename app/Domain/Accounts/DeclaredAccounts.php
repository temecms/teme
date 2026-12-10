<?php

/**
 * The providers whose connected accounts a plugin asks to use, from its
 * manifest's `contributes.accounts`: each a provider, the scopes it needs and
 * a plain sentence on why. Needs accounts.use.
 *
 * @package Teme
 * @since   1.23.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Accounts;

use App\Domain\Plugins\Manifest;

final class DeclaredAccounts
{
    /** At most this many providers a plugin uses. */
    public const int MOST = 10;

    /** The longest reason, in characters. */
    public const int MOST_WHY = 200;

    /**
     * What the plugin asks to use, by provider key: the scopes and the reason.
     *
     * @return array<string, array{scopes: list<string>, why: string}>
     */
    public static function of(Manifest $manifest): array
    {
        $raw = $manifest->contributes()['accounts'] ?? null;

        if (! is_array($raw) || ! array_is_list($raw) || self::errors($raw) !== []) {
            return [];
        }

        $declared = [];

        foreach ($raw as $item) {
            /** @var array<string, mixed> $item */
            $declared[(string) $item['provider']] = [
                'scopes' => array_values(array_map(strval(...), (array) ($item['scopes'] ?? []))),
                'why' => (string) $item['why'],
            ];
        }

        return $declared;
    }

    /**
     * Returns why the declared uses can't be accepted, or nothing when they can.
     *
     * @return list<string>
     */
    public static function errors(mixed $accounts): array
    {
        if (! is_array($accounts) || ! array_is_list($accounts) || $accounts === [] || count($accounts) > self::MOST) {
            return [__('A plugin declares 1 to 10 uses of connected accounts.')];
        }

        $errors = [];
        $seen = [];

        foreach ($accounts as $use) {
            $provider = is_array($use) ? ($use['provider'] ?? null) : null;

            if (! is_string($provider) || preg_match(DeclaredAccountProviders::KEY, $provider) !== 1 || in_array($provider, $seen, true)) {
                $errors[] = __('A use of connected accounts names a provider, and no two alike.');
            } else {
                $seen[] = $provider;
            }

            $why = is_array($use) ? ($use['why'] ?? null) : null;

            if (! is_string($why) || trim($why) === '' || mb_strlen($why) > self::MOST_WHY) {
                $errors[] = __('A use of connected accounts says why in 1 to 200 characters.');
            }

            $scopes = is_array($use) ? ($use['scopes'] ?? []) : [];

            if (! is_array($scopes) || ! array_is_list($scopes) || count($scopes) > DeclaredAccountProviders::MOST_SCOPES || array_filter($scopes, fn (mixed $scope): bool => ! is_string($scope) || preg_match(DeclaredAccountProviders::SCOPE, $scope) !== 1) !== []) {
                $errors[] = __('A use of connected accounts lists at most 20 scopes, each the service’s own name for it.');
            }

            if (is_array($use) && array_diff(array_keys($use), ['provider', 'scopes', 'why']) !== []) {
                $errors[] = __('A use of connected accounts holds only provider, scopes and why.');
            }
        }

        return $errors;
    }
}
