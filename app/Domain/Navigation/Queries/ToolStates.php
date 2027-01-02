<?php

/**
 * How each of Teme's own tools is doing, in a sentence, for the Tools hub
 * (issue 1379): what is ready, what failed, what runs now, and the one thing
 * a person can start from there. Each answer is one small query, and is only
 * asked for a tool the person may open. What else the site's checks found
 * comes with it, so the hub's first section holds all that needs someone.
 *
 * @package Teme
 * @since   3.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Navigation\Queries;

use App\Domain\Ai\Queries\AiSpend;
use App\Domain\Ai\UsageLimits;
use App\Domain\Backups\Queries\BackupStatus;
use App\Domain\Cache\PageCache;
use App\Domain\Export\SiteCopies\SiteCopyJobKind;
use App\Domain\Jobs\Queries\TrackedJobList;
use App\Domain\Status\StatusBanner;
use App\Domain\Status\StatusChecks;
use App\Domain\Updates\Queries\RunningWork;
use App\Domain\Updates\TemeVersion;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Teme\Contracts\Settings\SettingsReader;

/**
 * @phpstan-type State array{words: string, pill: string|null, tone: 'ok'|'info'|'warn'|'danger', needs: bool, action: array{label: string, href: string|null, does: 'backup'|'clear-cache'|'copy'|null}|null}
 */
final readonly class ToolStates
{
    /** The status checks a tool's own row speaks for, by the check's key. */
    private const array SPEAKS_FOR = ['backups' => 'backups', 'update-available' => 'updates'];

    public function __construct(
        private StatusChecks $checks,
        private BackupStatus $backups,
        private TrackedJobList $jobs,
        private AiSpend $spend,
        private SettingsReader $settings,
        private RunningWork $work,
    ) {}

    /**
     * Returns the state of each tool named that has one, by its key, and what the site's other checks found for this person.
     *
     * @param  list<string>  $keys  the tools the person may open
     *
     * @return array{states: array<string, State>, checks: list<array{key: string, label: string, words: string, tone: 'info'|'warn'|'danger', plugin: string|null, action: array{label: string, href: string}|null}>}
     */
    public function for(User $user, array $keys): array
    {
        // Two checks may share a key, as the page cache's do: a row is said for each (issue 1623).
        $all = $this->checks->bannersFor($user);
        $banners = [];

        foreach ($all as $banner) {
            $banners[$banner->key] = $banner;
        }

        $states = [];

        foreach ($keys as $key) {
            $state = match ($key) {
                'updates' => $this->updates($banners['update-available'] ?? null),
                'backups' => $this->backups($banners['backups'] ?? null),
                'jobs' => $this->jobs(),
                'import' => $this->import(),
                'export' => $this->export(),
                'redirects' => $this->redirects(),
                'page-cache' => $this->pageCache(),
                'ai-activity' => $this->ai(),
                default => null,
            };

            if ($state !== null) {
                $states[$key] = $state;
            }
        }

        $checks = [];

        foreach ($all as $banner) {
            // A tool's own row says it already.
            if (isset($states[self::SPEAKS_FOR[$banner->key] ?? ''])) {
                continue;
            }

            $checks[] = [
                'key' => $banner->key,
                'label' => $banner->label,
                'words' => $banner->message,
                'tone' => self::tone($banner),
                'plugin' => $banner->plugin,
                'action' => $banner->actionUrl === null ? null : ['label' => $banner->actionLabel ?? __('Look'), 'href' => $banner->actionUrl],
            ];
        }

        return ['states' => $states, 'checks' => $checks];
    }

    /**
     * @return State
     */
    private function updates(?StatusBanner $banner): array
    {
        return $banner === null
            ? self::state(__('Up to date. This site runs Teme :version.', ['version' => TemeVersion::current()]), __('Up to date'))
            : self::state($banner->message, __('Ready'), self::tone($banner), needs: true, action: self::go(__('See what’s new'), route('tools.updates.index', [], false)));
    }

    /**
     * @return State
     */
    private function backups(?StatusBanner $banner): array
    {
        $open = route('tools.backups.index', [], false);

        if ($banner !== null) {
            return self::state($banner->message, __('Look'), self::tone($banner), needs: true, action: self::go(__('See the backups'), $open));
        }

        if (DB::table('backup_runs')->where('kind', 'backup')->whereNull('parent_id')->where('state', 'running')->exists()) {
            return self::state(__('Backing up now.'), __('Running'), 'info', action: self::go(__('Follow it'), $open));
        }

        $last = $this->backups->verdict()->lastGoodBackup;

        // Under a host that makes the backups, Teme has made none and can start none.
        return $last === null
            ? self::state(__('Your host makes this site’s backups.'), null)
            : self::state(__('Backed up :when.', ['when' => $this->when($last)]), __('Safe'), action: ['label' => __('Back up now'), 'href' => null, 'does' => 'backup']);
    }

    /**
     * @return State
     */
    private function jobs(): array
    {
        $open = route('tools.jobs.index', [], false);
        $failed = $this->jobs->failedCount();

        if ($failed > 0) {
            return self::state(trans_choice('One job failed and can be tried again.|:count jobs failed and can be tried again.', $failed, ['count' => $failed]), __('Look'), 'warn', needs: true, action: self::go(__('See what failed'), $open.'?whose=everyone&state=failed'));
        }

        // A schedule's run is over in a moment, and has a tab of its own (issue 2009).
        $running = DB::table('tracked_jobs')->where('state', 'running')->whereRaw("cause <> 'schedule'")->orderByDesc('created_at')->first(['label', 'done', 'total']);

        // What only the queue knows of, as Tools › Updates counts it too (issue 2117).
        $background = implode(' ', array_map(fn (array $line): string => __(':work: :count left.', ['work' => $line['label'], 'count' => number_format($line['count'])]), $this->work->background()));

        if ($running === null) {
            return $background === ''
                ? self::state(__('Nothing is running.'), null)
                : self::state($background, __('Running'), 'info', action: self::go(__('Follow it'), $open));
        }

        $total = (int) $running->total;
        $words = $total > 0
            ? __(':job: :percent% done', ['job' => (string) $running->label, 'percent' => min(100, intdiv(100 * (int) $running->done, $total))])
            : (string) $running->label;

        return self::state($background === '' ? $words : rtrim($words, '.').'. '.$background, __('Running'), 'info', action: self::go(__('Follow it'), $open.'?whose=everyone'));
    }

    /**
     * @return State
     */
    private function export(): array
    {
        $making = DB::table('tracked_jobs')->where('kind', SiteCopyJobKind::KEY)->whereIn('state', ['waiting', 'running'])->exists();

        return $making
            ? self::state(__('Making a copy now. The download comes to the inbox of whoever asked for it.'), __('Running'), 'info')
            : self::state(__('Take a copy of your posts, pictures and people with you.'), null, action: ['label' => __('Make a copy'), 'href' => null, 'does' => 'copy']);
    }

    /**
     * @return State|null
     */
    private function import(): ?array
    {
        $running = DB::table('import_runs')->where('state', 'running')->orderByDesc('started_at')->first(['source_id', 'created_count', 'updated_count']);

        if ($running === null) {
            return null;
        }

        $brought = (int) $running->created_count + (int) $running->updated_count;

        return self::state(trans_choice('Importing now: one item so far.|Importing now: :count items so far.', $brought, ['count' => number_format($brought)]), __('Running'), 'info', action: self::go(__('Follow it'), route('tools.importer.index', [], false)));
    }

    /**
     * @return State
     */
    private function redirects(): array
    {
        $count = DB::table('redirects')->count();
        $missing = DB::table('not_found_log')->where('last_seen_at', '>=', CarbonImmutable::now()->subWeek())->count();
        $words = trans_choice('No redirects.|One redirect.|:count redirects.', $count, ['count' => number_format($count)]);

        return $missing === 0
            ? self::state($words, null)
            : self::state(
                $words.' '.trans_choice('Readers asked for one missing address this week.|Readers asked for :count missing addresses this week.', $missing, ['count' => number_format($missing)]),
                null,
                action: self::go(trans_choice('See it|See the :count', $missing, ['count' => number_format($missing)]), route('tools.redirects.not-found', [], false)),
            );
    }

    /**
     * @return State
     */
    private function pageCache(): array
    {
        return PageCache::enabled()
            ? self::state(__('On. Pages are kept ready, so they open quickly.'), __('On'), action: ['label' => __('Clear it'), 'href' => null, 'does' => 'clear-cache'])
            : self::state(__('Off. Each page is drawn again for every visit.'), null);
    }

    /**
     * @return State
     */
    private function ai(): array
    {
        $spent = $this->spend->month()->costMicrounits;
        $budget = UsageLimits::budgetMicrounits();

        return $budget === null
            ? self::state(__(':cost this month. No budget is set.', ['cost' => self::dollars($spent)]), null)
            : self::state(__(':cost of your :budget budget this month.', ['cost' => self::dollars($spent), 'budget' => self::dollars($budget)]), $spent >= $budget ? __('Used up') : null, 'warn');
    }

    /**
     * @param  'ok'|'info'|'warn'|'danger'  $tone
     * @param  array{label: string, href: string|null, does: 'backup'|'clear-cache'|'copy'|null}|null  $action
     *
     * @return State
     */
    private static function state(string $words, ?string $pill, string $tone = 'ok', bool $needs = false, ?array $action = null): array
    {
        return ['words' => $words, 'pill' => $pill, 'tone' => $tone, 'needs' => $needs, 'action' => $action];
    }

    /**
     * @return array{label: string, href: string, does: null}
     */
    private static function go(string $label, string $href): array
    {
        return ['label' => $label, 'href' => $href, 'does' => null];
    }

    /**
     * @return 'info'|'warn'|'danger'
     */
    private static function tone(StatusBanner $banner): string
    {
        return match ($banner->level) {
            'error' => 'danger',
            'info' => 'info',
            default => 'warn',
        };
    }

    private static function dollars(int $microunits): string
    {
        return '$'.number_format($microunits / 1_000_000, 2);
    }

    /** A moment on the site's clock: today or yesterday with its time, else its date. */
    private function when(CarbonImmutable $at): string
    {
        $zone = $this->settings->string('general', 'timezone');
        $local = $at->setTimezone($zone);
        $time = $local->format('H:i');

        return match (true) {
            $local->isSameDay(CarbonImmutable::now($zone)) => __('today at :time', ['time' => $time]),
            $local->isSameDay(CarbonImmutable::now($zone)->subDay()) => __('yesterday at :time', ['time' => $time]),
            default => __('on :date', ['date' => $local->isoFormat('LL')]),
        };
    }
}
