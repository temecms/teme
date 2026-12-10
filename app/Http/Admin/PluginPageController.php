<?php

/**
 * Draws one of a plugin's own admin pages (issue 821) inside the admin's frame: the page's
 * label, its built script and stylesheet with their hashed addresses, the plugin it belongs
 * to, and the data its plugin gives it. A page is drawn only for a person allowed its
 * permission; one the plugin doesn't declare, or a plugin that isn't enabled, answers 404.
 * A plugin whose data throws is contained: the page says so, and the rest of the admin works.
 *
 * @package Teme
 * @since   1.21.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Http\Admin;

use App\Domain\Plugins\Pages\PluginPages;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use Teme\Contracts\Admin\HasPluginPages;
use Teme\Contracts\Admin\PageRequest;
use Throwable;

final class PluginPageController
{
    /**
     * The page, drawn by the own-page screen, which mounts the plugin's script.
     */
    public function show(Request $request, string $code, string $page, PluginPages $pages): Response
    {
        $found = $pages->find($code, $page);

        abort_if($found === null, 404);
        abort_unless(Gate::allows($found['permission']), 403);

        $data = [];
        $failed = false;
        $plugin = $pages->running($code);

        if ($plugin instanceof HasPluginPages) {
            try {
                $data = $plugin->pageProps($page, new PageRequest(
                    personId: (string) $request->user()?->getAuthIdentifier(),
                    locale: app()->getLocale(),
                    query: $request->query(),
                ));
            } catch (Throwable $failure) {
                report($failure);
                $failed = true;
            }
        }

        return Inertia::render('plugins/own-page', [
            'plugin' => ['code' => $code, 'name' => $found['name'], 'label' => $found['pluginLabel']],
            'ownPage' => [
                'id' => $found['id'],
                'label' => $found['label'],
                'icon' => $found['icon'],
                'place' => $found['place'],
                'script' => $found['script'],
                'style' => $found['style'],
                'actUrl' => '/admin/plugin/'.$code.'/page/'.$page.'/actions/',
                'proposals' => $found['proposals'],
            ],
            'data' => $data,
            'failed' => $failed,
        ]);
    }
}
