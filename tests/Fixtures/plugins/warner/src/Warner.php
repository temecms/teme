<?php

declare(strict_types=1);

namespace Tests\Fixtures\Plugins\Warner;

use Teme\Contracts\Content\BeforeSave;
use Teme\Contracts\Content\SaveWarning;
use Teme\Contracts\Hooks\Hooks;
use Teme\Contracts\Plugins\Plugin;

/**
 * A fixture plugin that warns about every save without refusing it. The
 * browser tests enable it to see the warning on the editor's toast.
 */
final class Warner implements Plugin
{
    public function register(Hooks $hooks): void
    {
        $hooks->on(BeforeSave::class, fn (BeforeSave $save): SaveWarning => new SaveWarning('This ad code looks incomplete.'));
    }
}
