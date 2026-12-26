<?php

declare(strict_types=1);

namespace Tests\Fixtures\Plugins\Mapper;

use Teme\Contracts\Admin\HasPluginArea;
use Teme\Contracts\Admin\PluginArea;
use Teme\Contracts\Hooks\Hooks;
use Teme\Contracts\Jobs\JobHandler;
use Teme\Contracts\Jobs\PluginHasJobs;
use Teme\Contracts\Plugins\Plugin;

/**
 * A fixture plugin whose pages are drawn from Teme's ready-made parts.
 */
final class Mapper implements HasPluginArea, Plugin, PluginHasJobs
{
    public function register(Hooks $hooks): void {}

    public function pluginArea(): PluginArea
    {
        return new MapperArea;
    }

    /**
     * @return array<string, JobHandler>
     */
    public function jobs(): array
    {
        return ['translate' => new TranslateHandler];
    }
}
