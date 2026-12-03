<?php

/**
 * The settings the Dokploy drivers declare for Settings › Updates.
 *
 * @package Teme
 * @since   1.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\UpdaterDokploy;

use Teme\Contracts\Settings\Setting;

/**
 * The Dokploy API key the drivers use to change and deploy this site's service. Kept encrypted, in the `updates`
 * group where earlier releases kept it, so a key already pasted is found; a key set on the server as
 * TEME_DOKPLOY_TOKEN wins.
 */
final class DokploySettings
{
    /** The group Settings › Updates keeps it in. */
    public const string GROUP = 'updates';

    /** The key it is kept under. */
    public const string API_KEY = 'dokploy_api_key';

    /**
     * The settings a Dokploy driver declares.
     *
     * @return list<Setting>
     */
    public static function declared(): array
    {
        return [
            Setting::secret(self::API_KEY, 'Dokploy API key', 'Lets Teme change and deploy this site’s service on Dokploy when you update from Tools › Updates. In Dokploy, open your profile, make an API key, and paste it here. It is kept encrypted and never shown again. The server can set it instead, as TEME_DOKPLOY_TOKEN.', '1.0.0')
                ->env('TEME_DOKPLOY_TOKEN'),
        ];
    }
}
