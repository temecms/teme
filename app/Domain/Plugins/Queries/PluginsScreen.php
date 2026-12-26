<?php

/**
 * What Manage › Plugins shows (I-3353, I-3442): every plugin from PluginList
 * with its badge, reason, the access it asks for in words and as the plain
 * lists the enable request posts back, what the person agreed to before,
 * which action the row offers, and the tables recorded for removing data;
 * its manifest's words in the person's language.
 * It reads each plugin's files only as text and runs none of its code.
 *
 * @package Teme
 * @since   0.7.0-alpha.2
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Plugins\Queries;

use App\Domain\Accounts\AccountProviders;
use App\Domain\Accounts\DeclaredAccounts;
use App\Domain\Ai\Plugins\DeclaredAiTask;
use App\Domain\Ai\Plugins\PluginAiTasks;
use App\Domain\Extensions\Queries\ExtensionsScreen;
use App\Domain\Plugins\Area\PluginPermissions;
use App\Domain\Plugins\Consent;
use App\Domain\Plugins\Downloads\DeclaredDownloads;
use App\Domain\Plugins\Editor\DeclaredPanel;
use App\Domain\Plugins\Editor\PanelValidator;
use App\Domain\Plugins\Manifest;
use App\Domain\Plugins\ManifestText;
use App\Domain\Plugins\Models\PluginRecord;
use App\Domain\Plugins\Notices\DeclaredNotices;
use App\Domain\Plugins\Pages\DeclaredPages;
use App\Domain\Plugins\Pages\MenuPlace;
use App\Domain\Plugins\PluginRegistry;
use App\Domain\Plugins\PluginState;
use App\Domain\Plugins\PluginWords;
use App\Domain\Plugins\RecordHosts;
use App\Domain\Plugins\Scripts\ScriptSize;
use App\Domain\Plugins\Scripts\UndeclaredScripts;
use App\Domain\Plugins\SecurityLines\DeclaredSecurityKinds;
use App\Domain\Plugins\Seo\SeoDeclarations;
use App\Domain\Plugins\Tables\PluginMigrations;
use App\Domain\Plugins\Tools\DeclaredTool;
use App\Domain\Plugins\Types\PluginTypesReport;
use App\Domain\Settings\Models\SettingsGroupRecord;
use Illuminate\Support\Facades\DB;
use Teme\Contracts\Plugins\Capability;

final readonly class PluginsScreen
{
    /** The states a row in the Needs attention tab can be in. */
    private const array NEEDS_ATTENTION = [
        PluginState::Waiting,
        PluginState::CantBeUsed,
        PluginState::CodeGone,
        PluginState::StoppedByTeme,
        PluginState::SomePartsStopped,
    ];

    public function __construct(
        private PluginList $list,
        private PluginRegistry $registry,
        private PluginMigrations $migrations,
        private ExtensionsScreen $extensions,
        private RecordHosts $recordHosts,
    ) {}

    /**
     * Returns every plugin as the page draws it.
     *
     * @return list<array<string, mixed>>
     */
    public function rows(): array
    {
        $records = PluginRecord::query()->get()->keyBy('name');
        $rows = $this->list->all();
        $paths = [];

        foreach ($rows as $row) {
            $found = $this->registry->find($row->name);

            if ($found !== null) {
                $paths[$row->name] = $found->path;
            }
        }

        $origins = $this->extensions->origins($paths);

        return array_map(function (PluginRow $row) use ($records, $origins): array {
            $record = $records->get($row->name);
            $enabled = $record !== null && $record->state === PluginRecord::ENABLED;
            $hosts = $row->asks['hosts'];
            $manifest = $this->registry->find($row->name)?->manifest;
            $newImports = $manifest !== null && $row->consent !== [] && array_key_exists('imports', Consent::added($row->consent, $manifest));
            $aiTasks = $manifest === null ? [] : PluginAiTasks::of($manifest);
            $newAiTasks = $row->consent === [] ? [] : ($row->added['aiTasks'] ?? []);

            $tables = $record === null ? [] : $this->tables($record);
            $saved = SettingsGroupRecord::query()->find('plugin.'.$row->code);
            // Whether items may hold its own values: it declares fields of its own, or its code is gone. Counted only when the dialog asks (issue 856).
            $savedData = ['saved' => $saved !== null, 'secrets' => count($saved->secrets ?? []), 'mayHoldValues' => $record !== null && (! $enabled || $row->state === PluginState::CodeGone) && ($manifest === null || SeoDeclarations::section($manifest) !== null)];
            // Its manifest's words in the person's language, from its own lang folder (docs/plans/plugin-sockets-2.md).
            $words = ManifestText::for($row->code);
            $locale = app()->getLocale();
            $notices = $manifest === null ? [] : array_column(DeclaredNotices::of($manifest), 'label');
            $securityKinds = $manifest === null ? [] : array_values(DeclaredSecurityKinds::of($manifest));
            $downloadBytes = $manifest === null ? null : DeclaredDownloads::declared($manifest);
            $tools = $manifest === null ? [] : DeclaredTool::all($manifest);
            $accountNames = $manifest === null ? [] : $this->accountNames($manifest);

            return [
                'name' => $row->name,
                'code' => $row->code,
                'label' => $words->text($row->label, $locale),
                'version' => $row->version,
                'description' => $words->text($row->description, $locale),
                'author' => $row->author,
                'authorUrl' => $row->authorUrl,
                'homepage' => $row->homepage,
                'icon' => $row->icon,
                'state' => $row->state->value,
                'badge' => $row->state->label(),
                'reason' => $row->reason,
                // Why its schedules don't run, shown as a warning in its row (docs/plans/plugin-sockets-1.md).
                'schedules' => $row->schedules,
                // How big its declared scripts are, compressed, and whether they pass the budget: a warning, never a block (docs/guides/developers/plugins/scripts.md).
                'scripts' => ScriptSize::of($this->registry->find($row->name)),
                // Whether this version was found writing scripts straight into pages, undeclared, as kept on its row: a warning on its row and in its consent dialog, never a block.
                'undeclaredScripts' => $record !== null && UndeclaredScripts::recordedIn($record->faults, $row->version),
                'enabled' => $enabled,
                'offWithAll' => $record?->disabled_reason === PluginRecord::WITH_ALL,
                'needsAttention' => in_array($row->state, self::NEEDS_ATTENTION, true),
                'action' => $this->action($row, $enabled, $newImports || ($row->added['aiTasks'] ?? []) !== []),
                'hasSettings' => $this->labels($manifest?->contributes()['settings'] ?? null) !== [],
                'adds' => $this->places($manifest, $words, $locale),
                // Whether it asks to be in everyone's menu, in which part, and whether the turn-on dialog has that ticked (issue 1794).
                'menu' => $manifest === null || ! MenuPlace::asks($manifest->contributes()) ? null : [
                    'fits' => MenuPlace::of($manifest->contributes())->value,
                    'ticked' => $record?->enabled_at === null || $record->in_menu,
                ],
                // Each tool it offers on the management API, for the dialog's "Tools it offers" (issue 785).
                'tools' => $this->toolRows($manifest, $tools, $words, $locale),
                // Every setting's label, shown in a collapsed part of the consent and details dialogs, never as a line of its own (issue 877).
                'settings' => array_map(fn (string $label): string => $words->text($label, $locale), $this->labels($manifest?->contributes()['settings'] ?? null)),
                'agreedVersion' => $record?->version,
                'agreed' => [
                    ...$this->accessLines($row->consent['capabilities'] ?? [], $row->consent['hosts'] ?? [], [], [], $row->consent['routes'] ?? [], [], Consent::agreedImports($row->consent), false, array_values(array_filter($aiTasks, fn (DeclaredAiTask $task): bool => array_key_exists($task->id, is_array($row->consent['aiTasks'] ?? null) ? $row->consent['aiTasks'] : []))), notices: $notices, securityKinds: $securityKinds, downloadBytes: isset($row->consent['downloads']) ? $row->consent['downloads']['maxBytes'] : null, tools: count($tools), accounts: $accountNames, plugin: $words->text($row->label, $locale)),
                    ...$this->insertionHostsLine($this->agreedInsertionHosts($row->consent), false),
                    ...$this->permissionLines($manifest, (array) ($row->consent['permissions'] ?? []), false),
                    ...$this->panelLines($manifest, $row->consent['capabilities'] ?? []),
                    ...$this->seoLines($manifest, $row->consent['capabilities'] ?? []),
                ],
                // Everything is new at a first enable, so NEW marks only what an update adds to an earlier agreement.
                'asks' => [...$this->accessLines(
                    $row->asks['capabilities'],
                    $hosts,
                    // A kind of notice no one agreed to marks the notices line NEW.
                    $row->consent === [] ? [] : [...$row->added['capabilities'], ...(($row->added['notices'] ?? []) === [] ? [] : [Capability::NoticesSend->value]), ...(($row->added['accounts'] ?? []) === [] ? [] : [Capability::AccountsUse->value])],
                    $row->consent === [] ? [] : $row->added['hosts'],
                    $manifest === null ? [] : Consent::routeLines($manifest),
                    $row->consent === [] ? [] : $row->added['routes'],
                    $manifest?->imports() ?? [],
                    $newImports,
                    $aiTasks,
                    $newAiTasks,
                    notices: $notices,
                    securityKinds: $securityKinds,
                    downloadBytes: $downloadBytes,
                    tools: count($tools),
                    accounts: $accountNames,
                    plugin: $words->text($row->label, $locale),
                ), ...$this->insertionHostsLine(
                    $manifest === null ? [] : array_merge(...array_values(Consent::declaredInsertionHosts($manifest))),
                    $row->consent !== [] && ($row->added['insertionHosts'] ?? []) !== [],
                ), ...$this->permissionLines($manifest, null, $row->consent !== [] && ($row->added['permissions'] ?? []) !== []), ...$this->panelLines($manifest, null), ...$this->seoLines($manifest, null)],
                'listensFor' => array_map(PluginWords::hook(...), $row->asks['hooks']),
                // The plugins it needs, then those that need it, by their own names (docs/plans/plugin-sockets-3.md).
                'requires' => array_map(fn (string $name): array => [
                    'words' => $this->labelOf($name),
                    'new' => $row->consent !== [] && in_array($name, $row->added['requires'] ?? [], true),
                ], $manifest === null ? [] : Consent::declaredRequires($manifest)),
                'requiredBy' => array_map($this->labelOf(...), $row->requiredBy),
                'shown' => ['version' => $row->version, ...$row->asks],
                'agreedBefore' => $row->consent !== [],
                'asksMore' => $row->added['capabilities'] !== [] || $row->added['hosts'] !== [] || $row->added['routes'] !== [] || ($row->added['insertionHosts'] ?? []) !== [] || ($row->added['permissions'] ?? []) !== [] || $newImports || $newAiTasks !== [] || ($row->added['notices'] ?? []) !== [] || ($row->added['requires'] ?? []) !== [] || ($row->added['asks'] ?? []) !== [] || ($row->added['accounts'] ?? []) !== [],
                // The hosts people named that it may reach, or that wait for a yes; null when it takes none (issue 469).
                'hosts' => $enabled && $manifest !== null ? $this->recordHosts->listed($record, $manifest) : null,
                'tables' => $tables,
                // What removing its data also takes: its saved settings, how many secrets, and whether items may hold its own values.
                'savedData' => $savedData,
                'ai' => $row->ai,
                // Same rule as RemovePluginData: disabled (or code gone) and tables, saved settings or values on items left.
                'canRemoveData' => ($tables !== [] || $savedData['saved'] || $savedData['mayHoldValues']) && (! $enabled || $row->state === PluginState::CodeGone),
                // Installed from the admin, or part of the site's build (I-211).
                'origin' => $origins[$row->name]['origin'] ?? 'image',
                'source' => $origins[$row->name]['source'] ?? null,
                // Same rule as ForgetPlugin: disabled, package gone, and no tables left.
                // Uninstall… is offered while Teme holds a record of it; an enabled plugin's shows greyed.
                'canUninstall' => $record !== null,
                'canForget' => ! $enabled && ($manifest === null) && ($record === null || $this->migrations->ownedTables($record->migrations) === []),
                // What its types file last changed, by outcome then type (issue 626).
                // Uses the record already loaded for this row; FieldRegistry caches labels.
                'typesChanges' => is_array($record?->types['report'] ?? null)
                    ? PluginTypesReport::groups($record->types['report'])
                    : [],
            ];
        }, $rows);
    }

    /**
     * What a new version asks for that was never agreed to, in the words the consent dialog uses (issue 1373).
     *
     * @param  array<string, mixed>  $consent
     *
     * @return list<string>
     *
     * @since 3.0.0
     */
    public function newAccess(Manifest $manifest, array $consent): array
    {
        $added = Consent::added($consent, $manifest);
        $notices = array_column(DeclaredNotices::of($manifest), 'label');
        $lines = [
            ...$this->accessLines(
                $manifest->capabilities(),
                $manifest->hosts(),
                [...$added['capabilities'], ...(($added['notices'] ?? []) === [] ? [] : [Capability::NoticesSend->value]), ...(($added['accounts'] ?? []) === [] ? [] : [Capability::AccountsUse->value])],
                $added['hosts'],
                Consent::routeLines($manifest),
                $added['routes'],
                $manifest->imports(),
                array_key_exists('imports', $added),
                PluginAiTasks::of($manifest),
                $added['aiTasks'] ?? [],
                notices: $notices,
                securityKinds: array_values(DeclaredSecurityKinds::of($manifest)),
                downloadBytes: DeclaredDownloads::declared($manifest),
                tools: count(DeclaredTool::all($manifest)),
                accounts: $this->accountNames($manifest),
                plugin: $manifest->label(),
            ),
            ...$this->insertionHostsLine(array_merge(...array_values(Consent::declaredInsertionHosts($manifest))), ($added['insertionHosts'] ?? []) !== []),
            ...$this->permissionLines($manifest, null, ($added['permissions'] ?? []) !== []),
            ...array_map(fn (string $name): array => ['words' => __('Work together with :plugin', ['plugin' => $this->labelOf($name)]), 'new' => true], $added['requires'] ?? []),
        ];
        $new = array_values(array_unique(array_column(array_filter($lines, fn (array $line): bool => $line['new']), 'words')));

        return $new === [] ? [__('More than you agreed to before')] : $new;
    }

    /**
     * A line for each permission the plugin declares, who it is given to and
     * what it lets them do (docs/plans/plugin-sockets-2.md, A1); with
     * $agreed, only those whose id was agreed.
     *
     * @param  list<mixed>|null  $agreed
     *
     * @return list<array{words: string, new: bool}>
     */
    private function permissionLines(?Manifest $manifest, ?array $agreed, bool $new): array
    {
        if ($manifest === null) {
            return [];
        }

        $lines = [];

        foreach (PluginPermissions::declared($manifest) as $index => $permission) {
            if ($agreed === null || in_array($permission['id'], $agreed, true)) {
                $lines[] = ['words' => PluginPermissions::consentWords($manifest)[$index], 'new' => $new];
            }
        }

        return $lines;
    }

    /**
     * Each tool the manifest declares, as the consent dialog lists it: its
     * label and description, whether it changes things, and the permission a
     * person needs, by its label for one of the plugin's own and its name
     * for one of Teme's; null when only administrators may run it.
     *
     * @param  list<DeclaredTool>  $tools
     *
     * @return list<array{id: string, label: string, description: string, writes: bool, permission: string|null}>
     */
    private function toolRows(?Manifest $manifest, array $tools, ManifestText $words, string $locale): array
    {
        $own = [];

        foreach ($manifest === null ? [] : PluginPermissions::declared($manifest) as $permission) {
            $own[$permission['id']] = $words->text($permission['label'], $locale);
        }

        return array_map(fn (DeclaredTool $tool): array => [
            'id' => $tool->id,
            'label' => $words->text($tool->label, $locale),
            'description' => $words->text($tool->description, $locale),
            'writes' => $tool->writes(),
            'permission' => $tool->permission === null ? null : ($own[$tool->permission] ?? $tool->permission),
        ], $tools);
    }

    /**
     * One line for each editor panel the manifest declares; for what was
     * agreed, only once both capabilities a panel needs were.
     *
     * @param  list<string>|null  $agreed  the capabilities agreed, or null for what it asks
     *
     * @return list<array{words: string, new: bool}>
     */
    private function panelLines(?Manifest $manifest, ?array $agreed): array
    {
        if ($manifest === null || ($agreed !== null && array_diff(array_column(PanelValidator::NEEDS, 'value'), $agreed) !== [])) {
            return [];
        }

        return array_map(fn (string $words): array => ['words' => $words, 'new' => false], DeclaredPanel::consentWords($manifest));
    }

    /**
     * The lines for what the manifest declares for search engines: its
     * checks, its Search and social tab and its sitemaps
     * (docs/guides/developers/plugins/seo.md).
     *
     * @param  list<string>|null  $agreed  the capabilities agreed, or null for what it asks
     *
     * @return list<array{words: string, new: bool}>
     */
    private function seoLines(?Manifest $manifest, ?array $agreed): array
    {
        return $manifest === null ? [] : array_map(fn (string $words): array => ['words' => $words, 'new' => false], SeoDeclarations::consentWords($manifest, $agreed));
    }

    /**
     * The line naming the hosts a plugin's inserted content loads from, or
     * none when it declares none (docs/plans/plugin-sockets-2.md, B3).
     *
     * @param  list<string>  $hosts
     *
     * @return list<array{words: string, new: bool}>
     */
    private function insertionHostsLine(array $hosts, bool $new): array
    {
        $hosts = array_values(array_unique($hosts));

        return $hosts === [] ? [] : [['words' => PluginWords::insertionHosts($hosts), 'new' => $new]];
    }

    /**
     * The hosts agreed to for a plugin's inserted content, of every kind.
     *
     * @param  array<string, mixed>  $consent
     *
     * @return list<string>
     */
    private function agreedInsertionHosts(array $consent): array
    {
        $hosts = [];

        foreach (is_array($consent['csp'] ?? null) ? $consent['csp'] : [] as $listed) {
            foreach (is_array($listed) ? $listed : [] as $host) {
                if (is_string($host)) {
                    $hosts[] = $host;
                }
            }
        }

        return $hosts;
    }

    /**
     * A found plugin's own label, or its Composer name when it isn't found.
     */
    private function labelOf(string $name): string
    {
        return $this->registry->find($name)?->manifest?->label() ?? $name;
    }

    /**
     * The plugin's recorded tables with approximate row counts (-1 unknown).
     *
     * @return list<array{name: string, rows: int}>
     */
    private function tables(PluginRecord $record): array
    {
        $names = $this->migrations->existingOwnedTables($record->migrations);

        if ($names === []) {
            return [];
        }

        $estimates = DB::table('pg_class')->whereIn('relname', $names)->pluck('reltuples', 'relname');

        return array_map(function (string $name) use ($estimates): array {
            $estimate = $estimates[$name] ?? null;
            $rows = is_numeric($estimate) && (float) $estimate >= 0 ? (int) round((float) $estimate) : -1;

            return ['name' => $name, 'rows' => $rows];
        }, $names);
    }

    /**
     * The places a plugin adds to the admin, each named once, in words
     * (issue 877): its settings with their count, its own screens, a shortcut, its panels in the editor, its columns
     * and actions on lists, and its buttons on its settings page. Not one line
     * per setting.
     *
     * @return list<string>
     */
    private function places(?Manifest $manifest, ManifestText $words, string $locale): array
    {
        $contributes = $manifest?->contributes() ?? [];
        $count = fn (mixed $entries): int => is_array($entries) ? count(array_filter($entries, is_array(...))) : 0;
        $lines = [];

        $settings = count($this->labels($contributes['settings'] ?? null));
        $area = $contributes['area'] ?? null;

        $own = array_values(array_filter(DeclaredPages::entries($contributes), fn (array $page): bool => in_array($page['place'], DeclaredPages::MENU, true)));

        if ($settings > 0) {
            $lines[] = trans_choice('Its settings (:count setting), on the Settings tab of its page|Its settings (:count settings), on the Settings tab of its page', $settings, ['count' => $settings]);
        }

        if ((is_array($area) && is_string($area['label'] ?? null)) || $own !== []) {
            $lines[] = __('Screens of its own, on its page');
        }

        // Records a settings file can carry (issue 966): no new capability, so one line naming them.
        $plurals = [];

        foreach (is_array($area) && is_array($area['records'] ?? null) ? $area['records'] : [] as $record) {
            if (is_array($record) && is_array($record['transfer'] ?? null) && is_string($record['plural'] ?? null)) {
                $plurals[] = $words->text($record['plural'], $locale);
            }
        }

        if ($plurals !== []) {
            $lines[] = PluginWords::recordsTransfer($plurals);
        }

        $toolsCards = array_values(array_filter(is_array($contributes['admin'] ?? null) ? $contributes['admin'] : [], fn (mixed $entry): bool => is_array($entry) && ($entry['surface'] ?? null) === 'tools'));

        if ($toolsCards !== []) {
            $card = is_string($toolsCards[0]['label'] ?? null) ? $words->text($toolsCards[0]['label'], $locale) : '';
            $lines[] = $card === '' ? __('A shortcut on its page') : __('A shortcut on its page, :card', ['card' => $card]);
        }

        $panels = $count($contributes['editorPanels'] ?? null);

        if ($panels > 0) {
            $lines[] = trans_choice('A panel in the editor|:count panels in the editor', $panels, ['count' => $panels]);
        }

        $columns = $count($contributes['columns'] ?? null);

        if ($columns > 0) {
            $lines[] = trans_choice('A column on a list|:count columns on lists', $columns, ['count' => $columns]);
        }

        $listActions = $count($contributes['listActions'] ?? null);

        if ($listActions > 0) {
            $lines[] = trans_choice('An action on a list|:count actions on lists', $listActions, ['count' => $listActions]);
        }

        $buttons = $count($contributes['actions'] ?? null);

        if ($buttons > 0) {
            $lines[] = trans_choice('A button on its settings page|:count buttons on its settings page', $buttons, ['count' => $buttons]);
        }

        return $lines;
    }

    /**
     * The names a plugin gave what it adds, as its manifest words them.
     *
     * @return list<string>
     */
    private function labels(mixed $entries): array
    {
        if (! is_array($entries)) {
            return [];
        }

        $labels = [];

        foreach ($entries as $entry) {
            if (is_array($entry) && is_string($entry['label'] ?? null) && $entry['label'] !== '') {
                $labels[] = $entry['label'];
            }
        }

        return $labels;
    }

    /**
     * The one button a row offers: enable, review access, run database
     * changes, disable, or none. $newImports also stands for AI tasks never
     * agreed to as they stand.
     *
     * @return 'enable'|'review'|'migrate'|'disable'|null
     */
    private function action(PluginRow $row, bool $enabled, bool $newImports): ?string
    {
        if ($row->state === PluginState::Waiting) {
            // Consent first: an update that asks for more access waits for that.
            return $row->added['capabilities'] !== [] || $row->added['hosts'] !== [] || $row->added['routes'] !== [] || ($row->added['insertionHosts'] ?? []) !== [] || ($row->added['permissions'] ?? []) !== [] || $newImports || ($row->added['notices'] ?? []) !== [] || ($row->added['requires'] ?? []) !== [] || ($row->added['asks'] ?? []) !== [] || ($row->added['accounts'] ?? []) !== [] ? 'review' : 'migrate';
        }

        if ($enabled) {
            return self::addsOnlyWiderPeopleRead($row, $newImports) ? 'review' : 'disable';
        }

        return in_array($row->state, [PluginState::NotEnabled, PluginState::Disabled, PluginState::StoppedByTeme], true) ? 'enable' : null;
    }

    /**
     * Whether an Enabled plugin's only addition is the wider people.read:
     * an older grant keeps running, and agreeing again adds the invite and
     * join events and owner names, so its row offers Review access.
     */
    private static function addsOnlyWiderPeopleRead(PluginRow $row, bool $newImports): bool
    {
        if ($row->consent === [] || $row->added['capabilities'] !== [Capability::PeopleRead->value] || $newImports) {
            return false;
        }

        foreach (['hosts', 'routes', 'insertionHosts', 'permissions', 'notices', 'requires', 'asks', 'accounts'] as $kind) {
            if (($row->added[$kind] ?? []) !== []) {
                return false;
            }
        }

        return true;
    }

    /**
     * The names of the providers whose connected accounts the plugin uses,
     * as people read them: a provider Teme doesn't know is named by its key.
     *
     * @return list<string>
     */
    private function accountNames(Manifest $manifest): array
    {
        $known = app(AccountProviders::class)->all();

        return array_map(fn (string $key): string => isset($known[$key]) ? $known[$key]->name : $key, array_keys(DeclaredAccounts::of($manifest)));
    }

    /**
     * The sentences for a list of capabilities, then each declared public
     * route in words (`METHOD path` is how it is stored), then each AI task with what it sends, each with
     * whether it is new.
     *
     * @param  list<string>  $capabilities
     * @param  list<string>  $hosts
     * @param  list<string>  $newCapabilities
     * @param  list<string>  $newHosts
     * @param  list<string>  $routes
     * @param  list<string>  $newRoutes
     * @param  array{options?: list<string>, postTypes?: array<string, list<string>>, userMeta?: list<string>, termMeta?: list<string>}  $imports
     * @param  list<DeclaredAiTask>  $aiTasks
     * @param  list<string>  $newAiTasks
     * @param  list<string>  $notices  the labels of the kinds of notice it declares
     * @param  list<string>  $securityKinds  the labels of the kinds of security log line it declares
     * @param  int  $tools  how many tools it declares (issue 785)
     * @param  list<string>  $accounts  the names of the providers whose connected accounts it uses
     *
     * @return list<array{words: string, new: bool}>
     */
    private function accessLines(array $capabilities, array $hosts, array $newCapabilities, array $newHosts = [], array $routes = [], array $newRoutes = [], array $imports = [], bool $newImports = false, array $aiTasks = [], array $newAiTasks = [], array $notices = [], array $securityKinds = [], ?int $downloadBytes = null, int $tools = 0, array $accounts = [], string $plugin = ''): array
    {
        $labels = array_map(fn (DeclaredAiTask $task): string => $task->label, $aiTasks);
        $lines = array_map(fn (string $capability): array => [
            'words' => PluginWords::capability($capability, $hosts, $imports, $labels, $notices, $securityKinds, $downloadBytes, $tools, $accounts),
            'new' => in_array($capability, $newCapabilities, true) || ($capability === 'http' && $newHosts !== []) || ($capability === Capability::ImportWordPress->value && $newImports),
        ], $capabilities);

        if (in_array(Capability::Ai->value, $capabilities, true)) {
            foreach ($aiTasks as $task) {
                $lines[] = ['words' => PluginWords::aiTask($task, $plugin), 'new' => in_array($task->id, $newAiTasks, true)];
            }
        }

        if (! in_array(Capability::RoutesPublic->value, $capabilities, true)) {
            return $lines;
        }

        foreach ($routes as $route) {
            $lines[] = [
                'words' => PluginWords::route($route),
                'new' => in_array($route, $newRoutes, true),
            ];
        }

        return $lines;
    }
}
