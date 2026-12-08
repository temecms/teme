<?php

declare(strict_types=1);

namespace Tests\Fixtures\Plugins\PitchDesk;

use Teme\Contracts\Hooks\Hooks;
use Teme\Contracts\Plugins\Plugin;

/**
 * A fixture plugin that declares three editorial stages and maps two WordPress statuses to them.
 */
final class PitchDesk implements Plugin
{
    public function register(Hooks $hooks): void {}
}
