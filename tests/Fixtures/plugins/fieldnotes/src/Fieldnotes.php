<?php

declare(strict_types=1);

namespace Tests\Fixtures\Plugins\Fieldnotes;

use Teme\Contracts\Content\ContentReader;
use Teme\Contracts\Content\ContentWriter;
use Teme\Contracts\Hooks\Hooks;
use Teme\Contracts\Plugins\Plugin;

/**
 * A plugin that keeps its own fields on posts and pages, and reads and
 * writes them through the content doors.
 */
final class Fieldnotes implements Plugin
{
    public function __construct(
        public readonly ContentReader $reader,
        public readonly ContentWriter $writer,
    ) {}

    public function register(Hooks $hooks): void {}
}
