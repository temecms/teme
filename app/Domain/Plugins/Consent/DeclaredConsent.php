<?php

/**
 * What a plugin's manifest declares under contributes.consent
 * (docs/guides/developers/plugins/consent.md): `{"provider": true}`, which
 * makes it the site's consent provider. Needs site.consent. A bad
 * declaration is refused at enable.
 *
 * @package Teme
 * @since   1.22.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Plugins\Consent;

use Teme\Contracts\Plugins\Capability;

final class DeclaredConsent
{
    /**
     * The problems with what a plugin declared under contributes.consent, or none: an object whose only key
     * is `provider`, true, and the plugin must ask for site.consent (checked when the capabilities are given).
     *
     * @param  array<array-key, mixed>  $contributes
     * @param  list<string>|null  $capabilities
     *
     * @return list<string>
     */
    public static function errors(array $contributes, ?array $capabilities): array
    {
        if (! array_key_exists('consent', $contributes)) {
            return [];
        }

        $consent = $contributes['consent'];

        if (! is_array($consent) || array_keys($consent) !== ['provider'] || $consent['provider'] !== true) {
            return [__('consent must be {"provider": true}.')];
        }

        if ($capabilities !== null && ! in_array(Capability::SiteConsent->value, $capabilities, true)) {
            return [__('The plugin declares itself a consent provider, but it doesn’t ask for :capability.', ['capability' => Capability::SiteConsent->value])];
        }

        return [];
    }

    /**
     * Whether the manifest's contributes declare the plugin a consent provider.
     *
     * @param  array<array-key, mixed>  $contributes
     */
    public static function isProvider(array $contributes): bool
    {
        return is_array($contributes['consent'] ?? null) && ($contributes['consent']['provider'] ?? null) === true;
    }
}
