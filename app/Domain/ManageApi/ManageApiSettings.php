<?php

/**
 * The management API's settings group: its own switch, off until an
 * administrator turns it on (I-485), and how many requests a minute one
 * key may make (docs/proposals/management-api.md). Drawn on Settings ›
 * Management API, at the group's own address, and saved through
 * UpdateSettings as the generic form saves any group.
 *
 * @package Teme
 * @since   1.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\ManageApi;

use Teme\Contracts\Settings\Setting;
use Teme\Contracts\Settings\SettingsGroup;
use Teme\Contracts\Settings\SettingsReader;

final class ManageApiSettings
{
    /** The group's key. */
    public const string KEY = 'management_api';

    /** Whether /api/manage/v1 answers. */
    public const string ENABLED = 'enabled';

    /** Requests a minute one key may make. */
    public const string PER_MINUTE = 'per_minute';

    /** Changes an hour one key or one connected app may make (issue 1880). */
    public const string CHANGES_PER_HOUR = 'changes_per_hour';

    /**
     * The group as Settings registers it.
     */
    public static function group(): SettingsGroup
    {
        return new SettingsGroup(
            key: self::KEY,
            label: 'API tokens',
            description: 'Keys for programs that manage the site: create a token, see what each one may do, and revoke it when it is no longer needed.',
            section: 'site',
            ability: ManageApiAccess::ABILITY,
            settings: [
                Setting::boolean(self::ENABLED, 'Turn on the management API', 'Lets outside tools sign in with a token at /api/manage/v1. While it is off, every token is refused.', '1.0.0')
                    ->default(false),
                Setting::number(self::PER_MINUTE, 'Requests a minute per token', 'How many requests one token may make in a minute before it is asked to wait.', '1.0.0')
                    ->default(60)->min(1)->max(1000),
                Setting::number(self::CHANGES_PER_HOUR, 'Changes an hour for each', 'A brake if an AI assistant runs away with itself. It is asked to wait, and you get a notice.', 'next')
                    ->default(200)->min(1)->max(5000),
            ],
            since: '1.0.0',
        );
    }

    /**
     * Whether the management API answers.
     */
    public static function on(): bool
    {
        return app(SettingsReader::class)->bool(self::KEY, self::ENABLED);
    }

    /**
     * Requests a minute one key may make.
     */
    public static function perMinute(): int
    {
        return max(1, app(SettingsReader::class)->int(self::KEY, self::PER_MINUTE));
    }

    /**
     * Changes an hour one key or one connected app may make.
     *
     * @since next
     */
    public static function changesPerHour(): int
    {
        return max(1, app(SettingsReader::class)->int(self::KEY, self::CHANGES_PER_HOUR));
    }
}
