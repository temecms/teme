<?php

declare(strict_types=1);

namespace Tests\Fixtures\Plugins\Gatekeeper;

use Teme\Contracts\Hooks\Hooks;
use Teme\Contracts\Plugins\Plugin;

/**
 * Fixture security plugin for the request gate tests.
 */
final class Gatekeeper implements Plugin
{
    public function register(Hooks $hooks): void {}
}
