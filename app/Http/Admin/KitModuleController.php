<?php

/**
 * Serves one of the admin's shared modules for a plugin's own pages (issue 821): a small
 * module that hands over the admin's own React, react-dom, JSX runtime, Inertia or kit, so
 * a plugin never bundles a second copy. Anything the admin does not share answers 404.
 *
 * @package Teme
 * @since   1.21.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Http\Admin;

use App\Domain\Plugins\Pages\AdminKit;
use Illuminate\Http\Response;

final class KitModuleController
{
    /**
     * The module, as JavaScript with a long cache life, since its address carries its hash.
     */
    public function __invoke(string $file): Response
    {
        $module = substr($file, 0, -3);
        $shim = str_ends_with($file, '.js') ? AdminKit::shim($module) : null;

        if ($shim === null) {
            return response('', 404);
        }

        return response($shim, 200, [
            'Content-Type' => 'text/javascript; charset=UTF-8',
            'Cache-Control' => 'public, max-age=31536000, immutable',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
