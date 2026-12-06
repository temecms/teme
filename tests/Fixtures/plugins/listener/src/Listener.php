<?php

declare(strict_types=1);

namespace Tests\Fixtures\Plugins\Listener;

use Illuminate\Support\Facades\Event;
use Teme\Contracts\Head\HasHeadMeta;
use Teme\Contracts\Head\HeadMeta;
use Teme\Contracts\Head\HeadPage;
use Teme\Contracts\Hooks\Hooks;
use Teme\Contracts\Plugins\Plugin;

/**
 * A plugin that breaks the worker-safety standard: it adds a listener to
 * Laravel's events, which every request shares, while answering a request.
 */
final readonly class Listener implements HasHeadMeta, Plugin
{
    public function register(Hooks $hooks): void {}

    /**
     * @return list<HeadMeta>
     */
    public function headMeta(HeadPage $page): array
    {
        Event::listen('listener.page-drawn', function (): void {});

        return [HeadMeta::name('listening', 'yes')];
    }
}
