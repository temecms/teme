<?php

declare(strict_types=1);

namespace Tests\Fixtures\Plugins\Asker;

use Teme\Contracts\Hooks\Hooks;
use Teme\Contracts\Plugins\Plugin;
use Teme\Contracts\Plugins\PluginActions;

/**
 * A plugin that asks another to act: the tests reach the door through it.
 */
final class AskerPlugin implements Plugin
{
    public function __construct(public readonly PluginActions $actions) {}

    public function register(Hooks $hooks): void {}
}
