<?php

declare(strict_types=1);

namespace Tests\Fixtures\Plugins\Binder;

use Illuminate\Container\Container;
use Teme\Contracts\Head\HasHeadMeta;
use Teme\Contracts\Head\HeadMeta;
use Teme\Contracts\Head\HeadPage;
use Teme\Contracts\Hooks\Hooks;
use Teme\Contracts\Plugins\Plugin;

/**
 * A plugin that breaks the worker-safety standard: it binds a new name into
 * Laravel's container, which every request shares, for each page it is
 * asked about, so the container holds one more name after every request.
 */
final readonly class Binder implements HasHeadMeta, Plugin
{
    public function register(Hooks $hooks): void {}

    /**
     * @return list<HeadMeta>
     */
    public function headMeta(HeadPage $page): array
    {
        $container = Container::getInstance();
        $container->bind('binder.asked.'.count($container->getBindings()), fn (): int => 1);

        return [HeadMeta::name('bound', 'yes')];
    }
}
