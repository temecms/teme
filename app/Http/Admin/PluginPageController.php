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

use App\Domain\Plugins\Pages\DeclaredPages;
use App\Domain\Plugins\Pages\PageItem;
use App\Domain\Plugins\Pages\PluginHomes;
use App\Domain\Plugins\Pages\PluginPages;
use Illuminate\Http\JsonResponse;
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
    public function show(Request $request, string $code, string $page, PluginPages $pages, PluginHomes $homes): Response
    {
        $found = $pages->find($code, $page);

        // A spot of the editor is drawn there, never as a page of its own.
        abort_if($found === null || ! in_array($found['place'], DeclaredPages::MENU, true), 404);
        abort_unless(Gate::allows($found['permission']), 403);

        ['data' => $data, 'failed' => $failed] = $this->read($request, $code, $page, $pages);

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
            // The plugin's one page around it: its tabs, this one open (issue 1758).
            'frame' => $request->user() === null ? null : $homes->frame($code, $request->user(), PluginHomes::pageTab($page)),
            'data' => $data,
            'failed' => $failed,
        ]);
    }

    /**
     * The data a page reads, as JSON, for a spot (issue 1362): with `item`, the item open in the
     * editor, which the person must be allowed to edit; with `media`, the file whose details are open.
     *
     * @since 2.10.0
     */
    public function data(Request $request, string $code, string $page, PluginPages $pages): JsonResponse
    {
        $declared = $pages->declaration($code, $page);

        abort_if($declared === null, 404);
        abort_unless(Gate::allows($declared['permission']), 403);
        abort_if($request->filled('item') && ! PageItem::open($request->string('item')->toString(), $request->user()), 403);
        abort_if($request->filled('media') && ! PageItem::file($request->string('media')->toString()), 404);

        return response()->json($this->read($request, $code, $page, $pages));
    }

    /**
     * What the plugin gives this page; a plugin that throws is contained.
     *
     * @return array{data: array<string, mixed>, failed: bool}
     */
    private function read(Request $request, string $code, string $page, PluginPages $pages): array
    {
        $plugin = $pages->running($code);

        if (! $plugin instanceof HasPluginPages) {
            return ['data' => [], 'failed' => false];
        }

        try {
            return ['data' => $plugin->pageProps($page, new PageRequest(
                personId: (string) $request->user()?->getAuthIdentifier(),
                locale: app()->getLocale(),
                query: $request->query(),
            )), 'failed' => false];
        } catch (Throwable $failure) {
            report($failure);

            return ['data' => [], 'failed' => true];
        }
    }
}
