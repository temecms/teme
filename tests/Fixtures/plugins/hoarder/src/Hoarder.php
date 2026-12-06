<?php

declare(strict_types=1);

namespace Tests\Fixtures\Plugins\Hoarder;

use Teme\Contracts\Head\HasHeadMeta;
use Teme\Contracts\Head\HeadMeta;
use Teme\Contracts\Head\HeadPage;
use Teme\Contracts\Hooks\Hooks;
use Teme\Contracts\Plugins\Plugin;

/**
 * A plugin that breaks the worker-safety standard: a static list, which
 * outlives every request, grows by a copy of each page it is asked about.
 */
final class Hoarder implements HasHeadMeta, Plugin
{
    /** @var list<string> */
    public static array $pages = [];

    public function register(Hooks $hooks): void {}

    /**
     * @return list<HeadMeta>
     */
    public function headMeta(HeadPage $page): array
    {
        self::$pages[] = str_repeat($page->path, 1 + intdiv(40_000, max(1, strlen($page->path))));

        return [HeadMeta::name('pages-kept', (string) count(self::$pages))];
    }
}
