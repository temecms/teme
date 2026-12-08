<?php

declare(strict_types=1);

namespace Tests\Fixtures\Plugins\Overhear;

use Teme\Contracts\Hooks\Hooks;
use Teme\Contracts\Hooks\PluginHookEvent;
use Teme\Contracts\Plugins\Plugin;

/**
 * A plugin that hears every plugin's announcements and keeps them.
 */
final class OverhearPlugin implements Plugin
{
    /** @var list<PluginHookEvent> */
    public array $heard = [];

    public function register(Hooks $hooks): void
    {
        $hooks->on('plugin:*', function (PluginHookEvent $event): void {
            $this->heard[] = $event;
        });
    }
}
