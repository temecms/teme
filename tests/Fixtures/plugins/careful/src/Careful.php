<?php

declare(strict_types=1);

namespace Tests\Fixtures\Plugins\Careful;

use Teme\Contracts\Content\ContentPublished;
use Teme\Contracts\Hooks\Hooks;
use Teme\Contracts\Plugins\Plugin;
use Teme\Contracts\Settings\SettingsReader;
use Teme\Contracts\Support\RequestMemo;

/**
 * Holds only its doors, asks the settings each time, and remembers a value
 * only until the request ends.
 */
final readonly class Careful implements Plugin
{
    private const string GROUP = 'general';

    public function __construct(
        private SettingsReader $settings,
        private RequestMemo $memo,
    ) {}

    public function register(Hooks $hooks): void
    {
        $hooks->on(ContentPublished::class, function (ContentPublished $published): void {
            $title = $this->memo->remember('title', fn (): string => $this->settings->string(self::GROUP, 'site_title'));
            $this->memo->remember('last:'.$published->item->id, static fn (): string => $title);
        });
    }
}
