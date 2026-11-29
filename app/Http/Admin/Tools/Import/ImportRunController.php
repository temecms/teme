<?php

/**
 * Starting, stopping, carrying on and catching up a site's import. A start asks for the person's password first (I-1707), and keeps their choices across the confirmation.
 *
 * @package Teme
 * @since   0.7.0-alpha.2
 * @license MIT
 */

declare(strict_types=1);

namespace App\Http\Admin\Tools\Import;

use App\Domain\Import\ImportRunKind;
use App\Domain\Import\Operations\ContinueImportRun;
use App\Domain\Import\Operations\Input\ContinueImportRunInput;
use App\Domain\Import\Operations\Input\StartImportRunInput;
use App\Domain\Import\Operations\Input\StartMediaPassInput;
use App\Domain\Import\Operations\Input\StopImportRunInput;
use App\Domain\Import\Operations\StartImportRun;
use App\Domain\Import\Operations\StartMediaPass;
use App\Domain\Import\Operations\StopImportRun;
use App\Domain\Import\Planning\ImportAnalysis;
use App\Domain\Import\Planning\ImportChoices;
use App\Domain\Import\Queries\ImportScreen;
use App\Domain\Import\Tracking\ImportRunJobs;
use App\Domain\Jobs\Operations\CancelJob;
use App\Domain\Jobs\Operations\Input\CancelJobInput;
use App\Domain\Support\Security\Elevation;
use App\Domain\Support\Security\ElevationRequiredException;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

final class ImportRunController extends Controller
{
    /** The session key the choices are kept under across the password's confirmation, followed by the site's ID. */
    public const string REMEMBERED = 'import.choices.';

    /**
     * Marks a start the password's confirmation interrupted, by source, so
     * the plan carries it on once the person is back.
     *
     * @since 1.4.0
     */
    public const string RESUME = 'import.resume.';

    public function start(Request $request, string $source, ImportScreen $screen, ImportAnalysis $analysis, ImportChoices $choices, StartImportRun $start): RedirectResponse
    {
        $site = $screen->site($source);
        abort_if($site === null, 404);
        $kept = $analysis->kept($source);

        if ($kept === null || ! $kept->reported) {
            return back()->withErrors(['choices' => 'Analyze the site before you start: Teme needs its report.']);
        }

        $fileId = $site['file']['id'] ?? null;
        $chosen = $fileId === null ? $choices->validated($request->all(), $kept) : $choices->validatedFile($request->all(), $kept, $fileId);

        try {
            // The site's export file when it reads from one now, else its companion.
            $start->execute(new StartImportRunInput($source, ImportRunKind::Full, ['pause_ms' => $chosen['pauseMs']], $chosen['choices'], self::actor($request), $fileId));
        } catch (ElevationRequiredException $ask) {
            // Kept across the password's confirmation, so nothing is chosen twice.
            $request->session()->put(self::REMEMBERED.$source, [...$chosen['choices'], 'pause' => $chosen['pauseMs']]);
            $request->session()->put(self::RESUME.$source, ['action' => 'start', 'at' => time()]);

            throw $ask;
        } catch (ValidationException $refused) {
            return self::told((string) $refused->validator->errors()->first(), 'error');
        }

        $request->session()->forget([self::REMEMBERED.$source, self::RESUME.$source]);
        Inertia::flash('toast', ['type' => 'success', 'message' => "Started importing {$site['host']}."]);

        // To the site's page by name, whatever page sent the form, so it opens at the Import step at once.
        return redirect()->route('tools.importer.show', ['source' => $source]);
    }

    public function catchUp(Request $request, string $source, ImportScreen $screen, StartImportRun $start): RedirectResponse
    {
        $site = $screen->site($source);
        abort_if($site === null, 404);
        $with = $screen->catchUpWith($source);
        $actor = self::actor($request);

        try {
            // Nothing finished to catch up from: still ask for the password first, then refuse with a sentence.
            if ($with === null) {
                app(Elevation::class)->ensure(new StartImportRunInput($source, ImportRunKind::CatchUp, [], [], $actor));
                $request->session()->forget(self::RESUME.$source);

                return self::told('Teme has no finished import of this site to catch up from.', 'error');
            }

            $start->execute(new StartImportRunInput($source, ImportRunKind::CatchUp, $with['options'], $with['choices'], $actor));
        } catch (ElevationRequiredException $ask) {
            // So the catch-up starts once the password is confirmed, without a second press.
            $request->session()->put(self::RESUME.$source, ['action' => 'catch-up', 'at' => time()]);

            throw $ask;
        } catch (ValidationException $refused) {
            $request->session()->forget(self::RESUME.$source);

            return self::told((string) $refused->validator->errors()->first(), 'error');
        }

        $request->session()->forget(self::RESUME.$source);

        return self::told("Started a catch-up of {$site['host']}.");
    }

    public function stop(Request $request, string $run, ImportScreen $screen, ImportRunJobs $tracking, CancelJob $cancel, StopImportRun $stop): RedirectResponse
    {
        $source = $screen->sourceOf($run);
        abort_if($source === null, 404);
        $job = $tracking->liveJob($run);

        try {
            // Through its job, whose kind stops the run as whoever asked; directly when it has none.
            if ($job === null) {
                $stop->execute(new StopImportRunInput($run, self::actor($request)));
            } else {
                $cancel->execute(new CancelJobInput($job, self::actor($request)));
            }
        } catch (ValidationException $refused) {
            return self::told((string) $refused->validator->errors()->first(), 'error');
        }

        return self::told('Stopped the import of '.($screen->site($source)['host'] ?? '').'. Carry it on whenever you like: it picks up where it stopped.');
    }

    public function carryOn(Request $request, string $run, ImportScreen $screen, ContinueImportRun $continue): RedirectResponse
    {
        $source = $screen->sourceOf($run);
        abort_if($source === null, 404);

        try {
            $continue->execute(new ContinueImportRunInput($run, self::actor($request)));
        } catch (ElevationRequiredException $ask) {
            // So the run carries on once the password is confirmed, without a second press.
            $request->session()->put(self::RESUME.$source, ['action' => 'carry-on', 'run' => $run, 'at' => time()]);

            throw $ask;
        } catch (ValidationException $refused) {
            $request->session()->forget(self::RESUME.$source);

            return self::told((string) $refused->validator->errors()->first(), 'error');
        }

        $request->session()->forget(self::RESUME.$source);

        return self::told('Carrying on the import of '.($screen->site($source)['host'] ?? '').'.');
    }

    /**
     * Brings the pictures of an import that brought the articles first, again: a new picture pass.
     * The button asks for the password; the Operation itself does not, so the
     * worker can start a picture pass after a person-started “pictures later”
     * import with no password session.
     */
    public function pictures(Request $request, string $run, ImportScreen $screen, StartMediaPass $pass): RedirectResponse
    {
        $source = $screen->sourceOf($run);
        abort_if($source === null, 404);
        $input = new StartMediaPassInput($run, self::actor($request));

        try {
            // Button only: the auto-started pass from the job must not ask.
            app(Elevation::class)->ensure($input);
            $pass->execute($input);
        } catch (ElevationRequiredException $ask) {
            // So the picture pass starts once the password is confirmed, without a second press.
            $request->session()->put(self::RESUME.$source, ['action' => 'pictures', 'run' => $run, 'at' => time()]);

            throw $ask;
        } catch (ValidationException $refused) {
            $request->session()->forget(self::RESUME.$source);

            return self::told((string) $refused->validator->errors()->first(), 'error');
        }

        $request->session()->forget(self::RESUME.$source);

        return self::told('Bringing the pictures of '.($screen->site($source)['host'] ?? '').' again.');
    }

    /**
     * Who is asking, as an Operation's input carries them.
     */
    private static function actor(Request $request): string
    {
        return (string) $request->user()?->getAuthIdentifier();
    }

    /**
     * Back to the page the person was on, with a toast.
     */
    private static function told(string $message, string $type = 'success'): RedirectResponse
    {
        Inertia::flash('toast', ['type' => $type, 'message' => $message]);

        return redirect()->back(fallback: route('tools.importer.index'));
    }
}
