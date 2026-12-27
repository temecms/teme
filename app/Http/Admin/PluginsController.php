<?php

/**
 * Manage › Plugins: every plugin, what it asks for and where it stands, and
 * the enable, migrate and disable buttons, which call their Operations.
 * It changes nothing itself and starts no plugin: the page reads files only.
 *
 * @package Teme
 * @since   0.7.0-alpha.2
 * @license MIT
 */

declare(strict_types=1);

namespace App\Http\Admin;

use App\Domain\Ai\UsageLimits;
use App\Domain\Extensions\ExtensionKind;
use App\Domain\Extensions\ExtensionsAccess;
use App\Domain\Extensions\Operations\AskForUpdateCheck;
use App\Domain\Extensions\Operations\AskForUpdates;
use App\Domain\Extensions\Operations\Input\AskForUpdateCheckInput;
use App\Domain\Extensions\Operations\Input\AskForUpdatesInput;
use App\Domain\Extensions\PackagePictures;
use App\Domain\Extensions\Queries\ExtensionsScreen;
use App\Domain\Plugins\FoundPlugin;
use App\Domain\Plugins\ImportedBlocks\Queries\ImportedBlockConversionCards;
use App\Domain\Plugins\Operations\AgreePluginHosts;
use App\Domain\Plugins\Operations\ApplyImportedStages;
use App\Domain\Plugins\Operations\DisablePlugin;
use App\Domain\Plugins\Operations\EnablePlugin;
use App\Domain\Plugins\Operations\ForgetPlugin;
use App\Domain\Plugins\Operations\Input\AgreePluginHostsInput;
use App\Domain\Plugins\Operations\Input\ApplyImportedStagesInput;
use App\Domain\Plugins\Operations\Input\DisablePluginInput;
use App\Domain\Plugins\Operations\Input\EnablePluginInput;
use App\Domain\Plugins\Operations\Input\ForgetPluginInput;
use App\Domain\Plugins\Operations\Input\MigratePluginInput;
use App\Domain\Plugins\Operations\Input\PlacePluginInMenuInput;
use App\Domain\Plugins\Operations\Input\RemovePluginDataInput;
use App\Domain\Plugins\Operations\Input\RemovePluginHostInput;
use App\Domain\Plugins\Operations\Input\TakePluginOutInput;
use App\Domain\Plugins\Operations\Input\UninstallPluginInput;
use App\Domain\Plugins\Operations\MigratePlugin;
use App\Domain\Plugins\Operations\PlacePluginInMenu;
use App\Domain\Plugins\Operations\RemovePluginData;
use App\Domain\Plugins\Operations\RemovePluginHost;
use App\Domain\Plugins\Operations\TakePluginOut;
use App\Domain\Plugins\Operations\UninstallPlugin;
use App\Domain\Plugins\Pages\PluginHomes;
use App\Domain\Plugins\PluginAccess;
use App\Domain\Plugins\PluginPlaces;
use App\Domain\Plugins\PluginRegistry;
use App\Domain\Plugins\PluginSentences;
use App\Domain\Plugins\PluginSwitches;
use App\Domain\Plugins\PluginWords;
use App\Domain\Plugins\Queries\PluginList;
use App\Domain\Plugins\Queries\PluginRow;
use App\Domain\Plugins\Queries\PluginsScreen;
use App\Domain\Plugins\Queries\UninstallPreview;
use App\Domain\Plugins\Seo\PluginItemValues;
use App\Domain\Plugins\SettingHosts;
use App\Domain\SiteCode\Queries\PluginScriptsList;
use App\Domain\SiteCode\Queries\PluginWebsitesList;
use App\Domain\SiteCode\SiteCode;
use App\Http\Admin\Dev\TryPartsController;
use App\Http\Admin\Requests\EnablePluginRequest;
use App\Http\Controllers\Controller;
use Database\Seeders\RoleSeeder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Teme\Contracts\Plugins\Capability;

final class PluginsController extends Controller
{
    public function index(Request $request, PluginsScreen $screen, ExtensionsScreen $extensions, PluginRegistry $registry, SettingHosts $hosts, PluginHomes $homes): Response
    {
        $user = $request->user();

        abort_if($user === null, 403);

        $open = $homes->forUser($user);

        // Someone who doesn't manage plugins sees the ones they may open, and nothing to change (issue 1758).
        if (! $user->can(PluginAccess::MANAGE)) {
            abort_if($open === [], 403);

            return Inertia::render('plugins/open', ['plugins' => array_map(fn (array $home): array => [
                'code' => $home['code'],
                'label' => $home['label'],
                'description' => $home['description'],
                'icon' => $homes->iconUrl($home['code']),
                'href' => $home['href'],
            ], $open)]);
        }

        // Core's own words only: a plugin's language file never re-words what a person agrees to (docs/plans/plugin-sockets-1.md, A-W14).
        return app(PluginSentences::class)->coreOnly(fn (): Response => Inertia::render('plugins/index', [
            'plugins' => $this->permissionWords($screen->rows()),
            // Each plugin's own page, by its code, for the row's Open; none for one that opens nothing.
            'homes' => (object) array_column($open, 'href', 'code'),
            'settingHosts' => $this->settingHosts($registry, $hosts),
            // Site AI limits the consent dialog names as figures (I-320).
            'aiSite' => [
                'budgetMicrounits' => UsageLimits::budgetMicrounits(),
                'hourlyLimit' => UsageLimits::hourly(),
            ],
            // The scripts each plugin may run and the websites it may load from, in "What it may do" (issue 1879), for whoever may change site code.
            'codeLists' => fn (): ?array => $user->can(SiteCode::ABILITY) ? [
                'scripts' => app(PluginScriptsList::class)->all(),
                'websites' => app(PluginWebsitesList::class)->all(),
                'locked' => SiteCode::disallowed(),
            ] : null,
            // On a development site alone (issue 1789).
            'tryParts' => TryPartsController::offered() ? route('try-parts', [], false) : null,
            // Installing from the admin (I-211), for whoever may.
            'extensions' => $user->can(ExtensionsAccess::INSTALL) ? $extensions->data() : null,
            // Imported blocks a running plugin can take over, and how converting them goes (issue 970).
            'importedBlocks' => fn (): array => app(ImportedBlockConversionCards::class)->for($user),
        ]));
    }

    /**
     * Add a plugin (issue 1374): the directory, a ZIP or an address on GitHub, and what is installed, so
     * an install can end with turning it on.
     *
     * @since 3.0.0
     */
    public function add(PluginsScreen $screen, ExtensionsScreen $extensions, PluginRegistry $registry, SettingHosts $hosts): Response
    {
        return app(PluginSentences::class)->coreOnly(fn (): Response => Inertia::render('plugins/add', [
            'plugins' => $this->permissionWords($screen->rows()),
            'settingHosts' => $this->settingHosts($registry, $hosts),
            'aiSite' => [
                'budgetMicrounits' => UsageLimits::budgetMicrounits(),
                'hourlyLimit' => UsageLimits::hourly(),
            ],
            'extensions' => $extensions->data(),
        ]));
    }

    /**
     * The icon a plugin declares; the request names only the plugin. An SVG
     * is sent so that, opened on its own, it can run and fetch nothing.
     */
    public function icon(string $code, PluginRegistry $registry): BinaryFileResponse
    {
        $plugin = collect($registry->all())->first(fn (FoundPlugin $found): bool => $found->code === $code);
        $icon = $plugin?->manifest === null ? null : PackagePictures::find($plugin->path, $plugin->manifest->icon());

        if ($icon === null) {
            abort(404);
        }

        return response()->file($icon['path'], PackagePictures::headers($icon['type']));
    }

    /**
     * Enables a plugin with what the dialog showed. A refusal, such as a
     * plugin that now asks for something different, is a toast.
     */
    public function enable(EnablePluginRequest $request, string $code, PluginList $list, EnablePlugin $enable): RedirectResponse
    {
        return app(PluginSentences::class)->coreOnly(fn (): RedirectResponse => $this->enableAs($request, $code, $list, $enable));
    }

    private function enableAs(EnablePluginRequest $request, string $code, PluginList $list, EnablePlugin $enable): RedirectResponse
    {
        $row = $this->row($list, $code);

        try {
            $enable->execute(new EnablePluginInput(
                name: $row->name,
                version: $request->string('version')->toString(),
                capabilities: array_values($request->array('capabilities')),
                hosts: array_values($request->array('hosts')),
                hooks: array_values($request->array('hooks')),
                actorId: (string) $request->user()?->getAuthIdentifier(),
                settingHosts: array_values(array_filter($request->array('settingHosts'), is_string(...))),
                inMenu: $request->has('inMenu') ? $request->boolean('inMenu') : null,
            ));
        } catch (ValidationException $refused) {
            Inertia::flash('toast', ['type' => 'error', 'message' => (string) collect($refused->errors())->flatten()->first()]);

            return to_route('plugins.index');
        }

        $places = app(PluginPlaces::class)->sentence($row->name);
        Inertia::flash('toast', ['type' => 'success', 'message' => trim(__(':name is on: :places.', ['name' => $row->label, 'places' => $places]).' '.$list->typesReport($row->name))]);

        return to_route('plugins.index');
    }

    /**
     * Puts a plugin in the menu of everyone who may use it, or takes it out (issue 1794).
     *
     * @since 4.3.0
     */
    public function place(Request $request, string $code, PluginList $list, PlacePluginInMenu $place): RedirectResponse
    {
        $row = $this->row($list, $code);

        try {
            $placed = $place->execute(new PlacePluginInMenuInput($row->name, $request->boolean('everyone'), (string) $request->user()?->getAuthIdentifier()));
        } catch (ValidationException $refused) {
            Inertia::flash('toast', ['type' => 'error', 'message' => (string) collect($refused->errors())->flatten()->first()]);

            return back();
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => $placed
            ? __('Everyone who may use :name has it in their menu.', ['name' => $row->label])
            : __(':name is no longer in everyone’s menu.', ['name' => $row->label])]);

        return back();
    }

    /**
     * Agrees to a host people named in the plugin's records (issue 469). The
     * Operation needs a fresh password, which a page asking in place gets
     * as a 423.
     *
     * @since 2.9.0
     */
    public function agreeHost(Request $request, string $code, PluginList $list, AgreePluginHosts $agree): RedirectResponse
    {
        $row = $this->row($list, $code);
        $host = $request->string('host')->toString();

        try {
            $agree->execute(new AgreePluginHostsInput($row->name, [$host], (string) $request->user()?->getAuthIdentifier(), inRecords: true));
        } catch (ValidationException $refused) {
            Inertia::flash('toast', ['type' => 'error', 'message' => (string) collect($refused->errors())->flatten()->first()]);

            return back();
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Host agreed. :plugin can reach :host from now on.', ['plugin' => $row->label, 'host' => $host])]);

        return back();
    }

    /**
     * Takes back the yes to a host people named in the plugin's records.
     *
     * @since 2.9.0
     */
    public function removeHost(Request $request, string $code, PluginList $list, RemovePluginHost $remove): RedirectResponse
    {
        $row = $this->row($list, $code);
        $host = $request->string('host')->toString();

        try {
            $remove->execute(new RemovePluginHostInput($row->name, $host, (string) $request->user()?->getAuthIdentifier()));
        } catch (ValidationException $refused) {
            Inertia::flash('toast', ['type' => 'error', 'message' => (string) collect($refused->errors())->flatten()->first()]);

            return back();
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Removed: :host. :plugin can’t reach it now.', ['plugin' => $row->label, 'host' => $host])]);

        return back();
    }

    public function disable(Request $request, string $code, PluginList $list, DisablePlugin $disable): RedirectResponse
    {
        $row = $this->row($list, $code);

        try {
            $disable->execute(new DisablePluginInput($row->name, (string) $request->user()?->getAuthIdentifier()));
        } catch (ValidationException $refused) {
            Inertia::flash('toast', ['type' => 'error', 'message' => (string) collect($refused->errors())->flatten()->first()]);

            return to_route('plugins.index');
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __(':name is off. Everything it added to the admin is gone until you turn it on; its data is kept.', ['name' => $row->label])]);

        return to_route('plugins.index');
    }

    /**
     * What the Uninstall dialog lists for a plugin: what goes, what stays
     * and what still depends on it. Changes nothing.
     *
     * @since 1.23.0
     */
    public function uninstallPreview(string $code, UninstallPreview $preview): JsonResponse
    {
        return response()->json($preview->for($code) ?? abort(404));
    }

    /**
     * Uninstalls a disabled plugin and everything it brought. The Operation
     * needs a fresh password: without one it answers 423 and nothing changes,
     * and the dialog asks for it in place, then posts again.
     *
     * @since 1.23.0
     */
    public function uninstall(Request $request, string $code, PluginList $list, UninstallPlugin $uninstall): JsonResponse
    {
        $row = $this->row($list, $code);

        try {
            $uninstall->execute(new UninstallPluginInput($row->name, (string) $request->user()?->getAuthIdentifier()));
        } catch (ValidationException $refused) {
            return response()->json(['message' => (string) collect($refused->errors())->flatten()->first(), 'errors' => $refused->errors()], 422);
        }

        return response()->json(['uninstalled' => true]);
    }

    /**
     * The one Uninstall (issue 1373): off, its data too when ticked, and its files out. Like
     * uninstall, it answers 423 without a fresh password and nothing changes.
     *
     * @since 3.0.0
     */
    public function takeOut(Request $request, string $code, PluginList $list, TakePluginOut $take): JsonResponse
    {
        $row = $this->row($list, $code);

        try {
            $files = $take->execute(new TakePluginOutInput($row->name, $request->boolean('delete_data'), (string) $request->user()?->getAuthIdentifier()));
        } catch (ValidationException $refused) {
            return response()->json(['message' => (string) collect($refused->errors())->flatten()->first(), 'errors' => $refused->errors()], 422);
        }

        return response()->json(['uninstalled' => true, 'files' => $files]);
    }

    /**
     * Asks to update the plugins named, each to the version the screen offered (issue 1373).
     *
     * @since 3.0.0
     */
    public function update(Request $request, AskForUpdates $ask): RedirectResponse
    {
        $given = $request->validate([
            'versions' => ['required', 'array', 'max:200'],
            'versions.*' => ['string', 'max:100'],
        ]);

        try {
            $ask->execute(new AskForUpdatesInput(ExtensionKind::Plugin, $given['versions'], (string) $request->user()?->getAuthIdentifier()));
        } catch (ValidationException $refused) {
            Inertia::flash('toast', ['type' => 'error', 'message' => (string) collect($refused->errors())->flatten()->first()]);
        }

        return back();
    }

    /**
     * Asks the installer to look for newer versions now.
     *
     * @since 3.0.0
     */
    public function check(Request $request, AskForUpdateCheck $ask): RedirectResponse
    {
        $ask->execute(new AskForUpdateCheckInput((string) $request->user()?->getAuthIdentifier()));

        return back();
    }

    /**
     * Turns several plugins on or off, in the order their needs of each other allow. One that was never
     * agreed to, or asks for more now, is left for its own button, where what it asks is read first.
     *
     * @since 3.0.0
     */
    public function switch(Request $request, PluginSwitches $switches): RedirectResponse
    {
        $given = $request->validate([
            'names' => ['required', 'array', 'max:500'],
            'names.*' => ['string', 'max:214'],
            'on' => ['required', 'boolean'],
        ]);
        $actor = (string) $request->user()?->getAuthIdentifier();
        $done = $given['on'] ? $switches->on($given['names'], $actor) : $switches->off($given['names'], $actor);
        $this->said($done, $given['on']);

        return back();
    }

    /**
     * Turns every plugin off to find a fault, or on again those that were on.
     *
     * @since 3.0.0
     */
    public function switchAll(Request $request, PluginSwitches $switches): RedirectResponse
    {
        $on = $request->validate(['on' => ['required', 'boolean']])['on'];
        $actor = (string) $request->user()?->getAuthIdentifier();
        $this->said($on ? $switches->allBack($actor) : $switches->allOff($actor), (bool) $on);

        return back();
    }

    /**
     * Says how many were switched, and why each of the others wasn't.
     *
     * @param  array{done: list<string>, left: array<string, string>}  $result
     */
    private function said(array $result, bool $on): void
    {
        $count = count($result['done']);
        $said = $on
            ? trans_choice('One plugin is on.|:count plugins are on.', $count, ['count' => $count])
            : trans_choice('One plugin is off.|:count plugins are off.', $count, ['count' => $count]);
        $left = array_map(fn (string $label, string $why): string => "{$label}: {$why}", array_keys($result['left']), array_values($result['left']));

        Inertia::flash('toast', ['type' => $left === [] ? 'success' : 'warning', 'message' => trim(($count === 0 ? '' : $said.' ').implode(' ', $left))]);
    }

    /**
     * Runs waiting database changes for an enabled plugin.
     *
     * @since 0.8.0-alpha.1
     */
    public function migrate(Request $request, string $code, PluginList $list, MigratePlugin $migrate): RedirectResponse
    {
        $row = $this->row($list, $code);

        try {
            $ran = $migrate->execute(new MigratePluginInput($row->name, (string) $request->user()?->getAuthIdentifier()));
        } catch (ValidationException $refused) {
            Inertia::flash('toast', ['type' => 'error', 'message' => (string) collect($refused->errors())->flatten()->first()]);

            return to_route('plugins.index');
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => $ran === []
            ? __(':name had no database changes waiting.', ['name' => $row->label])
            : trim(__(':name’s database changes ran.', ['name' => $row->label]).' '.(array_filter($ran, fn (string $ran): bool => $ran === 'types' || str_ends_with($ran, '.json')) === [] ? '' : $list->typesReport($row->name)))]);

        return to_route('plugins.index');
    }

    /**
     * Drops a disabled plugin's recorded tables, and its own values on items
     * when `delete_values` is ticked.
     *
     * @since 0.8.0-alpha.1
     */
    public function removeData(Request $request, string $code, PluginList $list, RemovePluginData $remove): RedirectResponse
    {
        $row = $this->row($list, $code);

        try {
            $tables = $remove->execute(new RemovePluginDataInput($row->name, (string) $request->user()?->getAuthIdentifier(), $request->boolean('delete_values')));
        } catch (ValidationException $refused) {
            Inertia::flash('toast', ['type' => 'error', 'message' => (string) collect($refused->errors())->flatten()->first()]);

            return to_route('plugins.index');
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __(':name’s data was removed (:n tables).', ['name' => $row->label, 'n' => count($tables)])]);

        return to_route('plugins.index');
    }

    /**
     * How many items hold a plugin's own values, which the remove-data dialog
     * asks for when it opens so the screen itself scans nothing.
     *
     * @since 1.11.0
     */
    public function savedValues(string $code, PluginList $list): JsonResponse
    {
        $row = $this->row($list, $code);

        return response()->json(['items' => PluginItemValues::itemCount($row->code)]);
    }

    /**
     * Forgets a disabled plugin whose package is gone, freeing its code.
     *
     * @since 1.0.0
     */
    /**
     * Gives the drafts an import brought across the stage the plugin maps their
     * WordPress status to (issue 972), once, and says how many it reached.
     */
    public function applyImportedStages(Request $request, string $code, ApplyImportedStages $apply): RedirectResponse
    {
        $given = $apply->execute(new ApplyImportedStagesInput($code, (string) $request->user()?->getAuthIdentifier()));

        Inertia::flash('toast', ['type' => 'success', 'message' => trans_choice('One draft got its stage.|:count drafts got their stages.', (int) $given, ['count' => (int) $given])]);

        return back();
    }

    public function forget(Request $request, string $code, PluginList $list, ForgetPlugin $forget): RedirectResponse
    {
        $name = $request->string('name')->toString();
        $row = $this->rowByName($list, $name, $code);

        try {
            $forget->execute(new ForgetPluginInput($row->name, (string) $request->user()?->getAuthIdentifier()));
        } catch (ValidationException $refused) {
            Inertia::flash('toast', ['type' => 'error', 'message' => (string) collect($refused->errors())->flatten()->first()]);

            return to_route('plugins.index');
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __(':name was forgotten. Its code is free for another package.', ['name' => $row->label])]);

        return to_route('plugins.index');
    }

    /**
     * The plugin the code names, or a 404.
     */
    /**
     * Each plugin that takes hosts from its settings, by name: the settings'
     * labels and the hosts they name now, which the consent dialog posts
     * back, and the outbound line it shows in place of the plain one, with
     * the hosts under it (docs/plans/plugin-sockets-1.md, A2).
     *
     * @return array<string, array{settings: list<string>, hosts: list<string>, replaces: string, line: string, now: string}>
     */
    private function settingHosts(PluginRegistry $registry, SettingHosts $hosts): array
    {
        $found = [];

        foreach ($registry->all() as $plugin) {
            if ($plugin->manifest !== null && SettingHosts::declared($plugin->manifest) !== []) {
                $labels = SettingHosts::labels($plugin->manifest);
                $now = $hosts->current($plugin->manifest);
                $found[$plugin->name] = [
                    'settings' => $labels,
                    'hosts' => $now,
                    'replaces' => PluginWords::capability(Capability::Http->value, $plugin->manifest->hosts()),
                    'line' => PluginWords::httpWithSettings($plugin->manifest->hosts(), $labels),
                    'now' => PluginWords::settingHostsNow($now),
                ];
            }
        }

        return $found;
    }

    private function row(PluginList $list, string $code): PluginRow
    {
        foreach ($list->all() as $row) {
            if ($row->code === $code) {
                return $row;
            }
        }

        abort(404);
    }

    /**
     * The plugin this name and code name together, so a renamed package that
     * reuses the code does not steal the forget request, or a 404.
     */
    private function rowByName(PluginList $list, string $name, string $code): PluginRow
    {
        foreach ($list->all() as $row) {
            if ($row->name === $name && $row->code === $code) {
                return $row;
            }
        }

        abort(404);
    }

    /**
     * The rows with each tool's core permission in words, such as "Write
     * posts", as the consent dialog says it (issue 785); a plugin's own
     * permission already comes by its label.
     *
     * @param  list<array<string, mixed>>  $rows
     *
     * @return list<array<string, mixed>>
     */
    private function permissionWords(array $rows): array
    {
        foreach ($rows as $at => $row) {
            foreach (is_array($row['tools'] ?? null) ? $row['tools'] : [] as $index => $tool) {
                if (is_array($tool) && is_string($tool['permission'] ?? null) && in_array($tool['permission'], RoleSeeder::PERMISSIONS, true)) {
                    $rows[$at]['tools'][$index]['permission'] = PermissionLabels::of($tool['permission']);
                }
            }
        }

        return $rows;
    }
}
