<?php

/**
 * Draws one of a plugin's own admin pages (issue 821) inside the admin's frame: the page's
 * label, its built script and stylesheet with their hashed addresses, and the plugin it
 * belongs to. Pages the plugin doesn't declare, or a plugin that isn't enabled, answer 404.
 *
 * @package Teme
 * @since   next
 * @license MIT
 */

declare(strict_types=1);

namespace App\Http\Admin;

use App\Domain\Plugins\Pages\PluginPages;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

final class PluginPageController
{
    /**
     * The page, drawn by the own-page screen, which mounts the plugin's script.
     */
    public function show(Request $request, string $code, string $page, PluginPages $pages): Response
    {
        $found = $pages->find($code, $page);

        abort_if($found === null, 404);

        abort_if($found['permission'] !== null && ! Gate::allows($found['permission']), 403);

        return Inertia::render('plugins/own-page', [
            'plugin' => ['code' => $code, 'name' => $found['name'], 'label' => $found['pluginLabel']],
            'ownPage' => [
                'id' => $found['id'],
                'label' => $found['label'],
                'icon' => $found['icon'],
                'place' => $found['place'],
                'script' => $found['script'],
                'style' => $found['style'],
            ],
        ]);
    }
}
