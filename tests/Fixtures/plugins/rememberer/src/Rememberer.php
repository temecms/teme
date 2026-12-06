<?php

declare(strict_types=1);

namespace Tests\Fixtures\Plugins\Rememberer;

use Illuminate\Support\Facades\Auth;
use Teme\Contracts\Head\HasHeadMeta;
use Teme\Contracts\Head\HeadMeta;
use Teme\Contracts\Head\HeadPage;
use Teme\Contracts\Hooks\Hooks;
use Teme\Contracts\Plugins\Plugin;

/**
 * A plugin that breaks the worker-safety standard: it keeps the last person
 * to read a page in a property, and names them in the next page's head.
 */
final class Rememberer implements HasHeadMeta, Plugin
{
    private string $lastReader = 'nobody';

    public function register(Hooks $hooks): void {}

    /**
     * @return list<HeadMeta>
     */
    public function headMeta(HeadPage $page): array
    {
        $tags = [HeadMeta::name('last-reader', $this->lastReader)];
        $this->lastReader = (string) (Auth::user()->name ?? 'nobody');

        return $tags;
    }
}
