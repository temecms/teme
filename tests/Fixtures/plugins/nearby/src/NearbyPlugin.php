<?php

declare(strict_types=1);

namespace Tests\Fixtures\Plugins\Nearby;

use Teme\Contracts\Hooks\Hooks;
use Teme\Contracts\Meaning\SiteMeaning;
use Teme\Contracts\Plugins\Plugin;

/**
 * A fixture plugin that asks which published items are closest in meaning.
 */
final class NearbyPlugin implements Plugin
{
    public function __construct(public readonly SiteMeaning $meaning) {}

    public function register(Hooks $hooks): void {}
}
