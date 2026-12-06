<?php

declare(strict_types=1);

namespace Tests\Fixtures\Plugins\Scribbler;

use Teme\Contracts\Head\HasHeadMeta;
use Teme\Contracts\Head\HeadMeta;
use Teme\Contracts\Head\HeadPage;
use Teme\Contracts\Hooks\Hooks;
use Teme\Contracts\Plugins\Plugin;

/**
 * A plugin that breaks the worker-safety standard: it writes a property
 * after its constructor, counting the pages it is asked about.
 */
final class Scribbler implements HasHeadMeta, Plugin
{
    private int $asked = 0;

    public function register(Hooks $hooks): void {}

    /**
     * @return list<HeadMeta>
     */
    public function headMeta(HeadPage $page): array
    {
        $this->asked++;

        return [HeadMeta::name('scribbled', 'yes')];
    }
}
