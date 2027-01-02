<?php

/**
 * Tools › Jobs (I-104): the jobs the person asked for or everyone's, in one state or
 * all, a keyset page at a time, and those that run on a schedule, one line each (issue 2009), polled while one is under way; retrying and cancelling through RetryJob and
 * CancelJob, and retrying every failed job in the background through RetryFailedJobs. It changes nothing itself.
 *
 * @package Teme
 * @since   0.7.0-alpha.2
 * @license MIT
 */

declare(strict_types=1);

namespace App\Http\Admin\Tools;

use App\Domain\Backups\Tracking\BackupJobKind;
use App\Domain\Cache\PageWarmingJobKind;
use App\Domain\Contents\BulkRunJobKind;
use App\Domain\Import\Tracking\ImportJobKind;
use App\Domain\Import\Tracking\PageParentsJobKind;
use App\Domain\Jobs\JobState;
use App\Domain\Jobs\Operations\CancelJob;
use App\Domain\Jobs\Operations\Input\CancelJobInput;
use App\Domain\Jobs\Operations\Input\RetryFailedJobsInput;
use App\Domain\Jobs\Operations\Input\RetryJobInput;
use App\Domain\Jobs\Operations\RetryFailedJobs;
use App\Domain\Jobs\Operations\RetryJob;
use App\Domain\Jobs\Queries\TrackedJobList;
use App\Domain\Media\MediaRegenerationJobKind;
use App\Domain\Plugins\ImportedBlocks\ImportedBlockConversionJobKind;
use App\Domain\Plugins\Queries\ScheduledJobs;
use App\Domain\Preferences\Queries\PreferencesFor;
use App\Domain\Support\Queries\ListPages;
use App\Domain\Updates\Queries\RunningWork;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Teme\Contracts\Settings\SettingsReader;

final class JobsController extends Controller
{
    public function index(Request $request, TrackedJobList $list, ScheduledJobs $scheduled, SettingsReader $settings, RunningWork $work): Response
    {
        $found = null;
        $whose = in_array($request->query('whose'), ['everyone', 'schedule'], true) ? (string) $request->query('whose') : 'mine';
        $state = JobState::tryFrom($request->string('state')->toString());
        $me = (int) $request->user()?->getAuthIdentifier();
        $startedBy = $whose === 'mine' ? $me : null;

        // One read serves the rows and the pager, and none when a poll asks for the failed count alone.
        $read = function () use (&$found, $list, $request, $startedBy, $state, $whose): array {
            // The schedules' tab has a line for each and no pages.
            return $found ??= $whose === 'schedule' ? ['rows' => [], 'paging' => ListPages::describe(1, 1, 0, null, 0, null, null)] : $list->page(self::optional($request, 'after'), self::optional($request, 'before'), (int) PreferencesFor::user($request->user())['lists.per_page'], $startedBy, $state, $request->query('page'));
        };

        return Inertia::render('tools/jobs', [
            'rows' => fn (): array => array_map(fn (array $row): array => [...$row, 'context' => self::context($row['kind']), 'mine' => $row['startedById'] === $me], $read()['rows']),
            'paging' => fn (): array => $read()['paging'],
            'whose' => $whose,
            'state' => $state?->value,
            // Each job that runs on a schedule, one line each (issue 2009).
            'scheduled' => fn (): array => $whose === 'schedule' ? $scheduled->all() : [],
            'counts' => fn (): array => ['mine' => $list->count($me), 'everyone' => $list->count(), 'schedule' => $scheduled->count()],
            'failed' => fn (): int => $list->failedCount(),
            // What waits on the queue with no line of its own below, such as picture sizes (issue 2117).
            'background' => fn (): array => $work->background(),
            'siteTimezone' => $settings->string('general', 'timezone'),
            'inboxHref' => route('inbox.index', [], false),
        ]);
    }

    public function retry(Request $request, string $job, RetryJob $retry): RedirectResponse
    {
        try {
            $record = $retry->execute(new RetryJobInput($job, self::actor($request)));
        } catch (ValidationException $refused) {
            return self::told($refused->validator->errors()->first(), 'error');
        }

        return self::told(__('Retrying :label. It carries on from where it stopped.', ['label' => $record->label]));
    }

    public function cancel(Request $request, string $job, CancelJob $cancel): RedirectResponse
    {
        try {
            $record = $cancel->execute(new CancelJobInput($job, self::actor($request)));
        } catch (ValidationException $refused) {
            return self::told($refused->validator->errors()->first(), 'error');
        }

        return self::told(__('Cancelled :label. What it did stays done.', ['label' => $record->label]));
    }

    public function retryFailed(Request $request, RetryFailedJobs $retryAll): RedirectResponse
    {
        // In the background, a batch at a time, so a press returns at once however many failed (issue 161).
        $count = $retryAll->execute(new RetryFailedJobsInput(self::actor($request)));

        if ($count === 0) {
            return self::told(__('No failed jobs to retry.'), 'info');
        }

        return self::told(trans_choice('Retrying :count failed job in the background.|Retrying :count failed jobs in the background.', $count));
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

        return redirect()->back(fallback: route('tools.jobs.index'));
    }

    /**
     * What a job of this kind worked on, as the line under its name says it,
     * with where that leads, or null when the kind says nothing more.
     *
     * @return array{label: string, href: string|null}|null
     */
    private static function context(string $kind): ?array
    {
        return match ($kind) {
            ImportJobKind::KEY, PageParentsJobKind::KEY => ['label' => __('Import'), 'href' => route('tools.importer.index', [], false)],
            BackupJobKind::KEY => ['label' => __('Backups'), 'href' => route('tools.backups.index', [], false)],
            BulkRunJobKind::KEY => ['label' => __('Bulk change'), 'href' => null],
            MediaRegenerationJobKind::KEY => ['label' => __('Media'), 'href' => route('settings.show', ['group' => 'media'], false)],
            PageWarmingJobKind::KEY => ['label' => __('Page cache'), 'href' => route('tools.page-cache.show', [], false)],
            ImportedBlockConversionJobKind::KEY => ['label' => __('Plugins'), 'href' => route('plugins.index', [], false)],
            default => null,
        };
    }

    /**
     * A cursor from the address, or none.
     */
    private static function optional(Request $request, string $key): ?string
    {
        $value = $request->string($key)->toString();

        return $value === '' ? null : $value;
    }
}
