<?php

/**
 * The settings the Stackstead driver declares for Settings › Updates.
 *
 * @package Teme
 * @since   1.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\UpdaterStackstead;

use Teme\Contracts\Settings\Setting;

/**
 * The deploy token the driver uses to deploy this site's deploy group on Stackstead. Kept encrypted in the `updates`
 * group; a token set on the server as TEME_STACKSTEAD_TOKEN wins.
 *
 * @since 1.0.0
 */
final class StacksteadSettings
{
    /** The group Settings › Updates keeps it in. */
    public const string GROUP = 'updates';

    /** The key it is kept under. */
    public const string TOKEN = 'stackstead_token';

    /** The variable a server sets it with instead. */
    public const string ENV = 'TEME_STACKSTEAD_TOKEN';

    /**
     * The settings the Stackstead driver declares.
     *
     * @return list<Setting>
     */
    public static function declared(): array
    {
        return [
            Setting::secret(self::TOKEN, 'Stackstead deploy token', 'Lets Teme deploy this site’s deploy group on Stackstead when you update from Tools › Updates. In Stackstead, make a deploy token for the site’s deploy group and paste it here. It is kept encrypted and never shown again. The server can set it instead, as TEME_STACKSTEAD_TOKEN.', 'next')
                ->env(self::ENV),
        ];
    }
}
