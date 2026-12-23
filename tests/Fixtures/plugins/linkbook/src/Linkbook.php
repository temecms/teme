<?php

declare(strict_types=1);

namespace Tests\Fixtures\Plugins\Linkbook;

use Teme\Contracts\Admin\HasPluginArea;
use Teme\Contracts\Admin\PluginArea;
use Teme\Contracts\Hooks\Hooks;
use Teme\Contracts\Lists\HasListColumns;
use Teme\Contracts\Plugins\Plugin;

/**
 * A fixture plugin whose pages are a list at the side, whose records are
 * only for reading, and whose list column groups several counts (issues
 * 1185 to 1187). Its area is named after it (issue 1192).
 */
final class Linkbook implements HasListColumns, HasPluginArea, Plugin
{
    public function register(Hooks $hooks): void {}

    public function pluginArea(): PluginArea
    {
        return new LinkbookArea;
    }

    public function listColumns(): array
    {
        return ['links' => new LinksColumn];
    }
}
