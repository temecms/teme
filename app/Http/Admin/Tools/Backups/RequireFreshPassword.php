<?php

/**
 * Asks for the password before a page where a recovery key or a credential
 * will be typed (I-2401), by the same window the Operations ask by
 * (security.elevation_minutes), then comes back to the page.
 *
 * @package Teme
 * @since   0.7.0-alpha.2
 * @license MIT
 */

declare(strict_types=1);

namespace App\Http\Admin\Tools\Backups;

use App\Domain\Support\Security\PasswordConfirmation;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final readonly class RequireFreshPassword
{
    public function __construct(private PasswordConfirmation $confirmation) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if ($this->confirmation->counts($request->session(), recent: true)) {
            return $next($request);
        }

        // Fortify's confirmation answers with redirect()->intended().
        $request->session()->put('url.intended', $request->fullUrl());

        return redirect()->route('password.confirm');
    }
}
