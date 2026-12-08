<?php

/**
 * Regenerate copies on Settings › Media (issue 1012): starting a run, stopping
 * it and carrying a stopped one on, through their Operations. It changes
 * nothing itself.
 *
 * @package Teme
 * @since   next
 * @license MIT
 */

declare(strict_types=1);

namespace App\Http\Admin\Media;

use App\Domain\Jobs\Operations\CancelJob;
use App\Domain\Jobs\Operations\Input\CancelJobInput;
use App\Domain\Media\Models\MediaRegeneration;
use App\Domain\Media\Operations\Input\RegenerateMediaCopiesInput;
use App\Domain\Media\Operations\Input\ResumeMediaRegenerationInput;
use App\Domain\Media\Operations\RegenerateMediaCopies;
use App\Domain\Media\Operations\ResumeMediaRegeneration;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

final class MediaCopiesController extends Controller
{
    public function regenerate(Request $request, RegenerateMediaCopies $regenerate): RedirectResponse
    {
        try {
            $regenerate->execute(new RegenerateMediaCopiesInput(self::actor($request)));
        } catch (ValidationException $refused) {
            return self::told((string) collect($refused->errors())->flatten()->first(), 'error');
        }

        return self::told(__('Regenerating copies. Each image’s copies are cleared and made again as they are asked for.'));
    }

    public function stop(Request $request, CancelJob $cancel): RedirectResponse
    {
        $jobId = MediaRegeneration::query()->orderByDesc('id')->value('tracked_job_id');

        if ($jobId === null) {
            return self::told(__('There is no run to stop.'), 'error');
        }

        try {
            $cancel->execute(new CancelJobInput((string) $jobId, self::actor($request)));
        } catch (ValidationException $refused) {
            return self::told((string) collect($refused->errors())->flatten()->first(), 'error');
        }

        return self::told(__('Stopped. What was done stays done; Carry on picks up from here.'));
    }

    public function resume(Request $request, ResumeMediaRegeneration $resume): RedirectResponse
    {
        $runId = MediaRegeneration::query()->orderByDesc('id')->value('id');

        try {
            $resume->execute(new ResumeMediaRegenerationInput((string) $runId, self::actor($request)));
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

        return redirect()->back(fallback: route('settings.show', ['group' => 'media']));
    }
}
