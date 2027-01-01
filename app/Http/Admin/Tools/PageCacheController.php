<?php

/**
 * Tools › Page cache (I-467): how the page cache is set up and what it
 * holds, clearing all of it or one address, and warming it, each through its
 * Operation. It changes nothing itself.
 *
 * @package Teme
 * @since   0.7.0-alpha.2
 * @license MIT
 */

declare(strict_types=1);

namespace App\Http\Admin\Tools;

use App\Domain\Cache\Operations\ClearPageAddress;
use App\Domain\Cache\Operations\ClearPageCache;
use App\Domain\Cache\Operations\Input\ClearPageAddressInput;
use App\Domain\Cache\Operations\Input\ClearPageCacheInput;
use App\Domain\Cache\Operations\Input\WarmPageCacheInput;
use App\Domain\Cache\Operations\WarmPageCache;
use App\Domain\Cache\Queries\PageCacheScreen;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class PageCacheController extends Controller
{
    public function show(PageCacheScreen $screen): Response
    {
        return Inertia::render('tools/page-cache', $screen->data());
    }

    public function clear(Request $request, ClearPageCache $clear): RedirectResponse
    {
        $clear->execute(new ClearPageCacheInput(self::actor($request)));

        self::told(__('Page cache cleared. Each page is drawn afresh on its next visit.'));

        // From the Tools hub, which then shows it.
        return $request->boolean('stay') ? back() : to_route('tools.page-cache.show');
    }

    public function clearOne(Request $request, ClearPageAddress $clear): RedirectResponse
    {
        /** @var array{path: string, copies: int} $cleared */
        $cleared = $clear->execute(new ClearPageAddressInput($request->string('address')->toString(), self::actor($request)));

        self::told($cleared['copies'] === 0
            ? __('Teme had no saved copy of :address.', ['address' => $cleared['path']])
            : __(':address cleared. It is drawn afresh on its next visit.', ['address' => $cleared['path']]));

        return to_route('tools.page-cache.show');
    }

    public function warm(Request $request, WarmPageCache $warm): RedirectResponse
    {
        $pages = (int) $warm->execute(new WarmPageCacheInput(self::actor($request)));

        self::told(trans_choice('Drawing 1 page now.|Drawing :count pages now.', $pages));

        return to_route('tools.page-cache.show');
    }

    private static function actor(Request $request): string
    {
        return (string) $request->user()?->getAuthIdentifier();
    }

    private static function told(string $message): void
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);
    }
}
