<?php

declare(strict_types=1);

namespace Tests\Fixtures\Plugins\Tally;

use Teme\Contracts\Admin\HasPluginArea;
use Teme\Contracts\Admin\PluginArea;
use Teme\Contracts\Hooks\Hooks;
use Teme\Contracts\Plugins\Plugin;

/**
 * A fixture plugin whose area says when its data begins and gives each link
 * statistics of its own (issues 891 and 892). The tests set what it answers
 * through TallyArea's statics.
 */
final class Tally implements HasPluginArea, Plugin
{
    public function register(Hooks $hooks): void {}

    public function pluginArea(): PluginArea
    {
        return new TallyArea;
    }
}
