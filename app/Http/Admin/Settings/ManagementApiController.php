<?php

/**
 * Settings › Apps and AI assistants (docs/proposals/management-api.md; issue
 * 1880): the switch and the limits, saved through UpdateSettings; the tokens,
 * made by CreateApiKey; and for each token and connected app what it may do,
 * what it did with Undo, and stopping it. A new token's secret is answered as
 * JSON, once, and never reaches the session.
 *
 * @package Teme
 * @since   1.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Http\Admin\Settings;

use App\Domain\ManageApi\Apps\AppAccess;
use App\Domain\ManageApi\ManageApiSettings;
use App\Domain\ManageApi\Operations\ChangeApiKey;
use App\Domain\ManageApi\Operations\CreateApiKey;
use App\Domain\ManageApi\Operations\Input\ChangeApiKeyInput;
use App\Domain\ManageApi\Operations\Input\CreateApiKeyInput;
use App\Domain\ManageApi\Operations\Input\RevokeApiKeyInput;
use App\Domain\ManageApi\Operations\Input\UndoChangeInput;
use App\Domain\ManageApi\Operations\RevokeApiKey;
use App\Domain\ManageApi\Operations\UndoChange;
use App\Domain\ManageApi\Queries\ChangesMade;
use App\Domain\ManageApi\Queries\ManagementApiScreen;
use App\Domain\Settings\Exceptions\StaleSettingsException;
use App\Domain\Settings\Operations\Input\UpdateSettingsInput;
use App\Domain\Settings\Operations\UpdateSettings;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

final class ManagementApiController extends Controller
{
    public function show(Request $request, ManagementApiScreen $screen): Response
    {
        return Inertia::render('settings/management-api', $screen->data($request->user()));
    }

    public function update(Request $request, UpdateSettings $updateSettings): RedirectResponse
    {
        /** @var array<string, mixed> $values */
        $values = array_intersect_key((array) $request->input('values', []), array_flip([ManageApiSettings::ENABLED, ManageApiSettings::PER_MINUTE, ManageApiSettings::CHANGES_PER_HOUR]));

        try {
            $updateSettings->execute(new UpdateSettingsInput(
                group: ManageApiSettings::KEY,
                values: $values,
                reset: [],
                secrets: [],
                expectedVersion: $request->integer('expected_version'),
                actorId: self::person($request),
            ));
        } catch (StaleSettingsException) {
            throw ValidationException::withMessages([
                'expected_version' => __('These settings were changed by someone else while you had them open. Reload the page and try again.'),
            ]);
        }

        return self::done(match (true) {
            ! array_key_exists(ManageApiSettings::ENABLED, $values) => __('Limits saved.'),
            (bool) $values[ManageApiSettings::ENABLED] => __('Apps and AI assistants are on.'),
            default => __('All apps and AI assistants are stopped.'),
        });
    }

    public function store(Request $request, CreateApiKey $create): JsonResponse
    {
        $expires = $request->input('expires_at');

        $made = $create->execute(new CreateApiKeyInput(
            name: (string) $request->input('name', ''),
            userId: (string) $request->input('user_id', ''),
            abilities: AppAccess::abilitiesOf((array) $request->input('may', [])),
            expiresAt: is_string($expires) && $expires !== '' ? $expires : null,
            actorId: self::person($request),
        ));

        return response()->json(['name' => $made->key->name, 'secret' => $made->secret], 201, ['Cache-Control' => 'no-store']);
    }

    /** What a token or a connected app may do from now on. */
    public function change(Request $request, string $key, ChangeApiKey $change): RedirectResponse
    {
        $changed = $change->execute(new ChangeApiKeyInput($key, AppAccess::abilitiesOf((array) $request->input('may', [])), self::person($request)));

        return self::done(__(':app may do this from now on.', ['app' => $changed->name]));
    }

    /** What it did, the newest first. */
    public function changes(Request $request, string $key, ChangesMade $changes): JsonResponse
    {
        $after = $request->query('after');

        return response()->json($changes->of($key, is_string($after) ? $after : null), headers: ['Cache-Control' => 'no-store']);
    }

    public function undo(Request $request, string $change, UndoChange $undo): JsonResponse
    {
        return response()->json(['undone' => $undo->execute(new UndoChangeInput($change, self::person($request)))]);
    }

    public function destroy(Request $request, string $key, RevokeApiKey $revoke): RedirectResponse
    {
        $revoke->execute(new RevokeApiKeyInput($key, self::person($request)));

        return self::done(__('Stopped. It is refused from now on.'));
    }

    private static function done(string $message): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);

        return to_route('settings.management-api');
    }

    private static function person(Request $request): string
    {
        return (string) $request->user()?->getAuthIdentifier();
    }
}
