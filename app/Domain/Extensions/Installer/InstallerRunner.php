<?php

/**
 * Carries out extension requests one step a pass, as the operator: the row
 * is the state, so a pass reads it, takes one step and records it. Also
 * checks, when the installer starts, that the current release still fits
 * the image (docs/plans/plugin-installer.md).
 *
 * @package Teme
 * @since   1.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Extensions\Installer;

use App\Domain\Extensions\CorePins;
use App\Domain\Extensions\ExtensionAction;
use App\Domain\Extensions\ExtensionKind;
use App\Domain\Extensions\Models\ExtensionSourceRecord;
use App\Domain\Extensions\Operations\AskForNextRestoredExtension;
use App\Domain\Extensions\Operations\BeginExtensionRequest;
use App\Domain\Extensions\Operations\EndExtensionRequest;
use App\Domain\Extensions\Operations\Input\AskForNextRestoredExtensionInput;
use App\Domain\Extensions\Operations\Input\BeginExtensionRequestInput;
use App\Domain\Extensions\Operations\Input\EndExtensionRequestInput;
use App\Domain\Extensions\Operations\Input\KeepAgreedAccessInput;
use App\Domain\Extensions\Operations\Input\RecordExtensionStepInput;
use App\Domain\Extensions\Operations\KeepAgreedAccess;
use App\Domain\Extensions\Operations\RecordExtensionStep;
use App\Domain\Extensions\Operations\RequestExtensionChange;
use App\Domain\Extensions\Queries\LastExtensionChange;
use App\Domain\Extensions\RequestStatus;
use App\Domain\Extensions\RequestStep;
use App\Domain\Extensions\RestoredExtensionQueue;
use App\Domain\Extensions\Sources\DirectorySource;
use App\Domain\Extensions\Sources\ExtensionRequest;
use App\Domain\Extensions\Sources\ExtensionSource;
use App\Domain\Extensions\Sources\GitHubList;
use App\Domain\Extensions\Sources\GitHubRefused;
use App\Domain\Extensions\Sources\GitSource;
use App\Domain\Extensions\Sources\SafeAddress;
use App\Domain\Extensions\Sources\SourceKind;
use App\Domain\Extensions\Sources\SourceKinds;
use App\Domain\Support\Network\AddressRefused;
use Closure;
use FilesystemIterator;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use SplFileInfo;
use Throwable;

final class InstallerRunner
{
    /** The least free space a release may be staged with, in bytes. */
    public const int LEAST_FREE = 512 * 1024 * 1024;

    /** How long a request may wait for agreement before it is cancelled, in hours. */
    public const int WAITS_FOR = 24;

    /** The repository types Composer fetches from over the network, whose addresses are checked first. */
    private const array FETCHED_TYPES = ['vcs', 'git', 'github', 'gitlab', 'bitbucket', 'composer'];

    /** @var Closure(string): (float|false) */
    private Closure $freeSpace;

    /**
     * @param  array{replace: array<string, string>, provide: array<string, string>, hash: string}  $pins
     * @param  (Closure(string): (float|false))|null  $freeSpace
     */
    public function __construct(
        private readonly ReleaseStore $store,
        private readonly ComposerRunner $composer,
        private readonly StageValidator $validator,
        private readonly CompatibilityCheck $compatibility,
        private readonly ReleaseCaches $caches,
        private readonly ProjectFile $project,
        private readonly SourceKinds $sources,
        private readonly array $pins,
        private readonly bool $packagist = true,
        ?Closure $freeSpace = null,
    ) {
        $this->freeSpace = $freeSpace ?? static fn (string $path): float|false => @disk_free_space($path);
    }

    /** The runner for this server's extensions folder and image. */
    public static function make(): self
    {
        $root = rtrim((string) config('teme.extensions.path'), '/');
        $composer = new ComposerRunner((string) config('teme.extensions.composer'), $root);

        return new self(
            new ReleaseStore($root),
            $composer,
            app()->make(StageValidator::class, ['composer' => $composer, 'imageVendor' => base_path('vendor')]),
            new CompatibilityCheck,
            new ReleaseCaches,
            new ProjectFile,
            app(SourceKinds::class),
            (new CorePins)->current(),
            (bool) config('teme.extensions.packagist'),
        );
    }

    /** Whether there is something to carry out now, so a resting loop goes on: a request asked for, running or agreed to. */
    public function hasWork(): bool
    {
        if ($this->running()) {
            return true;
        }

        $waiting = DB::table('extension_requests')->where('status', RequestStatus::Waiting->value)->orderBy('requested_at')->first();

        return $waiting !== null && self::agreed(ExtensionRequest::fromRow($waiting));
    }

    /** Whether a request runs now, so --once goes on. */
    public function running(): bool
    {
        return DB::table('extension_requests')->whereIn('status', [RequestStatus::Running->value, RequestStatus::Requested->value])->exists()
            || (RestoredExtensionQueue::hasPending() && ! DB::table('extension_requests')->whereIn('status', RequestExtensionChange::OPEN)->exists());
    }

    /**
     * One pass: begins the oldest request, takes one step of the one that
     * runs, or looks again at one that waits for agreement. Returns whether
     * the request moved on, so the next pass may follow at once.
     */
    public function tick(): bool
    {
        $row = DB::table('extension_requests')->whereIn('status', ['requested', 'running', 'waiting'])->orderBy('requested_at')->first();

        if ($row === null) {
            // The next plugin or theme a restored backup listed, now that none is open (issue 643).
            app(AskForNextRestoredExtension::class)->execute(new AskForNextRestoredExtensionInput);

            // A request cancelled from the admin ended without the installer: what it left is cleared here.
            $this->sweep();
            $this->lookForUpdates();

            return false;
        }

        $request = ExtensionRequest::fromRow($row);

        match ($request->status) {
            RequestStatus::Requested => app(BeginExtensionRequest::class)->execute(new BeginExtensionRequestInput($request->id)),
            RequestStatus::Waiting => $this->lookAgain($request),
            default => $this->step($request),
        };

        $now = DB::table('extension_requests')->where('id', $request->id)->first(['status', 'step']);

        // One that stayed where it was is left a moment, never tried again and again without a rest.
        return $now === null || $now->status !== $row->status || $now->step !== $row->step;
    }

    /** Whether an administrator has agreed to everything this request waits for. */
    private static function agreed(ExtensionRequest $request): bool
    {
        return $request->needs !== [] && (new StageOutcome(needs: $request->needs))->coveredBy($request->agreed);
    }

    /**
     * When the installer starts: checks the current release against this
     * image without Composer, stamps it when it fits, and rebuilds it when it
     * doesn't. Returns null when the site runs the release, or why its
     * extensions are held.
     */
    public function prepare(): ?string
    {
        $root = $this->store->root();

        foreach (['releases', 'packages', '.composer'] as $folder) {
            if (! is_dir("{$root}/{$folder}") && ! @mkdir("{$root}/{$folder}", $folder === '.composer' ? 0700 : 0755, true)) {
                throw new InstallerFailed("The installer can't write the extensions folder {$root}. Give it to the installer's user (uid 9990): chown -R 9990:9990 {$root}");
            }
        }

        if (! is_writable($root)) {
            throw new InstallerFailed("The installer can't write the extensions folder {$root}. Give it to the installer's user (uid 9990): chown -R 9990:9990 {$root}");
        }

        $current = $this->store->current();
        $hash = $this->pins['hash'];

        if ($current === null || is_file($this->store->path($current)."/compat/{$hash}")) {
            return null;
        }

        $problems = $this->compatibility->problems($this->store->path($current), $this->pins);

        if ($problems === []) {
            return $this->finishFor($current);
        }

        $id = app(BeginExtensionRequest::class)->execute(new BeginExtensionRequestInput(rebuild: true));

        if (! is_string($id)) {
            return 'Another request is open, so the installed plugins and themes wait to be rebuilt for this version of Teme.';
        }

        // Carried out at once: the web, worker and scheduler wait for this check.
        for ($pass = 0; $pass < 20; $pass++) {
            $row = DB::table('extension_requests')->where('id', $id)->first();

            // A rebuild that waits for an administrator is looked at again by the loop, not here.
            if ($row === null || ! RequestStatus::from((string) $row->status)->isOpen() || $row->status === RequestStatus::Waiting->value) {
                break;
            }

            $this->step(ExtensionRequest::fromRow($row));
        }

        $row = DB::table('extension_requests')->where('id', $id)->first();

        if ($row !== null && $row->status === RequestStatus::Waiting->value) {
            return 'The rebuild for this version of Teme waits for an administrator to agree to what it adds.';
        }

        return $row !== null && $row->status === RequestStatus::Done->value ? null : (string) ($row->error ?? implode(' ', $problems));
    }

    /**
     * The release the current one was built from, or, when that isn't kept,
     * the newest one older than it: one that was checked against this core.
     */
    private function rollbackTarget(): ?string
    {
        $current = $this->store->current();

        // Not simply the newest before it: that one may be a change undone since (issue 1811).
        $from = $current === null ? null : app(LastExtensionChange::class)->builtFrom($current);

        if ($from !== null && ReleaseStore::isId($from) && is_file($this->store->path($from).'/compat/'.$this->pins['hash'])) {
            return $from;
        }

        foreach (array_reverse($this->store->all()) as $id) {
            if ($current !== null && strcmp($id, $current) < 0 && is_file($this->store->path($id).'/compat/'.$this->pins['hash'])) {
                return $id;
            }
        }

        return null;
    }

    /** Looks for newer versions when that is due and no request is open. */
    private function lookForUpdates(): void
    {
        $check = new UpdateCheck($this->store, $this->composer, $this->pins);

        if ($check->due() && ! DB::table('extension_requests')->whereIn('status', RequestExtensionChange::OPEN)->exists()) {
            $check->run($this->auth());
        }
    }

    /** Takes the request's current step and records it. */
    private function step(ExtensionRequest $request): void
    {
        $step = $request->step ?? RequestStep::Checking;
        $this->record($request, $step, RequestStep::RUNNING);

        try {
            $outcome = match ($step) {
                RequestStep::Checking => $this->checking($request),
                RequestStep::Preparing => $this->preparing($request),
                RequestStep::Fetching => $this->fetching($request),
                RequestStep::Verifying => $this->verifying($request),
                RequestStep::Validating => $this->validating($request),
                RequestStep::Switching => $this->switching($request),
                RequestStep::Finishing => $this->finishing($request),
            };
        } catch (InstallerFailed $failure) {
            $this->fail($request, $step, $failure->getMessage());

            return;
        } catch (Throwable $failure) {
            report($failure);
            $this->fail($request, $step, 'The installer stopped on an error it didn’t expect; the server’s log has the details.');

            return;
        }

        if ($outcome === true && $step !== RequestStep::Finishing) {
            $this->record($request, $step, RequestStep::DONE, step: $step->next());
        }
    }

    private function checking(ExtensionRequest $request): bool
    {
        // Only Teme's own rebuild, which the update's start asks for, goes on while that update is open.
        $temesOwnRebuild = $request->action === ExtensionAction::Rebuild && $request->requestedBy === null;

        if (! $temesOwnRebuild && DB::table('teme_updates')->whereIn('status', ['requested', 'running'])->exists()) {
            throw new InstallerFailed('An update of Teme is under way; ask again once it has ended.');
        }

        $current = $this->store->current();
        $size = $current === null ? 0 : self::size($this->store->path($current));
        $needed = max(self::LEAST_FREE, 3 * $size);
        $free = ($this->freeSpace)($this->store->root());

        if ($free !== false && $free < $needed) {
            throw new InstallerFailed(sprintf('The extensions folder has %d MB free; the installer needs %d MB to build a release.', intdiv((int) $free, 1048576), intdiv($needed, 1048576)));
        }

        return true;
    }

    private function preparing(ExtensionRequest $request): bool
    {
        $current = $this->store->current();

        if ($request->action === ExtensionAction::Rollback) {
            $target = $this->rollbackTarget() ?? throw new InstallerFailed('No earlier release is kept that fits this version of Teme, so there is nothing to roll back to.');
            $this->record($request, RequestStep::Preparing, RequestStep::RUNNING, fromRelease: $current, toRelease: $target);

            return true;
        }

        $id = strtolower((string) Str::ulid());
        $release = $this->store->create($id);
        $this->record($request, RequestStep::Preparing, RequestStep::RUNNING, fromRelease: $current ?? '', toRelease: $id);

        $previous = $current === null ? null : $this->store->path($current);

        if ($previous !== null && is_file("{$previous}/composer.lock")) {
            copy("{$previous}/composer.lock", "{$release}/composer.lock");
        }

        [$kind, $source] = $this->source($request);
        $sources = $request->package !== null && $request->sourceKind !== null && $request->action !== ExtensionAction::Remove ? [$request->package => $request->sourceKind] : [];

        $before = $previous === null ? null : $this->project->read($previous);

        if ($before !== null && $request->action === ExtensionAction::Remove && $request->package !== null) {
            $before = $this->project->without($before, $request->package, StageValidator::locked($release));
        }

        $project = $this->project->compose(
            $before,
            $this->pins,
            $kind?->repositories($source, $this->store->root()) ?? [],
            $this->packagist,
            $sources,
        );
        $this->project->write($release, $project);

        try {
            $kind?->prepare($request, $release, $this->store->root());
            $this->project->write($release, app(GitHubList::class)->fit(
                $project,
                $release,
                $this->store->root(),
                $this->auth(),
                $this->onGitHub($request, $source, $release),
                $request->constraint,
                // A rebuild may have to move any of them.
                $request->action === ExtensionAction::Rebuild,
            ));
        } catch (RuntimeException $refused) {
            // A source refuses in words people read (an unsafe archive, a private address, a removed source).
            throw $refused instanceof InstallerFailed ? $refused : new InstallerFailed($refused->getMessage(), previous: $refused);
        }

        return true;
    }

    /**
     * The address of the package a request installs or updates, when it comes
     * from a Git source: the saved source's, else the one it was installed from.
     */
    private function onGitHub(ExtensionRequest $request, ?ExtensionSource $source, string $release): ?string
    {
        if (! in_array($request->action, [ExtensionAction::Install, ExtensionAction::Update], true) || ! in_array($request->sourceKind, [null, GitSource::KEY], true)) {
            return null;
        }

        if ($source?->url !== null) {
            return $source->url;
        }

        $package = array_find(StageValidator::locked($release), fn (array $package): bool => $package['name'] === $request->package);

        return $package === null ? null : GitHubList::addressOf($package);
    }

    private function fetching(ExtensionRequest $request): bool
    {
        if ($request->action === ExtensionAction::Rollback) {
            return true;
        }

        $stage = $this->stagePath($request);
        $this->checkAddresses($stage);
        $blocking = $request->action === ExtensionAction::Rebuild ? $this->compatibility->blocking($stage, $this->pins) : [];
        $result = $this->composer->change($request, $stage, $this->auth(), $blocking);

        // What Composer says of it asks for a token, which Teme's admin has another place for (issue 1835).
        if (! $result->ok() && preg_match('/GitHub API limit \(\d+ calls|API rate limit exceeded/i', $result->output) === 1) {
            throw new InstallerFailed(GitHubRefused::busy()->getMessage());
        }

        if (! $result->ok()) {
            throw new InstallerFailed("Composer couldn’t install the packages:\n".$result->lastLines());
        }

        return true;
    }

    /**
     * Checks every Git and Composer address the staged composer.json names,
     * not only the request's own source, before Composer fetches from any.
     */
    private function checkAddresses(string $stage): void
    {
        $repositories = $this->project->read($stage)['repositories'] ?? [];

        foreach (is_array($repositories) ? $repositories : [] as $repository) {
            $url = is_array($repository) ? ($repository['url'] ?? null) : null;

            if (! is_string($url) || ! in_array($repository['type'] ?? null, self::FETCHED_TYPES, true)) {
                continue;
            }

            // Lists written here, the directory's after its hash was checked: Composer reads a file, fetches nothing.
            if (in_array($url, [DirectorySource::repositoryUrl($this->store->root()), GitHubList::repositoryUrl($this->store->root())], true)) {
                continue;
            }

            try {
                app(SafeAddress::class)->check($url);
            } catch (AddressRefused $refused) {
                throw new InstallerFailed($refused->getMessage(), previous: $refused);
            }
        }
    }

    private function verifying(ExtensionRequest $request): bool
    {
        if ($request->action === ExtensionAction::Rollback) {
            return true;
        }

        $problems = $this->validator->verify($this->stagePath($request));

        if ($problems !== []) {
            throw new InstallerFailed(implode(' ', $problems));
        }

        return true;
    }

    private function validating(ExtensionRequest $request): bool
    {
        if ($request->action === ExtensionAction::Rollback) {
            return true;
        }

        $current = $request->fromRelease === null || $request->fromRelease === '' ? null : $this->store->path($request->fromRelease);
        $outcome = $this->validator->validate($request, $this->stagePath($request), $this->pins, $current);

        if ($outcome->refused()) {
            throw new InstallerFailed(implode(' ', $outcome->refusals));
        }

        if (! $outcome->coveredBy($request->agreed)) {
            $this->record($request, RequestStep::Validating, RequestStep::WAITING, 'Waiting for an administrator to agree.', needs: $outcome->needs, status: RequestStatus::Waiting);

            return false;
        }

        if ($outcome->warnings !== []) {
            $this->record($request, RequestStep::Validating, RequestStep::RUNNING, implode(' ', $outcome->warnings));
        }

        return true;
    }

    private function switching(ExtensionRequest $request): bool
    {
        $target = (string) $request->toRelease;
        $hash = $this->pins['hash'];

        // Switched already, by a pass that was stopped before it could say so (issue 1580).
        if ($target !== '' && $this->store->current() === $target) {
            return true;
        }

        if ($request->action !== ExtensionAction::Rollback) {
            $failed = $this->stamp($target);

            if ($failed !== null) {
                throw new InstallerFailed($failed);
            }
        }

        $now = $this->store->current();
        $then = $request->fromRelease === '' ? null : $request->fromRelease;

        if ($now !== $then) {
            throw new InstallerFailed('The installed plugins and themes changed while this request was being built, so it stopped. Ask again.');
        }

        if (! is_file($this->store->path($target)."/compat/{$hash}")) {
            throw new InstallerFailed('The new release wasn’t checked against this version of Teme.');
        }

        // One yes counts from the new version's first moment (issue 2040); a switch that fails takes it back.
        app(KeepAgreedAccess::class)->execute(new KeepAgreedAccessInput($request, KeepAgreedAccess::manifestIn($this->store->path($target), $request)));
        $this->store->swap($target);

        return true;
    }

    private function finishing(ExtensionRequest $request): bool
    {
        Artisan::call('queue:restart');
        $this->store->prune();
        $this->sweep();

        [$plugins, $themes] = $this->touched($request->fromRelease, (string) $request->toRelease);

        $this->record($request, RequestStep::Finishing, RequestStep::DONE);
        app(EndExtensionRequest::class)->execute(new EndExtensionRequestInput(
            $request->id,
            RequestStatus::Done,
            report: $this->scrub($this->report($request)),
            plugins: $plugins,
            themes: $themes,
        ));

        return true;
    }

    /** A request that waits is looked at again: on once agreed, cancelled after a day. */
    private function lookAgain(ExtensionRequest $request): void
    {
        if (self::agreed($request)) {
            $this->record($request, RequestStep::Validating, RequestStep::RUNNING, 'Agreed; checking again.', status: RequestStatus::Running);

            return;
        }

        $since = $request->startedAt ?? $request->requestedAt;

        if ($since->addHours(self::WAITS_FOR)->isPast()) {
            $this->discard($request);
            app(EndExtensionRequest::class)->execute(new EndExtensionRequestInput($request->id, RequestStatus::Cancelled, 'Nobody agreed within a day, so the request was cancelled.'));
            $this->sweep();
        }
    }

    /** Ends a request as failed, its unswapped release deleted and current left as it was. */
    private function fail(ExtensionRequest $request, RequestStep $step, string $reason): void
    {
        $this->discard($request);

        // What was agreed to for the version that didn't make it goes back.
        app(KeepAgreedAccess::class)->execute(new KeepAgreedAccessInput($request, null));

        try {
            $this->record($request, $step, RequestStep::FAILED, $reason);
        } catch (Throwable) {
            // The request ends below whatever this step's record says.
        }

        app(EndExtensionRequest::class)->execute(new EndExtensionRequestInput($request->id, RequestStatus::Failed, $this->scrub($reason), $this->scrub($this->report($request))));
        $this->sweep();
    }

    /**
     * Clears what ended requests left: each release a failed or cancelled
     * request built that never went live, then each unpacked upload under
     * packages/ that no kept release's lock names.
     */
    private function sweep(): void
    {
        $current = $this->store->current();
        $live = DB::table('extension_requests')->whereNotNull('from_release')->pluck('from_release')
            ->merge(DB::table('extension_requests')->where('status', RequestStatus::Done->value)->pluck('to_release'))
            ->filter()->all();
        $abandoned = DB::table('extension_requests')
            ->whereIn('status', [RequestStatus::Failed->value, RequestStatus::Cancelled->value])
            ->where('action', '!=', ExtensionAction::Rollback->value)
            ->whereNotNull('to_release')
            ->pluck('to_release')->all();

        foreach ($this->store->all() as $id) {
            if ($id !== $current && in_array($id, $abandoned, true) && ! in_array($id, $live, true)) {
                $this->store->delete($id);
            }
        }

        $named = [];

        foreach ($this->store->all() as $id) {
            foreach (StageValidator::locked($this->store->path($id)) as $package) {
                $named[$package['name'].'/'.($package['version'] ?? '')] = true;

                if (is_string($package['dist']['url'] ?? null)) {
                    $named[str_replace('\\', '/', $package['dist']['url'])] = true;
                }
            }
        }

        $packages = $this->store->root().'/packages';

        foreach (glob("{$packages}/*/*/*", GLOB_ONLYDIR) ?: [] as $folder) {
            $relative = substr(str_replace('\\', '/', $folder), strlen($packages) + 1);

            if (! isset($named[$relative]) && ! isset($named[str_replace('\\', '/', $folder)])) {
                File::deleteDirectory($folder);
                @rmdir(dirname($folder));
                @rmdir(dirname($folder, 2));
            }
        }
    }

    /**
     * Text the installer records, with every saved source's key replaced:
     * a request's reason, steps and report reach the browser, and Composer
     * or a source may repeat a key it was given.
     *
     * @template T of string|array<mixed>|null
     *
     * @param  T  $value
     *
     * @return T
     */
    private function scrub(string|array|null $value): string|array|null
    {
        if ($value === null) {
            return null;
        }

        $secrets = [];

        foreach (ExtensionSourceRecord::query()->whereNotNull('credential')->get() as $record) {
            $key = (string) $record->credential;

            // A key too short to hide would blank ordinary words instead.
            if (strlen($key) >= 4) {
                $secrets[$key] = '[hidden]';
                $secrets[trim((string) json_encode($key), '"')] = '[hidden]';
            }
        }

        if ($secrets === []) {
            return $value;
        }

        uksort($secrets, fn (string $a, string $b): int => strlen($b) <=> strlen($a));

        if (is_string($value)) {
            return strtr($value, $secrets);
        }

        array_walk_recursive($value, function (mixed &$item) use ($secrets): void {
            if (is_string($item)) {
                $item = strtr($item, $secrets);
            }
        });

        return $value;
    }

    /** Deletes the request's release when it never went live. */
    private function discard(ExtensionRequest $request): void
    {
        $fresh = DB::table('extension_requests')->where('id', $request->id)->value('to_release');

        if ($request->action !== ExtensionAction::Rollback && is_string($fresh) && ReleaseStore::isId($fresh) && $fresh !== $this->store->current()) {
            $this->store->delete($fresh);
        }
    }

    /**
     * Writes a release's caches and stamp for this core. Returns why it
     * couldn't, or null.
     */
    private function stamp(string $id): ?string
    {
        $release = $this->store->path($id);
        $hash = $this->pins['hash'];
        $failed = $this->caches->write($release, $hash);

        if ($failed !== null) {
            return 'Teme couldn’t read the new release’s plugins and themes: '.$failed;
        }

        if ((! is_dir("{$release}/compat") && ! @mkdir("{$release}/compat", 0755)) || @touch("{$release}/compat/{$hash}") === false) {
            return 'Teme couldn’t mark the new release as checked.';
        }

        return null;
    }

    /** Stamps the current release for this core, which fits it without Composer. */
    private function finishFor(string $id): ?string
    {
        return $this->stamp($id);
    }

    /**
     * The source kind and saved source the request comes from.
     *
     * @return array{0: SourceKind|null, 1: ExtensionSource|null}
     */
    private function source(ExtensionRequest $request): array
    {
        if ($request->sourceKind === null) {
            return [null, null];
        }

        $record = $request->sourceId === null ? null : ExtensionSourceRecord::query()->find($request->sourceId);

        return [$this->sources->get($request->sourceKind), $record?->toSource()];
    }

    /**
     * COMPOSER_AUTH for every saved source the release uses, merged.
     *
     * @return array<string, mixed>
     */
    private function auth(): array
    {
        $auth = [];

        foreach (ExtensionSourceRecord::query()->get() as $record) {
            $kind = $this->sources->find($record->kind);

            if ($kind !== null) {
                $auth = array_replace_recursive($auth, $kind->auth($record->toSource()));
            }
        }

        return $auth;
    }

    private function stagePath(ExtensionRequest $request): string
    {
        $fresh = DB::table('extension_requests')->where('id', $request->id)->value('to_release');

        return $this->store->path((string) ($fresh ?? $request->toRelease));
    }

    /**
     * What the request ended with: each package of the new release, its
     * version and reference.
     *
     * @return array<string, mixed>
     */
    private function report(ExtensionRequest $request): array
    {
        $to = DB::table('extension_requests')->where('id', $request->id)->value('to_release');

        if (! is_string($to) || ! ReleaseStore::isId($to) || ! is_dir($this->store->path($to))) {
            return [];
        }

        $packages = [];

        foreach (StageValidator::locked($this->store->path($to)) as $package) {
            $packages[] = [
                'name' => $package['name'],
                'version' => (string) ($package['version'] ?? ''),
                'reference' => $package['dist']['reference'] ?? $package['source']['reference'] ?? null,
                'type' => $package['type'] ?? null,
            ];
        }

        $before = [];

        // The version it had, so the screen can offer it back (issue 1373).
        foreach ($request->action !== ExtensionAction::Update || $request->fromRelease === null || $request->fromRelease === '' ? [] : StageValidator::locked($this->store->path($request->fromRelease)) as $package) {
            if ($package['name'] === $request->package) {
                $before = ['before' => (string) ($package['version'] ?? '')];
            }
        }

        return ['release' => $to, 'packages' => $packages, ...$before];
    }

    /**
     * The codes of the plugins and themes that differ between two releases.
     *
     * @return array{0: list<string>, 1: list<string>}
     */
    private function touched(?string $from, string $to): array
    {
        $before = $from === null || $from === '' ? [] : self::packages($this->store->path($from));
        $after = self::packages($this->store->path($to));
        $plugins = [];
        $themes = [];

        foreach (array_keys($before + $after) as $name) {
            $old = $before[$name] ?? null;
            $new = $after[$name] ?? null;

            if ($old !== null && $new !== null && $old['reference'] === $new['reference'] && $old['version'] === $new['version']) {
                continue;
            }

            $entry = $new ?? $old;

            if ($entry['code'] !== null && $entry['kind'] === ExtensionKind::Plugin) {
                $plugins[] = $entry['code'];
            } elseif ($entry['code'] !== null && $entry['kind'] === ExtensionKind::Theme) {
                $themes[] = $entry['code'];
            }
        }

        return [array_values(array_unique($plugins)), array_values(array_unique($themes))];
    }

    /**
     * A release's plugins and themes by name: version, reference, kind and code.
     *
     * @return array<string, array{version: string, reference: mixed, kind: ExtensionKind|null, code: string|null}>
     */
    private static function packages(string $release): array
    {
        $packages = [];

        foreach (StageValidator::locked($release) as $package) {
            $kind = match ($package['type'] ?? null) {
                'teme-plugin' => ExtensionKind::Plugin,
                'teme-theme' => ExtensionKind::Theme,
                default => null,
            };
            $code = null;

            if ($kind !== null) {
                $manifest = json_decode((string) @file_get_contents("{$release}/vendor/{$package['name']}/{$kind->packageType()}.json"), true);
                $code = is_array($manifest) && is_string($manifest['code'] ?? null) ? $manifest['code'] : null;
            }

            $packages[$package['name']] = [
                'version' => (string) ($package['version'] ?? ''),
                'reference' => $package['dist']['reference'] ?? $package['source']['reference'] ?? null,
                'kind' => $kind,
                'code' => $code,
            ];
        }

        return $packages;
    }

    /**
     * Records a step, through the Operation.
     *
     * @param  array<string, mixed>|null  $needs
     */
    private function record(
        ExtensionRequest $request,
        RequestStep $current,
        string $state,
        ?string $detail = null,
        ?array $needs = null,
        ?RequestStatus $status = null,
        ?string $fromRelease = null,
        ?string $toRelease = null,
        ?RequestStep $step = null,
    ): void {
        app(RecordExtensionStep::class)->execute(new RecordExtensionStepInput(
            $request->id, $current, $state, $this->scrub($detail), $this->scrub($needs), $status, $fromRelease, $toRelease,
        ));

        if ($step !== null) {
            app(RecordExtensionStep::class)->execute(new RecordExtensionStepInput($request->id, $step, RequestStep::PENDING));
        }
    }

    /** The size of a folder in bytes. */
    private static function size(string $path): int
    {
        $size = 0;

        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS)) as $file) {
            if ($file instanceof SplFileInfo && $file->isFile() && ! $file->isLink()) {
                $size += $file->getSize();
            }
        }

        return $size;
    }
}
