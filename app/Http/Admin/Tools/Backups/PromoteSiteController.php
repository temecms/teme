<?php

/**
 * Explains the second restore and asks the administrator for a fresh password.
 *
 * @package Teme
 * @since   2.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Http\Admin\Tools\Backups;

use App\Domain\Backups\Operations\Input\OpenSitePromotionInput;
use App\Domain\Backups\Operations\OpenSitePromotion;
use App\Domain\Backups\SiteMoves;
use App\Domain\Site\SiteCopy;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Inertia\Inertia;
use Inertia\Response;

final class PromoteSiteController extends Controller
{
    public function show(): Response
    {
        abort_unless(SiteCopy::active(), 404);

        return Inertia::render('tools/backups/make-real');
    }

    public function start(Request $request, OpenSitePromotion $open): RedirectResponse
    {
        $form = $request->validate(['current_password' => ['required', 'string', 'max:1024']]);
        $token = $open->execute(new OpenSitePromotionInput((string) $request->user()?->getAuthIdentifier(), $form['current_password']));

        return to_route('first-run.bring.show')->withCookie(Cookie::make(
            SiteMoves::COOKIE,
            $token,
            SiteMoves::COOKIE_MINUTES,
            '/admin/setup/bring',
            secure: true,
            httpOnly: true,
            sameSite: 'strict',
        ));
    }
}
