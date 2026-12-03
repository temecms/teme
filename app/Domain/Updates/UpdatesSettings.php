<?php

/**
 * The `updates` settings group, Settings › Updates: the settings the chosen host driver declares, such as the address
 * and token the updater uses to change and deploy this site's service. A token is kept encrypted and read by the
 * updater alone; a token set on the server wins. Saving it needs the updates permission and the password given again.
 *
 * @package Teme
 * @since   1.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Updates;

use Teme\Contracts\Settings\Setting;
use Teme\Contracts\Settings\SettingsGroup;

final class UpdatesSettings
{
    public const string GROUP = 'updates';

    /**
     * The group with the settings the chosen driver declares.
     *
     * @param  list<Setting>  $settings
     */
    public static function group(array $settings): SettingsGroup
    {
        return new SettingsGroup(
            key: self::GROUP,
            label: 'Updates',
            description: 'How Teme reaches the platform that runs it, so Tools › Updates can update the site.',
            section: 'site',
            ability: 'updates.manage',
            settings: $settings,
            since: '1.0.0',
            // A token can change and deploy every service its account can reach.
            sensitive: true,
        );
    }
}
