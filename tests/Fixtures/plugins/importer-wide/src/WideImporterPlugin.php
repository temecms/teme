<?php

declare(strict_types=1);

namespace Tests\Fixtures\Plugins\ImporterWide;

use Teme\Contracts\Hooks\Hooks;
use Teme\Contracts\Plugins\Plugin;

/**
 * A fixture plugin that declares more than an export file can give.
 */
final class WideImporterPlugin implements Plugin
{
    public function register(Hooks $hooks): void {}
}
