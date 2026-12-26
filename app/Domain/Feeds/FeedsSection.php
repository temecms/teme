<?php

/**
 * The feed settings, which live in Settings › Home page and lists: how many
 * items each feed holds and whether it carries the full text or the excerpt.
 * Search and social keeps this section as one line pointing there,
 * with no settings of its own. The readers read the Reading group, so a feed
 * carries that group's tag and a change removes it.
 *
 * @package Teme
 * @since   0.7.0-alpha.2
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Feeds;

use App\Domain\Seo\SearchAndSocialSection;
use App\Domain\Settings\ReadingSettingsGroup;
use Teme\Contracts\Settings\Setting;
use Teme\Contracts\Settings\SettingsReader;

final class FeedsSection implements SearchAndSocialSection
{
    public const string ITEMS = 'feed_items';

    public const string CONTENT = 'feed_content';

    public const string FULL = 'full';

    public const string EXCERPT = 'excerpt';

    public function order(): int
    {
        return 600;
    }

    public function key(): string
    {
        return 'feeds';
    }

    public function label(): string
    {
        return 'Feeds';
    }

    /**
     * None: the settings are in Settings › Home page and lists, and this section only points there.
     */
    public function settings(): array
    {
        return [];
    }

    /**
     * The two feed settings as Settings › Home page and lists holds them, after the listing settings.
     *
     * @return list<Setting>
     */
    public static function readingSettings(): array
    {
        return [
            Setting::number(self::ITEMS, 'Items in feeds', 'How many of the newest items each RSS feed holds, from 1 to 100.', '0.1.0')
                ->default(10)->min(1)->max(100)->unit('items'),
            Setting::select(self::CONTENT, 'Feeds show', 'The full text can be read in an RSS feed reader; the excerpt sends readers to the site to read on.', '0.1.0', [
                self::FULL => 'The full text',
                self::EXCERPT => 'The excerpt only',
            ]),
        ];
    }

    /**
     * How many items a feed holds.
     */
    public static function items(): int
    {
        return app(SettingsReader::class)->int(ReadingSettingsGroup::KEY, self::ITEMS);
    }

    /**
     * Whether a feed carries each item's full text; false, only its excerpt.
     */
    public static function fullText(): bool
    {
        return app(SettingsReader::class)->string(ReadingSettingsGroup::KEY, self::CONTENT) === self::FULL;
    }
}
