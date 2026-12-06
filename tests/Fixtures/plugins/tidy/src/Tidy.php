<?php

declare(strict_types=1);

namespace Tests\Fixtures\Plugins\Tidy;

use Teme\Contracts\Head\HasHeadMeta;
use Teme\Contracts\Head\HeadMeta;
use Teme\Contracts\Head\HeadPage;
use Teme\Contracts\Hooks\Hooks;
use Teme\Contracts\Plugins\Plugin;
use Teme\Contracts\Site\SiteInfo;

/**
 * A plugin that keeps the worker-safety standard: a readonly object holding
 * only what Teme handed its constructor, which asks for what it needs each time.
 */
final readonly class Tidy implements HasHeadMeta, Plugin
{
    public function __construct(private SiteInfo $site) {}

    public function register(Hooks $hooks): void {}

    /**
     * @return list<HeadMeta>
     */
    public function headMeta(HeadPage $page): array
    {
        return [HeadMeta::name('tidy-site', $this->site->name())];
    }
}
