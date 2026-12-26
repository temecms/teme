<?php

/**
 * Plugins › Try the parts (issue 1789): a page is put together from the
 * ready-made parts, drawn as a plugin's page would be, with the PHP to copy. On
 * development sites only; a live site has no such address.
 *
 * @package Teme
 * @since   4.8.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Http\Admin\Dev;

use App\Domain\Plugins\PluginAccess;
use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

final class TryPartsController extends Controller
{
    public function __invoke(): Response
    {
        abort_unless(self::offered(), 404);
        Gate::authorize(PluginAccess::MANAGE);

        return Inertia::render('plugins/try-parts');
    }

    /** Whether this is a site a developer works on. */
    public static function offered(): bool
    {
        return app()->environment(['local', 'testing']);
    }
}
