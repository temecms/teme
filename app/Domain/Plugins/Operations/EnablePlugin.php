<?php

/**
 * Enables a plugin (I-3353, I-3442): a person who holds plugins.manage, after
 * their password, or the operator. Its manifest is checked and its code
 * scanned afresh, never from the cache, and what the person agreed to must
 * be what it asks for now; none of its public routes may collide with one
 * that answers already. Runs its waiting migrations inside the same
 * transaction, records that consent, for this exact version and by whom,
 * and clears its faults and stopped parts. Refused while a plugin it
 * requires isn't enabled at a version it accepts. Brings its content types
 * through ApplyPluginTypes. A plugin that declares itself safe for workers
 * is refused while the code scan finds a rule it breaks, and whether it
 * declared is recorded with the scan's version (issue 946). Returns its name.
 *
 * @package Teme
 * @since   0.7.0-alpha.2
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Plugins\Operations;

use App\Domain\Accounts\DeclaredAccounts;
use App\Domain\Ai\Plugins\PluginAiTasks;
use App\Domain\Cache\PageTags;
use App\Domain\Cards\Attributes\CardAttributeDeclarations;
use App\Domain\Cards\Plugin\CardFallbacks;
use App\Domain\Comments\Checks\CommentField;
use App\Domain\Plugins\Actions\DeclaredActions;
use App\Domain\Plugins\Area\PluginPermissions;
use App\Domain\Plugins\CodeScan;
use App\Domain\Plugins\Consent;
use App\Domain\Plugins\Consent\DeclaredConsent;
use App\Domain\Plugins\Console\CommandNames;
use App\Domain\Plugins\Dependencies;
use App\Domain\Plugins\Downloads\DeclaredDownloads;
use App\Domain\Plugins\FoundPlugin;
use App\Domain\Plugins\Jobs\ScheduleRunner;
use App\Domain\Plugins\ListFilters\ListFilterIndexes;
use App\Domain\Plugins\ListFilters\PluginListFilters;
use App\Domain\Plugins\Manifest;
use App\Domain\Plugins\Models\PluginRecord;
use App\Domain\Plugins\Operations\Concerns\AuthorizesPluginChanges;
use App\Domain\Plugins\Operations\Input\ApplyPluginTypesInput;
use App\Domain\Plugins\Operations\Input\EnablePluginInput;
use App\Domain\Plugins\Pages\MenuPlace;
use App\Domain\Plugins\PluginLoader;
use App\Domain\Plugins\PluginRecords;
use App\Domain\Plugins\PluginRegistry;
use App\Domain\Plugins\SettingHosts;
use App\Domain\Plugins\Slots\PluginSlots;
use App\Domain\Plugins\Slots\SlotProviders;
use App\Domain\Plugins\Stages\StageDeclarations;
use App\Domain\Plugins\Tables\PluginMigrations;
use App\Domain\Plugins\Tables\PluginTablesRefused;
use App\Domain\Plugins\Tools\DeclaredTool;
use App\Domain\Plugins\Tools\OfferedTools;
use App\Domain\Plugins\Types\PluginTypesFile;
use App\Domain\Plugins\Workers\WorkerScan;
use App\Domain\PublicRoutes\PublicRouteRegistry;
use App\Domain\PublicRoutes\RootFile;
use App\Domain\PublicRoutes\RouteCollisions;
use App\Domain\Security\SecurityEventType;
use App\Domain\Security\SecurityLog;
use App\Domain\Site\Consent\ConsentProvider;
use App\Domain\Sitemaps\Sitemaps;
use App\Domain\Support\Operations\BaseOperation;
use App\Domain\Types\TypeOwners;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Teme\Contracts\Cache\CacheKeysFor;
use Teme\Contracts\Insertions\InsertionsChanged;
use Teme\Contracts\Operations\OperationInput;
use Teme\Contracts\Operations\RequiresElevation;
use Teme\Contracts\Plugins\Capability;
use Throwable;

final class EnablePlugin extends BaseOperation implements RequiresElevation
{
    use AuthorizesPluginChanges;

    public function __construct(
        private readonly PluginRegistry $registry,
        private readonly PluginRecords $records,
        private readonly PluginMigrations $migrations,
        private readonly SecurityLog $log,
        private readonly PublicRouteRegistry $publicRoutes,
        private readonly RouteCollisions $routeCollisions,
        private readonly SettingHosts $settingHosts,
        private readonly ScheduleRunner $schedules,
        private readonly Dependencies $dependencies,
        private readonly ApplyPluginTypes $types,
        private readonly PluginListFilters $listFilters,
        private readonly ListFilterIndexes $listFilterIndexes,
    ) {}

    public function requiresElevation(OperationInput $input): bool
    {
        return true;
    }

    protected function validate(OperationInput $input): void
    {
        /** @var EnablePluginInput $input */
        $found = $this->registry->find($input->name);

        if ($found === null) {
            throw ValidationException::withMessages(['plugin' => ["No plugin is named \"{$input->name}\"."]]);
        }

        [$plugin, $worker] = $this->registry->freshWithWorkerScan($found);
        $manifest = $plugin->manifest;

        if ($plugin->problems !== [] || $manifest === null) {
            throw ValidationException::withMessages(['plugin' => [$plugin->problems[0] ?? 'The plugin has no teme-plugin.json.']]);
        }

        // A plugin that says it keeps nothing between requests must not break a rule the scan can see (issue 946).
        if ($manifest->workerSafe() && ! $worker->clean()) {
            throw ValidationException::withMessages(['plugin' => [$this->workerRefusal($worker)]]);
        }

        $same = $input->version === $manifest->version()
            && $this->sameSet($input->capabilities, $manifest->capabilities())
            && $this->sameSet($input->hosts, $manifest->hosts())
            && $this->sameSet($input->hooks, $manifest->hooks());

        // The hosts its settings name, when shown, are those they name now.
        $same = $same && ($input->settingHosts === [] || $this->sameSet($input->settingHosts, $this->settingHosts->current($manifest)));

        if (! $same) {
            throw ValidationException::withMessages(['plugin' => ['It asks for something different now. Look again before you turn it on.']]);
        }

        $this->refuseUnmetDependencies($manifest);

        // Two owners never answer one request: refused before anything is written (docs/proposals/plugin-public-routes.md).
        $enabled = PluginRecord::query()->where('state', PluginRecord::ENABLED)->orderBy('name')->get()->all();
        $collisions = $this->routeCollisions->against($this->publicRoutes->declaredBy($enabled), $manifest);

        // Nor one root file (docs/guides/developers/plugins/root-files.md).
        $others = array_values(array_filter(array_map(fn (PluginRecord $record): ?Manifest => $this->registry->find($record->name)?->manifest, $enabled)));
        $collisions = [...$collisions, ...$this->routeCollisions->rootFilesAgainst($others, $manifest)];

        if ($collisions !== []) {
            throw ValidationException::withMessages(['plugin' => $collisions]);
        }

        // Nor more list filters on one list than the lists hold, asked before its migrations run (issue 802); perform checks again under a lock.
        $refusedBeside = $this->listFilters->refusalBeside(PluginListFilters::declared($manifest), $input->name, PluginRecord::query()->where('state', PluginRecord::ENABLED)->get()->all());

        if ($refusedBeside !== null) {
            throw ValidationException::withMessages(['plugin' => [$refusedBeside]]);
        }

        // Nor a second consent provider: one site has one (docs/guides/developers/plugins/consent.md).
        $this->refuseSecondProvider($manifest, $input->name, $input->capabilities, $enabled);

        // Nor a console command that exists: a plugin never replaces one.
        $taken = CommandNames::taken($manifest, array_values(array_filter($others, fn (Manifest $other): bool => $other !== $manifest && $other->raw()['name'] !== $manifest->raw()['name'])));

        if ($taken !== []) {
            throw ValidationException::withMessages(['plugin' => [__('The command :name already exists, and a plugin may not replace a command.', ['name' => $taken[0]])]]);
        }

        // The administrator the operator names for its schedules must still manage plugins (docs/plans/plugin-sockets-1.md).
        if ($input->schedulesAs !== null && ! $this->schedules->mayManage($input->schedulesAs)) {
            throw ValidationException::withMessages(['plugin' => [__('No one who may manage plugins has that account.')]]);
        }

        $taken = PluginRecord::query()->where('code', $plugin->code)->where('name', '!=', $plugin->name)->value('name');

        if (is_string($taken)) {
            throw ValidationException::withMessages(['plugin' => ["The plugin code \"{$plugin->code}\" is already used by {$taken}."]]);
        }
    }

    protected function perform(OperationInput $input): string
    {
        /** @var EnablePluginInput $input */
        $now = CarbonImmutable::now();
        $code = (string) $this->registry->find($input->name)?->code;

        // The first time, a disabled row with every required column, then the real values under the lock.
        DB::table('plugins')->insertOrIgnore([
            'id' => strtolower((string) Str::ulid()),
            'name' => $input->name,
            'code' => $code,
            'state' => PluginRecord::DISABLED,
            'disabled_reason' => PluginRecord::BY_USER,
            'version' => $input->version,
            'consent' => '{}',
            'consented_at' => $now,
            'faults' => '{}',
            'quarantine' => '{}',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $record = PluginRecord::query()->where('name', $input->name)->lockForUpdate()->sole();
        $found = $this->registry->find($input->name) ?? throw ValidationException::withMessages(['plugin' => ["No plugin is named \"{$input->name}\"."]]);
        $manifest = $found->manifest ?? throw ValidationException::withMessages(['plugin' => ["No plugin is named \"{$input->name}\"."]]);

        // The plugins it needs, locked as DisablePlugin locks its own row, then checked again: a disable racing this enable waits, then sees it.
        $required = array_keys(Dependencies::required($manifest));

        if ($required !== []) {
            PluginRecord::query()->whereIn('name', $required)->orderBy('name')->lockForUpdate()->get();
            $this->refuseUnmetDependencies($manifest);
        }

        try {
            $migrations = $this->migrations->run($found, $record->migrations);
        } catch (PluginTablesRefused $refused) {
            throw ValidationException::withMessages(['plugin' => [$refused->getMessage()]]);
        }

        // Its list filters are checked against the tables its own migrations made, and against the other plugins' filters on each list, under a lock on every enabled plugin's row (issue 802). A refusal undoes the migrations too.
        $enabledRecords = PluginRecord::query()->where('state', PluginRecord::ENABLED)->orderBy('name')->lockForUpdate()->get()->all();
        $declaredFilters = PluginListFilters::declared($manifest);
        $refusedFilters = $this->listFilters->refusalBeside($declaredFilters, $input->name, $enabledRecords)
            ?? $this->listFilterIndexes->refusal($manifest, $this->migrations->ownedTables($migrations));

        if ($refusedFilters !== null) {
            throw ValidationException::withMessages(['plugin' => [$refusedFilters]]);
        }

        // Again under the lock: two providers enabled at once would both pass the first check.
        $this->refuseSecondProvider($manifest, $input->name, $input->capabilities, $enabledRecords);

        $consentedBy = $input->actorId() ?? $input->schedulesAs;
        // The permission lines agreed before, so an update gives only a role newly agreed to; under `before` once the installer has kept the yes (issue 2040).
        $before = is_array($record->consent['before'] ?? null) ? $record->consent['before'] : $record->consent;
        $agreedBefore = array_values(array_filter((array) ($before['permissions'] ?? []), is_string(...)));

        $record->fill([
            'code' => $code,
            'state' => PluginRecord::ENABLED,
            'disabled_reason' => null,
            'disabled_at' => null,
            'disabled_by' => null,
            'version' => $input->version,
            'consent' => [
                'capabilities' => $input->capabilities,
                'hosts' => $input->hosts,
                'hooks' => $input->hooks,
                'routes' => Consent::routeLines($manifest),
                ...$this->insertionHosts($manifest, $input->capabilities),
                ...$this->imports($found),
                ...$this->hostsFrom($manifest, $record->consent, $input->settingHosts),
                ...$this->permissions($manifest),
                ...(PluginAiTasks::consentOf($manifest) === [] ? [] : ['aiTasks' => PluginAiTasks::consentOf($manifest)]),
                // So an update that adds a kind of notice or a required plugin waits for a new yes (docs/plans/plugin-sockets-3.md).
                ...($declaredFilters === [] ? [] : ['listFilters' => $declaredFilters]),
                // What it adds to core cards and drafts, as checked now: what is offered is this snapshot (issues 472, 972).
                ...(CardAttributeDeclarations::declared($manifest) === [] ? [] : ['cardAttributes' => CardAttributeDeclarations::declared($manifest)]),
                ...(CardFallbacks::declared($manifest) === [] ? [] : ['cardFallbacks' => CardFallbacks::declared($manifest)]),
                ...(StageDeclarations::declared($manifest) === [] ? [] : ['stages' => StageDeclarations::declared($manifest)]),
                ...(StageDeclarations::importMap($manifest) === [] ? [] : ['importStatuses' => StageDeclarations::importMap($manifest)]),
                ...(Consent::declaredNotices($manifest) === [] ? [] : ['notices' => Consent::declaredNotices($manifest)]),
                ...(Consent::declaredRequires($manifest) === [] ? [] : ['requires' => Consent::declaredRequires($manifest)]),
                // So an action it asks another plugin to do, added in an update, waits for a new yes.
                ...(DeclaredActions::consentLines($manifest) === [] ? [] : ['asks' => DeclaredActions::consentLines($manifest)]),
                // So a provider's accounts it starts to use in an update ask again (docs/guides/developers/plugins/connected-accounts.md).
                ...(DeclaredAccounts::of($manifest) === [] ? [] : ['accounts' => array_keys(DeclaredAccounts::of($manifest))]),
                // So a larger file limit in an update asks again (docs/guides/developers/plugins/outbound-files.md).
                ...(DeclaredDownloads::declared($manifest) === null ? [] : ['downloads' => ['maxBytes' => DeclaredDownloads::declared($manifest)]]),
                // people.read stamp: invites, joins and owner names. Older grants keep running without it.
                ...(in_array(Capability::PeopleRead->value, $input->capabilities, true) ? ['peopleRead' => true] : []),
            ],
            // Its schedules run as this person: who enabled it, or whom the operator named.
            'consented_by' => $consentedBy === null ? null : (int) $consentedBy,
            'consented_at' => $now,
            // In everyone's menu: as the person said, else as it asks the first time, and as it was ever after (issue 1794).
            'in_menu' => $input->inMenu ?? ($record->enabled_at === null ? MenuPlace::asks($manifest->contributes()) : $record->in_menu),
            'enabled_at' => $now,
            // Enabling again is the manual clear of what Teme stopped.
            'faults' => [],
            'quarantine' => [],
            'migrations' => $migrations,
            // Whether it declared itself safe for workers, and which scan passed it (issue 946).
            'worker_safe' => $manifest->workerSafe(),
            'worker_scan' => $manifest->workerSafe() ? CodeScan::WORKER_SCAN : null,
        ])->save();

        // It hands over exactly the tools it declares, each that changes things able to preview (issue 785); a refusal undoes the enable.
        $this->refuseUnofferedTools($found, $record);

        // Its content types, taxonomies and fields, and back again those it brought before (docs/architecture/plugins.md, *Content types from a plugin*).
        if (PluginTypesFile::declared($manifest) !== null || TypeOwners::ownedBy($input->name) !== ['types' => [], 'taxonomies' => [], 'fields' => []]) {
            $this->types->execute(new ApplyPluginTypesInput($input->name, $input->actorId()));
        }

        // Its permissions, made once and given to administrators and the roles it names (docs/plans/plugin-sockets-2.md, A1).
        PluginPermissions::ensure($code, PluginPermissions::declared($manifest), $agreedBefore);

        $this->log->record(SecurityEventType::PluginEnabled, $input->actorId(), context: [
            'plugin' => $input->name,
            'version' => $input->version,
            'capabilities' => $input->capabilities,
            'hosts' => $input->hosts,
            ...($input->actorId() === null && $input->schedulesAs !== null ? ['schedules_as' => $input->schedulesAs] : []),
        ]);
        // A stored "not found" at an address its root files now answer goes too (docs/guides/developers/plugins/root-files.md).
        $this->purgeAfterCommit(new CacheKeysFor(CacheKeysFor::SITE, 'plugin:'.$code, ['plugin:'.$code, ...(RootFile::declaredIn($manifest) === [] ? [] : [PageTags::ROOT_FILES]), ...(CommentField::changesForms($manifest) ? [PageTags::DISCUSSION] : [])]));

        // Every page is drawn again with its head tags and structured data, and the sitemaps with its own (docs/guides/developers/plugins/seo.md).
        $seoTags = [
            ...(in_array(Capability::PagesHead->value, $input->capabilities, true) ? [PageTags::SEO] : []),
            ...(in_array(Capability::Sitemaps->value, $input->capabilities, true) ? [Sitemaps::CACHE_TAG] : []),
        ];

        if ($seoTags !== []) {
            $this->purgeAfterCommit(new CacheKeysFor(CacheKeysFor::SITE, 'plugin:'.$code, $seoTags));
        }

        // Every page is drawn again with its headers, and with or without the consent loader that holds marked scripts, after commit;
        // and with an image service's addresses, as pages drawn with core's own aren't marked (issue 1598).
        if (array_intersect([Capability::PagesHeaders->value, Capability::SiteConsent->value], $input->capabilities) !== [] || SlotProviders::provides($manifest, PluginSlots::IMAGE_SERVICE)) {
            $this->purgeAfterCommit(new CacheKeysFor(CacheKeysFor::SITE, PageTags::EVERYTHING, [PageTags::EVERYTHING]));
        }

        // Every stored feed is drawn again with its links, after commit (docs/plans/plugin-sockets-1.md, A3).
        if (($manifest->contributes()['feedLinks'] ?? []) !== []) {
            $this->purgeAfterCommit(new CacheKeysFor(CacheKeysFor::SITE, 'plugin:'.$code, [PageTags::FEED_LINKS]));
        }

        // Pages drawn before it was enabled are drawn again with its insertions and link attributes, after commit (I-064).
        if (array_intersect([Capability::ContentInsert->value, Capability::PagesInsert->value, Capability::ContentLinks->value], $input->capabilities) !== []) {
            app(InsertionsChanged::class)->notify();
        }

        DB::afterCommit(fn () => $this->records->changed());

        return $input->name;
    }

    /**
     * Refuses when this plugin would be a second consent provider, naming the first.
     *
     * @param  list<string>  $capabilities  the capabilities being agreed to
     * @param  list<PluginRecord>  $enabled  the enabled plugins' rows
     *
     * @throws ValidationException
     */
    private function refuseSecondProvider(Manifest $manifest, string $name, array $capabilities, array $enabled): void
    {
        if (! DeclaredConsent::isProvider($manifest->contributes()) || ! in_array(Capability::SiteConsent->value, $capabilities, true)) {
            return;
        }

        $first = array_values(array_filter(app(ConsentProvider::class)->among($enabled), fn (string $other): bool => $other !== $name))[0] ?? null;

        if ($first !== null) {
            throw ValidationException::withMessages(['plugin' => [__('The plugin :first already decides which scripts may run before a reader agrees. A site has one: turn it off before you turn this one on.', ['first' => $first])]]);
        }
    }

    /**
     * Refuses when the plugin, granted tools, doesn't hand over exactly the
     * tools its manifest declares (issue 785), built as boot builds it.
     *
     * @throws ValidationException
     */
    private function refuseUnofferedTools(FoundPlugin $found, PluginRecord $record): void
    {
        $declared = $found->manifest === null ? [] : DeclaredTool::all($found->manifest);

        if ($declared === [] || ! in_array(Capability::Tools->value, (array) ($record->consent['capabilities'] ?? []), true)) {
            return;
        }

        try {
            $refusal = OfferedTools::refusal(app(PluginLoader::class)->instance($found, $record), $declared);
        } catch (Throwable $failure) {
            $refusal = __('Teme couldn’t start it to check its tools: :error', ['error' => $failure->getMessage()]);
        }

        if ($refusal !== null) {
            throw ValidationException::withMessages(['plugin' => [$refusal]]);
        }
    }

    /**
     * Why a plugin that declares itself safe for workers is refused: the
     * first finding's file, line and sentence, and how many more there are,
     * as the code scan names a use of Teme's own code.
     */
    private function workerRefusal(WorkerScan $worker): string
    {
        $first = $worker->findings[0];
        $refusal = __('It declares workerSafe, but :file, line :line, breaks a worker-safety rule. :why', ['file' => $first->file, 'line' => $first->line, 'why' => $first->sentence]);
        $more = count($worker->findings) - 1;

        return $more > 0 ? $refusal.' '.__('(and :count more)', ['count' => $more]) : $refusal;
    }

    /**
     * The permissions it declares, kept with the consent so a new one, or a
     * new role given one, asks again; none for a plugin that declares none.
     *
     * @return array{permissions?: list<string>}
     */
    private function permissions(Manifest $manifest): array
    {
        $lines = PluginPermissions::consentLines($manifest);

        return $lines === [] ? [] : ['permissions' => $lines];
    }

    /**
     * The names the plugin declares to import, kept with the consent so an
     * import hands it only those agreed to (I-349); nothing when it declares none.
     *
     * @return array{}|array{imports: array{options: list<string>, postTypes: array<string, list<string>>, userMeta: list<string>, termMeta: list<string>}}
     */
    private function imports(FoundPlugin $found): array
    {
        $declared = $found->manifest === null ? [] : Consent::declaredImports($found->manifest);

        return $declared === [] ? [] : ['imports' => $declared];
    }

    /**
     * Refuses, naming the first, when a plugin it needs isn't enabled at a
     * version it accepts, or it listens to a plugin's hook without requiring
     * that plugin (docs/plans/plugin-sockets-3.md).
     *
     * @throws ValidationException
     */
    private function refuseUnmetDependencies(Manifest $manifest): void
    {
        $why = $this->dependencies->problems($manifest)[0] ?? $this->dependencies->unmet($manifest, fresh: true);

        if ($why !== null) {
            throw ValidationException::withMessages(['plugin' => [$why]]);
        }
    }

    /**
     * The settings it takes hosts from and the hosts agreed in them, kept
     * with the consent (docs/plans/plugin-sockets-1.md, A2): those agreed now,
     * and those a person agreed before, on its settings page; nothing when it
     * takes none.
     *
     * @param  array<string, mixed>  $before  the consent recorded before
     * @param  list<string>  $agreed
     *
     * @return array{}|array{hostsFrom: list<string>, settingHosts: list<string>, settingHostsAgreed?: list<mixed>, recordHosts?: array<string, mixed>}
     */
    private function hostsFrom(Manifest $manifest, array $before, array $agreed): array
    {
        $keys = SettingHosts::declared($manifest);

        if ($keys === []) {
            return [];
        }

        $earlier = array_values(array_filter((array) ($before['settingHosts'] ?? []), is_string(...)));
        $history = is_array($before['settingHostsAgreed'] ?? null) ? array_values($before['settingHostsAgreed']) : [];

        return [
            'hostsFrom' => $keys,
            'settingHosts' => array_values(array_unique([...$earlier, ...$agreed])),
            ...($history === [] ? [] : ['settingHostsAgreed' => $history]),
            ...(is_array($before['recordHosts'] ?? null) ? ['recordHosts' => $before['recordHosts']] : []),
        ];
    }

    /**
     * The hosts its inserted content may load from, kept with the consent so
     * a later version that adds one waits for another yes; nothing for a
     * plugin that inserts nothing or declares none
     * (docs/plans/plugin-sockets-2.md, B3).
     *
     * @param  list<string>  $capabilities
     *
     * @return array{}|array{csp: array<string, list<string>>}
     */
    private function insertionHosts(Manifest $manifest, array $capabilities): array
    {
        if (! in_array(Capability::ContentInsert->value, $capabilities, true) && ! in_array(Capability::PagesInsert->value, $capabilities, true)) {
            return [];
        }

        $declared = Consent::declaredInsertionHosts($manifest);

        return $declared === [] ? [] : ['csp' => $declared];
    }

    /**
     * @param  list<string>  $a
     * @param  list<string>  $b
     */
    private function sameSet(array $a, array $b): bool
    {
        $a = array_values(array_unique($a));
        $b = array_values(array_unique($b));
        sort($a);
        sort($b);

        return $a === $b;
    }
}
