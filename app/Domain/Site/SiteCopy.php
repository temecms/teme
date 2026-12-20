<?php

/**
 * The restored site's role, recorded in core settings before it opens.
 *
 * @package Teme
 * @since   2.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Site;

use App\Domain\Backups\SiteMoves;
use App\Domain\Settings\SettingsRepository;
use Teme\Contracts\Settings\Setting;
use Teme\Contracts\Settings\SettingsGroup;

final class SiteCopy
{
    public const string GROUP = 'site';

    public const string KEY = 'copy';

    /** Returns whether the restored server is a copy held back for checking. */
    public static function active(): bool
    {
        return app(SettingsRepository::class)->bool(self::GROUP, self::KEY);
    }

    /** Returns whether outside work is held on a copy or during its restore. */
    public static function holdsOutbound(): bool
    {
        return app(SiteMoves::class)->holdsSite() || self::active();
    }

    /** Returns the core settings the restore can change through its own flow. */
    public static function group(): SettingsGroup
    {
        return new SettingsGroup(
            key: self::GROUP,
            label: 'Site role',
            description: 'Whether the restored server is a copy or the real site.',
            section: 'site',
            ability: 'settings.general.manage',
            settings: [Setting::boolean(self::KEY, 'Copy', 'Holds back outbound tasks while the restored site is being checked.', '2.0.0')],
            since: '2.0.0',
            cacheTags: ['*'],
            screen: 'dashboard',
        );
    }
}
