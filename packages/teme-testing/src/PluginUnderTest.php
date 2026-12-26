<?php

/**
 * One plugin on the test's site: enabled, disabled, configured and its jobs
 * run through the same Operations and doors the admin and a running site
 * use, so a test meets every check a person would.
 *
 * @package Teme
 * @since   1.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\Testing;

use App\Domain\Jobs\Queries\TrackedJobList;
use App\Domain\Notices\NoticeRegistry;
use App\Domain\Plugins\Consent;
use App\Domain\Plugins\Jobs\DueSchedules;
use App\Domain\Plugins\Jobs\PluginJobKind;
use App\Domain\Plugins\LoadedPlugins;
use App\Domain\Plugins\Models\PluginRecord;
use App\Domain\Plugins\Operations\DisablePlugin;
use App\Domain\Plugins\Operations\EnablePlugin;
use App\Domain\Plugins\Operations\Input\DisablePluginInput;
use App\Domain\Plugins\Operations\Input\EnablePluginInput;
use App\Domain\Plugins\PluginLoader;
use App\Domain\Plugins\PluginRegistry;
use App\Domain\Plugins\PluginState;
use App\Domain\Plugins\Seams\HookSubscriptions;
use App\Domain\Plugins\Seams\PluginServices;
use App\Domain\Plugins\SettingHosts;
use App\Domain\Preferences\PreferenceRegistry;
use App\Domain\Settings\Operations\Input\UpdateSettingsInput;
use App\Domain\Settings\Operations\UpdateSettings;
use App\Domain\Settings\Queries\SettingsForm;
use App\Domain\Status\StatusChecks;
use App\Models\User;
use Carbon\CarbonImmutable;
use Closure;
use DateTimeInterface;
use Illuminate\Queue\QueueManager;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Queue;
use LogicException;
use PHPUnit\Framework\Assert;
use Teme\Contracts\Jobs\Jobs;
use Teme\Contracts\Plugins\Plugin;
use Throwable;

final class PluginUnderTest
{
    /** Who enabled it in this test, whom its jobs run as. */
    private ?Person $enabledBy = null;

    /**
     * @param  Closure(): Person  $administrator  a new administrator, for a step no one is named for
     */
    public function __construct(
        public readonly string $name,
        public readonly string $code,
        private readonly Acting $acting,
        private readonly Closure $administrator,
    ) {}

    /**
     * Returns the problems `teme:plugins:check` finds in the plugin, each as
     * it words it; empty when it passes.
     *
     * @return list<string>
     *
     * @since 4.4.0
     */
    public function check(): array
    {
        Artisan::call('teme:plugins:check', ['plugin' => $this->name, '--json' => true]);
        $report = json_decode(Artisan::output(), true);

        return is_array($report) && is_array($report['errors'] ?? null)
            ? array_values(array_map(strval(...), $report['errors']))
            : ['teme:plugins:check gave no report.'];
    }

    /**
     * Enables the plugin through EnablePlugin as this person, a new
     * administrator when none is named, agreeing to exactly what its manifest
     * asks for, then starts it as the next request would. With `agreeHosts`
     * the person also agrees to the hosts its `hostsFrom` settings name now,
     * as an administrator does in the dialog. Fails the test with the
     * refusal, or with why it didn't start.
     *
     * @since 1.0.0 `agreeHosts` since 1.22.0
     */
    public function enable(?Person $as = null, bool $agreeHosts = false): self
    {
        $as ??= ($this->administrator)();
        $manifest = app(PluginRegistry::class)->find($this->name)?->manifest;

        if ($manifest === null) {
            Assert::fail("{$this->name} has no teme-plugin.json Teme can read.");
        }

        $this->acting->as($as, fn (): mixed => app(EnablePlugin::class)->execute(new EnablePluginInput(
            $this->name,
            $manifest->version(),
            $manifest->capabilities(),
            $manifest->hosts(),
            $manifest->hooks(),
            (string) $as->id,
            $agreeHosts ? app(SettingHosts::class)->current($manifest) : [],
        )), 'Enabling '.$this->name);

        $this->enabledBy = $as;
        $this->forgetDeclared();
        $this->start();

        // The test's AI answers a plugin enabled after ai() was called too.
        if (app()->bound(FakeAi::class)) {
            app(FakeAi::class)->choose();
        }

        return $this;
    }

    /**
     * Disables the plugin through DisablePlugin as this person, a new
     * administrator when none is named; it hears no hook after.
     */
    public function disable(?Person $as = null): self
    {
        $as ??= ($this->administrator)();

        $this->acting->as($as, fn (): mixed => app(DisablePlugin::class)->execute(new DisablePluginInput($this->name, (string) $as->id)), 'Disabling '.$this->name);
        app(HookSubscriptions::class)->forget($this->name);
        $this->forgetDeclared();

        return $this;
    }

    /**
     * Changes settings through UpdateSettings, with the group's current
     * version: the plugin's own group (`plugin.<code>`) when given only
     * values, or the group named. A secret setting goes in the secrets the
     * Operation keeps apart. Acts as this person, or as whoever enabled the
     * plugin, or a new administrator. With `agreeHosts` the person agrees
     * to the new hosts the values name in the plugin's `hostsFrom` settings,
     * as they do beside the field. Fails the test with the refusal.
     *
     * @param  array<string, mixed>|string  $valuesOrGroup
     * @param  array<string, mixed>|Person|null  $valuesOrAs
     *
     * @since 1.0.0 `agreeHosts` since 1.22.0
     */
    public function changeSettings(array|string $valuesOrGroup, array|Person|null $valuesOrAs = null, ?Person $as = null, bool $agreeHosts = false): self
    {
        if (is_string($valuesOrGroup)) {
            $group = $valuesOrGroup;
            $values = is_array($valuesOrAs) ? $valuesOrAs : [];
        } else {
            $group = 'plugin.'.$this->code;
            $values = $valuesOrGroup;
            $as = $valuesOrAs instanceof Person ? $valuesOrAs : $as;
        }

        $as ??= $this->enabledBy ?? ($this->administrator)();
        $form = app(SettingsForm::class)->find($group);

        if ($form === null) {
            Assert::fail("No settings group is named \"{$group}\": a plugin's own group is there only while it runs.");
        }

        $secrets = array_map(strval(...), array_intersect_key($values, $form['secrets']));
        $plain = array_diff_key($values, $form['secrets']);

        $hosts = $agreeHosts ? (app(SettingHosts::class)->forGroup($group)['keys'] ?? []) : [];
        $agreed = $hosts === [] ? [] : SettingHosts::hostsIn($plain, $hosts);

        $this->acting->as($as, fn (): mixed => app(UpdateSettings::class)->execute(
            new UpdateSettingsInput($group, $plain, [], $secrets, $form['version'], (string) $as->id, 'human', $agreed),
        ), 'Changing the settings in '.$group);

        return $this;
    }

    /**
     * The plugin's own admin area: its rows, figures, values, saves and
     * actions, asked through core's own context builders and Operations.
     *
     * @since 1.22.0
     */
    public function area(): AreaUnderTest
    {
        return new AreaUnderTest($this->name, $this->code, $this->acting, $this->actingPerson(...));
    }

    /**
     * Runs one of the plugin's tools as a key of the management API would,
     * acting as this person, or as whoever enabled the plugin: a tool that
     * changes things is previewed first and run with the token that gives.
     * Returns the preview's summary and changes, and the run's summary and
     * output; or, when the tool refused, the refusal's kind and sentence.
     *
     * @param  array<string, mixed>  $input
     *
     * @since 2.8.0
     */
    public function tool(string $id, array $input = [], ?Person $as = null): ToolRun
    {
        return ToolRun::of($this->code, $id, $input, $this->actingPerson($as));
    }

    /**
     * One of the plugin's editor panels by its declared id, read through the
     * editor's own panel reader.
     *
     * @since 1.22.0
     */
    public function panel(string $id): PanelUnderTest
    {
        return new PanelUnderTest($this->name, $this->code, $id, $this->actingPerson(...));
    }

    /**
     * The banners the plugin's status checks show an administrator now, as
     * Teme's status line draws them: asked as core asks, each cut to length
     * and under the plugin's name, its faults reported as on a real page.
     * Those of this plugin only, the most pressing first.
     *
     * @return list<array{level: string, message: string, actionLabel: string|null, actionUrl: string|null, label: string, plugin: string|null, key: string}>
     *
     * @since 1.22.0
     */
    public function statusChecks(?Person $as = null): array
    {
        $person = User::query()->findOrFail($this->actingPerson($as)->id);
        $key = 'plugin-'.$this->code;
        $banners = [];

        foreach (app(StatusChecks::class)->bannersFor($person) as $banner) {
            if ($banner->key === $key) {
                $banners[] = $banner->toArray();
            }
        }

        return $banners;
    }

    /**
     * Queues one of the plugin's declared jobs through its own Jobs door, as
     * the person who enabled it. On the test's `sync` queue it runs at once;
     * returns the tracked job as Tools › Jobs records it then. $attempt is
     * which try this is, as the job's JobContext::attempt() answers it: give
     * the job's `tries` to test what it does on its last.
     *
     * @param  array<string, mixed>  $payload
     */
    public function runJob(string $key, array $payload = [], int $attempt = 1): JobRun
    {
        if ($attempt < 1) {
            Assert::fail('A job\'s attempts are numbered from 1.');
        }

        $record = PluginRecord::query()->where('name', $this->name)->where('state', PluginRecord::ENABLED)->first();
        $manifest = app(PluginRegistry::class)->find($this->name)?->manifest;

        if ($record === null || $manifest === null) {
            Assert::fail("{$this->name} isn't enabled.");
        }

        $person = $this->enabledBy->id ?? $record->consented_by;

        if ($person === null) {
            Assert::fail("{$this->name} was enabled by no person, so its jobs have no one to run as.");
        }

        $doors = app(PluginServices::class)->for($this->name, $this->code, $record->consent['capabilities'] ?? [], Consent::hosts($record->consent, $manifest));
        $jobs = $doors[Jobs::class] ?? null;

        if (! $jobs instanceof Jobs) {
            Assert::fail("{$this->name} wasn't granted jobs.");
        }

        $list = app(TrackedJobList::class);
        $before = array_column($list->ofRun(PluginJobKind::KEY, $key), 'id');
        $signedIn = Auth::user();
        $thrown = null;
        Auth::setUser(User::query()->findOrFail($person));

        try {
            $this->onAttempt($attempt, fn (): mixed => $jobs->queue($key, $payload));
        } catch (Throwable $failure) {
            // On the sync queue a job's own throw reaches whoever queued it, after it is marked failed.
            $thrown = $failure;
        } finally {
            $signedIn === null ? Auth::forgetUser() : Auth::setUser($signedIn);
        }

        $row = null;

        foreach ($list->ofRun(PluginJobKind::KEY, $key) as $candidate) {
            if (! in_array($candidate['id'], $before, true) && $row === null) {
                $row = $candidate;
            }
        }

        if ($row === null) {
            throw $thrown ?? new LogicException("Queueing {$key} recorded no job.");
        }

        $state = in_array($row['state'], [JobRun::FINISHED, JobRun::FAILED, JobRun::CANCELLED], true) ? $row['state'] : JobRun::QUEUED;

        return new JobRun($row['id'], $state, $row['message']);
    }

    /**
     * Does this while the test's `sync` queue runs each job as this attempt.
     *
     * @param  Closure(): mixed  $work
     */
    private function onAttempt(int $attempt, Closure $work): void
    {
        if ($attempt === 1) {
            $work();

            return;
        }

        $manager = app('queue');
        // A manager of its own, so the site's queue is untouched once this run ends.
        $attempts = new QueueManager(app());
        $attempts->addConnector('sync', fn (): AttemptQueue => new AttemptQueue($attempt));
        app()->instance('queue', $attempts);
        Queue::clearResolvedInstance('queue');

        try {
            $work();
        } finally {
            app()->instance('queue', $manager);
            Queue::clearResolvedInstance('queue');
        }
    }

    /**
     * Runs one pass of the due-schedules runner at this moment, now when
     * none is given, for every enabled plugin; returns how many jobs it queued.
     */
    public function runSchedules(?DateTimeInterface $at = null): int
    {
        return app(DueSchedules::class)->run($at === null ? null : CarbonImmutable::instance($at));
    }

    /**
     * Who a step acts as: the person named, else whoever enabled the plugin,
     * else a new administrator.
     */
    private function actingPerson(?Person $as = null): Person
    {
        return $as ?? $this->enabledBy ?? ($this->administrator)();
    }

    /**
     * Forgets what a request reads once from the enabled plugins: their kinds
     * of notice and the preferences made from them (issue 1772).
     */
    private function forgetDeclared(): void
    {
        app()->forgetInstance(NoticeRegistry::class);
        app()->forgetInstance(PreferenceRegistry::class);
    }

    /**
     * Starts the enabled plugins not yet running, as the next request would,
     * and fails the test when this one doesn't start. One still held from
     * before it was disabled hears its hooks again instead, since what it
     * added to the admin can't be added twice in one process.
     */
    private function start(): void
    {
        $loaded = app(LoadedPlugins::class);

        if (isset($loaded->running()[$this->name])) {
            $this->subscribeAgain($loaded->running()[$this->name]);

            return;
        }

        $before = (string) config('teme.plugins.disabled');

        // Those already running keep running: the server's own switch passes over them.
        config(['teme.plugins.disabled' => implode(',', array_filter([$before, ...array_keys($loaded->running())]))]);

        try {
            app(PluginLoader::class)->load();
        } finally {
            config(['teme.plugins.disabled' => $before]);
        }

        $state = $loaded->state($this->name);

        if ($state !== PluginState::Enabled || $loaded->failure($this->name) !== null) {
            Assert::fail("{$this->name} didn't start: ".($loaded->failure($this->name) ?? $state->value ?? 'the loader never came to it.'));
        }
    }

    /**
     * Subscribes the running plugin's hooks again, as the loader subscribes
     * them when it starts: those its consent allows, less any quarantined
     * for this version.
     */
    private function subscribeAgain(Plugin $plugin): void
    {
        $record = PluginRecord::query()->where('name', $this->name)->sole();
        $manifest = app(PluginRegistry::class)->find($this->name)->manifest ?? Assert::fail("{$this->name} has no teme-plugin.json Teme can read.");
        $quarantined = array_keys(array_filter($record->quarantine, fn (mixed $entry): bool => is_array($entry) && ($entry['version'] ?? null) === $manifest->version()));
        $subscriptions = app(HookSubscriptions::class);

        $subscriptions->forget($this->name);
        $hooks = $subscriptions->for($this->name, $record->consent['capabilities'] ?? [], $manifest->hooks(), $quarantined);

        try {
            $plugin->register($hooks);
        } finally {
            $subscriptions->close($hooks);
        }
    }
}
