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
use App\Domain\Plugins\Transfer\PluginSettingsFile;
use App\Domain\Plugins\Transfer\PluginSettingsRefused;
use App\Domain\Settings\Exceptions\StaleSettingsException;
use App\Domain\Settings\Operations\Input\UpdateSettingsInput;
use App\Domain\Settings\Operations\UpdateSettings;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Turns each request into the file query or the settings Operation; changes nothing itself.
 */
final class PluginSettingsTransferController extends Controller
{
    public function export(Request $request, string $code, PluginSettingsFile $file): StreamedResponse
    {
        abort_unless($request->user()?->can(PluginAccess::MANAGE) === true, 403);

        $exported = $file->export($code);

        abort_if($exported === null, 404);

        return response()->streamDownload(
            function () use ($exported): void {
                echo json_encode($exported, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)."\n";
            },
            "{$code}-settings.json",
            ['Content-Type' => 'application/json', 'Cache-Control' => 'no-store'],
        );
    }

    public function preview(Request $request, string $code, PluginSettingsFile $file): JsonResponse
    {
        abort_unless($request->user()?->can(PluginAccess::MANAGE) === true, 403);

        $upload = $request->file('file');
        $text = $upload !== null && $upload->isValid() ? (string) file_get_contents($upload->getRealPath()) : $request->string('json')->toString();

        try {
            $preview = $file->preview($code, $text);
        } catch (PluginSettingsRefused $refused) {
            return response()->json(['message' => $refused->getMessage()], 422);
        }

        return response()->json($preview, 200, ['Cache-Control' => 'no-store']);
    }

    public function apply(Request $request, string $code, PluginSettingsFile $file, UpdateSettings $update): JsonResponse
    {
        abort_unless($request->user()?->can(PluginAccess::MANAGE) === true, 403);

        try {
            $preview = $file->preview($code, $request->string('json')->toString());
            $update->execute(new UpdateSettingsInput(
                group: "plugin.{$code}",
                values: $preview['values'],
                reset: [],
                secrets: [],
                expectedVersion: $request->integer('expected_version'),
                actorId: (string) $request->user()->getAuthIdentifier(),
                origin: 'human',
            ));
        } catch (PluginSettingsRefused $refused) {
            return response()->json(['message' => $refused->getMessage()], 422);
        } catch (StaleSettingsException) {
            return response()->json(['message' => __('These settings were changed by someone else while you had the file open. Choose the file again.')], 409);
        }

        return response()->json(['applied' => count($preview['values'])]);
    }
}
