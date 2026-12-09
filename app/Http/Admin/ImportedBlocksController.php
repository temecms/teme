<?php

/**
 * Convert all for imported plugin blocks (issue 970): starting a run on the
 * import report or the plugin's screen, stopping it and carrying a stopped
 * one on, through their Operations. It changes nothing itself.
 *
 * @package Teme
 * @since   1.21.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Http\Admin;

use App\Domain\Jobs\Operations\CancelJob;
use App\Domain\Jobs\Operations\Input\CancelJobInput;
use App\Domain\Plugins\ImportedBlocks\Queries\ImportedBlockConversionCards;
use App\Domain\Plugins\Operations\ConvertImportedBlocks;
use App\Domain\Plugins\Operations\Input\ConvertImportedBlocksInput;
use App\Domain\Plugins\Operations\Input\ResumeImportedBlockConversionInput;
use App\Domain\Plugins\Operations\ResumeImportedBlockConversion;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

final class ImportedBlocksController extends Controller
{
    public function convert(Request $request, string $code, ConvertImportedBlocks $convert): RedirectResponse
    {
        $data = $request->validate(['kind' => ['required', 'in:block,shortcode'], 'name' => ['required', 'string', 'max:200']]);

        try {
            $convert->execute(new ConvertImportedBlocksInput($code, $data['kind'], $data['name'], self::actor($request)));
        } catch (ValidationException $refused) {
            return self::told((string) collect($refused->errors())->flatten()->first(), 'error');
        }

        return self::told(__('Converting. Each article gets a new revision, so what was there stays in History.'));
    }

    public function stop(Request $request, string $code, CancelJob $cancel): RedirectResponse
    {
        $data = $request->validate(['kind' => ['required', 'in:block,shortcode'], 'name' => ['required', 'string', 'max:200']]);
        $run = ImportedBlockConversionCards::latest($code, $data['kind'], $data['name']);

        if ($run === null || $run->tracked_job_id === null) {
            return self::told(__('There is no run to stop.'), 'error');
        }

        try {
            $cancel->execute(new CancelJobInput((string) $run->tracked_job_id, self::actor($request)));
        } catch (ValidationException $refused) {
            return self::told((string) collect($refused->errors())->flatten()->first(), 'error');
        }

        return self::told(__('Stopped. What was converted stays converted; Carry on picks up from here.'));
    }

    public function resume(Request $request, string $code, ResumeImportedBlockConversion $resume): RedirectResponse
    {
        $data = $request->validate(['kind' => ['required', 'in:block,shortcode'], 'name' => ['required', 'string', 'max:200']]);
        $run = ImportedBlockConversionCards::latest($code, $data['kind'], $data['name']);

        if ($run === null) {
            return self::told(__('There is no stopped run to carry on.'), 'error');
        }

        try {
            $resume->execute(new ResumeImportedBlockConversionInput($run->id, self::actor($request)));
        } catch (ValidationException $refused) {
            return self::told((string) collect($refused->errors())->flatten()->first(), 'error');
        }

        return self::told(__('Carrying on from where it stopped.'));
    }

    private static function actor(Request $request): string
    {
        return (string) $request->user()?->getAuthIdentifier();
    }

    private static function told(string $message, string $type = 'success'): RedirectResponse
    {
        Inertia::flash('toast', ['type' => $type, 'message' => $message]);

        return redirect()->back(fallback: route('plugins.index'));
    }
}
