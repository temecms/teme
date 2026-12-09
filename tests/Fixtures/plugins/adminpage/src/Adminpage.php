<?php

declare(strict_types=1);

namespace Tests\Fixtures\Plugins\Adminpage;

use Teme\Contracts\Hooks\Hooks;
use Teme\Contracts\Plugins\Plugin;

/**
 * Draws one page of its own in the admin.
 */
final class Adminpage implements Plugin
{
    public function register(Hooks $hooks): void
    {
        //
    }

    public function precedence(): string
    {
        return 'plugin';
    }
}
