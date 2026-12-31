<?php

/**
 * Settings › Email (issue 646): how the site sends email, saved by
 * SaveEmailSettings, and a test of what is on the page; it changes nothing
 * itself. A typed password never reaches the session.
 *
 * @package Teme
 * @since   5.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Http\Admin\Settings;

use App\Domain\Mail\Operations\Input\EmailSettingsInput;
use App\Domain\Mail\Operations\SaveEmailSettings;
use App\Domain\Mail\Queries\EmailScreen;
use App\Domain\Mail\SiteEmail;
use App\Domain\Mail\TestEmail;
use App\Domain\Settings\Exceptions\StaleSettingsException;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

final class EmailSettingsController extends Controller
{
    public function show(Request $request, EmailScreen $screen): Response
    {
        $user = $request->user();
        abort_if($user === null, 403);

        return Inertia::render('settings/email', $screen->data($user));
    }

    public function update(Request $request, SaveEmailSettings $save, SiteEmail $email): RedirectResponse
    {
        try {
            $save->execute(self::input($request));
        } catch (StaleSettingsException) {
            throw ValidationException::withMessages([
                'expected_version' => __('These settings were changed by someone else while you had them open. Reload the page and try again.'),
            ]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => match (true) {
            ! $email->sends() => __('Saved. The site sends no email until it is set up.'),
            ($email->lastTest()['worked'] ?? false) => __('Saved. The site sends its email this way from now on.'),
            default => __('Saved. Send a test to be sure it arrives.'),
        }]);

        return to_route('settings.email');
    }

    public function test(Request $request, TestEmail $test): JsonResponse
    {
        return response()->json($test->send(self::input($request)), 200, ['Cache-Control' => 'no-store']);
    }

    private static function input(Request $request): EmailSettingsInput
    {
        /** @var array<string, mixed> $values */
        $values = Arr::only((array) $request->input('values', []), ['service', 'host', 'port', 'username', 'from_name', 'from_address']);
        $password = $request->input('secrets.password');

        // A refused save flashes the request's input into the session, which is stored as written; a typed password must never be (I-315).
        $request->replace(Arr::except($request->all(), ['secrets']));

        return new EmailSettingsInput($values, is_string($password) && trim($password) !== '' ? trim($password) : null, $request->integer('expected_version'), (string) $request->user()?->getAuthIdentifier());
    }
}
