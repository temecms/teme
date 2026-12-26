<?php

/**
 * The cookie that ties a site move to the browser that opened it, renewed on
 * each visit while that move runs or is half done (issue 1483).
 *
 * @package Teme
 * @since   4.9.6
 * @license MIT
 */

declare(strict_types=1);

namespace App\Http\Admin\Auth;

use App\Domain\Backups\SiteMoves;
use Illuminate\Support\Facades\Cookie;
use SensitiveParameter;
use Symfony\Component\HttpFoundation\Response;

final class MoveCookie
{
    /** Puts the cookie on the response itself: the progress page runs without the queued cookies' middleware. */
    public static function renew(Response $response, SiteMoves $moves, string $id, #[SensitiveParameter] string $token): Response
    {
        if ($moves->mustStayOpen($id)) {
            $response->headers->setCookie(Cookie::make(
                SiteMoves::COOKIE,
                $token,
                SiteMoves::RENEWED_MINUTES,
                '/admin/setup/bring',
                secure: true,
                httpOnly: true,
                sameSite: 'strict',
            ));
        }

        return $response;
    }
}
