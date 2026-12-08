<?php

declare(strict_types=1);

namespace Tests\Fixtures\Plugins\CardMarks;

use Teme\Contracts\Hooks\Hooks;
use Teme\Contracts\Plugins\Plugin;

/**
 * A fixture plugin that declares settings on the image and gallery cards.
 */
final class CardMarks implements Plugin
{
    public function register(Hooks $hooks): void {}
}
