<?php

/**
 * Settings › Connected accounts, the page where every plugin's accounts on
 * other services are connected, and where the site's own app keys for each
 * provider are kept. The group has no settings of its own: the page is its
 * own, at the group's address, and everything on it is changed through the
 * account Operations.
 *
 * @package Teme
 * @since   1.23.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Accounts;

use Teme\Contracts\Settings\SettingsGroup;

final class ConnectedAccountsGroup
{
    /** The group's key, and the page's address under settings/. */
    public const string KEY = 'connected_accounts';

    /**
     * The group as Settings registers it.
     */
    public static function group(): SettingsGroup
    {
        return new SettingsGroup(
            key: self::KEY,
            label: 'Connected accounts',
            description: 'Accounts on other services that plugins post to or send through. Each plugin lists the ones it uses.',
            section: 'site',
            ability: AccountAccess::MANAGE,
            settings: [],
            since: 'next',
        );
    }
}
