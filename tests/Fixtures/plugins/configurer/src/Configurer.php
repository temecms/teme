<?php

declare(strict_types=1);

namespace Tests\Fixtures\Plugins\Configurer;

use Illuminate\Support\Facades\Config;
use Teme\Contracts\Head\HasHeadMeta;
use Teme\Contracts\Head\HeadMeta;
use Teme\Contracts\Head\HeadPage;
use Teme\Contracts\Hooks\Hooks;
use Teme\Contracts\Plugins\Plugin;

/**
 * A plugin that breaks the worker-safety standard: it changes Laravel's
 * configuration, which every request shares, while answering a request.
 */
final readonly class Configurer implements HasHeadMeta, Plugin
{
    public function register(Hooks $hooks): void {}

    /**
     * @return list<HeadMeta>
     */
    public function headMeta(HeadPage $page): array
    {
        Config::set('configurer.asked', (int) Config::get('configurer.asked', 0) + 1);

        return [HeadMeta::name('configured', 'yes')];
    }
}
