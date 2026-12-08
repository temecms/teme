<?php

declare(strict_types=1);

namespace Tests\Fixtures\Plugins\ImporterReporting;

use Teme\Contracts\Hooks\Hooks;
use Teme\Contracts\Plugins\Plugin;

/**
 * A fixture plugin whose importer reports how it took its options.
 */
final class ReportingImporterPlugin implements Plugin
{
    public function register(Hooks $hooks): void {}
}
