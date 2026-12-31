<?php

/**
 * A plugin's settings to and from a file (issue 966): Export settings
 * downloads the file, Import settings answers a preview of what it would
 * change, and Apply saves it through the settings page's own Operation.
 *
 * @package Teme
 * @since   1.20.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Http\Admin\Settings;

use App\Domain\Plugins\PluginAccess;
use App\Domain\Plugins\Transfer\PluginRecordFile;
use App\Domain\Plugins\Transfer\PluginSettingsFile;
use App\Domain\Plugins\Transfer\PluginSettingsRefused;
use App\Domain\Settings\Exceptions\StaleSettingsException;
use App\Domain\Settings\Operations\Input\UpdateSettingsInput;
use App\Domain\Settings\Operations\UpdateSettings;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Turns each request into the file query or the settings Operation; changes nothing itself.
 */
final class PluginSettingsTransferController extends Controller
{
    /**
     * `include` is what the file holds: `settings` (the default), `both` (Settings and records) or `records` (Records only).
     */
    public function export(Request $request, string $code, PluginSettingsFile $file): StreamedResponse|JsonResponse|RedirectResponse
    {
        abort_unless($request->user()?->can(PluginAccess::MANAGE) === true, 403);

        $include = match ($request->string('include')->toString()) {
            'both' => 'both',
            'records' => 'records',
            default => 'settings',
        };

        try {
            $exported = $file->export($code, $include);
            $text = $exported === null ? null : PluginSettingsFile::text($exported);
        } catch (PluginSettingsRefused $refused) {
            if ($request->expectsJson()) {
                return response()->json(['message' => $refused->getMessage()], 422);
            }

            // Export is a link, so the refusal is said on the page it was on.
            Inertia::flash('toast', ['type' => 'error', 'message' => $refused->getMessage()]);

            return redirect()->back();
        }

        abort_if($text === null, 404);

        return response()->streamDownload(
            function () use ($text): void {
                echo $text;
            },
            $include === 'records' ? "{$code}-records.json" : "{$code}-settings.json",
            ['Content-Type' => 'application/json', 'Cache-Control' => 'no-store'],
        );
    }

    public function preview(Request $request, string $code, PluginSettingsFile $file): JsonResponse
    {
        abort_unless($request->user()?->can(PluginAccess::MANAGE) === true, 403);

        $upload = $request->file('file');
        $text = $upload !== null && $upload->isValid() ? (string) file_get_contents($upload->getRealPath()) : $request->string('json')->toString();

        try {
            $preview = $file->preview($code, $text, (string) $request->user()->getAuthIdentifier());
        } catch (PluginSettingsRefused $refused) {
            return response()->json(['message' => $refused->getMessage()], 422);
        }

        return response()->json($preview, 200, ['Cache-Control' => 'no-store']);
    }

    /**
     * Checks everything first, so a refusal writes nothing: the records' permission, the settings' version and the records' stamp. Then the settings save, and each record through SavePluginRecord.
     */
    public function apply(Request $request, string $code, PluginSettingsFile $file, UpdateSettings $update, PluginRecordFile $records): JsonResponse
    {
        abort_unless($request->user()?->can(PluginAccess::MANAGE) === true, 403);

        $actorId = (string) $request->user()->getAuthIdentifier();

        try {
            $preview = $file->preview($code, $request->string('json')->toString(), $actorId);

            if ($preview['records'] !== null) {
                if ($request->string('records_stamp')->toString() !== $preview['records']['stamp']) {
                    return response()->json(['message' => __('These records were changed by someone else while you had the file open. Choose the file again.')], 409);
                }

                $records->assertWritable($code, $actorId, $preview['records']['writes']);
            }

            if ($preview['hasSettings']) {
                $update->execute(new UpdateSettingsInput(
                    group: "plugin.{$code}",
                    values: $preview['values'],
                    reset: [],
                    secrets: [],
                    expectedVersion: $request->integer('expected_version'),
                    actorId: $actorId,
                    origin: 'human',
                ));
            }

            $saved = $preview['records'] === null ? ['applied' => 0, 'refused' => []] : $records->apply($code, $preview['records']['writes'], $actorId);
        } catch (PluginSettingsRefused $refused) {
            return response()->json(['message' => $refused->getMessage()], 422);
        } catch (StaleSettingsException) {
            return response()->json(['message' => __('These settings were changed by someone else while you had the file open. Choose the file again.')], 409);
        }

        return response()->json(['applied' => count($preview['values']), 'records' => $saved]);
    }
}
