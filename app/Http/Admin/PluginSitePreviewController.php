<?php

/**
 * An empty page in the active theme's look, with the plugin's own public
 * stylesheets, which the kit's SitePreview shows in a frame and fills with
 * the plugin's markup (issue 1908). For whoever may open the plugin. It runs
 * no script, and nothing but the admin can frame it.
 *
 * @package Teme
 * @since   5.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Http\Admin;

use App\Domain\Plugins\Pages\PluginHomes;
use App\Domain\Plugins\PluginRegistry;
use App\Domain\Plugins\Styles\DeclaredStyles;
use App\Domain\Plugins\Styles\PluginStyles;
use App\Domain\Plugins\Styles\PluginStyleUsage;
use App\Domain\Site\Policy\PagePolicy;
use App\Http\Admin\Middleware\AdminSecurityHeaders;
use App\Http\Controllers\Controller;
use App\View\Components\Teme\Document;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

final class PluginSitePreviewController extends Controller
{
    public function __invoke(Request $request, string $code, PluginHomes $homes, PluginRegistry $registry, PluginStyleUsage $usage, PluginStyles $styles, PagePolicy $policy): Response
    {
        $user = $request->user();

        abort_if($user === null || $homes->find($code, $user) === null, 403);

        $manifest = array_find($registry->all(), fn ($plugin): bool => $plugin->code === $code)?->manifest;
        $asked = $request->string('output')->toString();
        $usage->start();

        // Every sheet the plugin declares, or the one asked for; a theme that switches one off has it off here too.
        foreach ($manifest === null ? [] : DeclaredStyles::entries($manifest->contributes()) as $style) {
            if ($asked === '' || $style['output'] === $asked) {
                $usage->record($code, $style['output']);
            }
        }

        $document = app(Document::class);
        $view = view('teme::plugin-preview', [
            'document' => $document,
            // A theme's scripts would not run here, so they are not asked for either.
            'assets' => (string) preg_replace('#<script\b[^>]*>.*?</script>|<link\b[^>]*\brel="modulepreload"[^>]*>#is', '', $document->assets),
            'styles' => $styles->links(),
            // The admin's words, not a reader's: no reader sees this page.
            'words' => [
                'title' => __('Preview of the site'),
                'before' => __('This is a sample of an article, so you can see how it looks among the words around it.'),
                'after' => __('The article goes on after it.'),
            ],
        ])->render();

        $request->attributes->set(AdminSecurityHeaders::FRAMED, true);
        $response = new Response($view, headers: [
            'Cache-Control' => 'private, no-store',
            'X-Robots-Tag' => 'noindex',
            // The public pages' own sources, the theme's font hosts among them.
            'Content-Security-Policy' => PagePolicy::forMeta($policy->header($request->getSchemeAndHttpHost()))."; frame-ancestors 'self'",
        ]);
        $response->headers->set('Content-Security-Policy', "script-src 'none'; frame-src 'none'; form-action 'none'", false);

        return $response;
    }
}
