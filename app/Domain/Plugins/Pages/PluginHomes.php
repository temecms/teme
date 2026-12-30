<?php

/**
 * A plugin's one page (issue 1758): everything a plugin opens for a person,
 * as tabs behind one address, /admin/plugin/{code}. Its area's pages come
 * first, then the admin pages it draws itself, its shortcuts and, last, its
 * settings. Reached from Plugins, from its place in the menu when it has one
 * (issue 1794) and from the command palette; never from Tools or Settings.
 *
 * @package Teme
 * @since   4.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Plugins\Pages;

use App\Domain\Extensions\PackagePictures;
use App\Domain\Plugins\Area\AreaPlugin;
use App\Domain\Plugins\Area\AreaWords;
use App\Domain\Plugins\Area\PluginAreas;
use App\Domain\Plugins\FoundPlugin;
use App\Domain\Plugins\LoadedPlugins;
use App\Domain\Plugins\ManifestText;
use App\Domain\Plugins\Models\PluginRecord;
use App\Domain\Plugins\PluginAccess;
use App\Domain\Plugins\PluginLoader;
use App\Domain\Plugins\PluginRecords;
use App\Domain\Plugins\PluginRegistry;
use App\Domain\Plugins\Queries\PluginSettingsScreen;
use App\Models\User;

/**
 * @phpstan-type HomeTab array{id: string, label: string, group: string|null, href: string, area: bool}
 * @phpstan-type Shortcut array{key: string, label: string, description: string, icon: string, href: string, external: bool}
 * @phpstan-type Home array{key: string, code: string, label: string, description: string, icon: string, picture: string|null, href: string, navigation: string, tabs: list<HomeTab>, shortcuts: list<Shortcut>, fits: string, everyone: bool}
 */
final readonly class PluginHomes
{
    /** The tab of a plugin's settings, and its address's last part. */
    public const string SETTINGS = 'settings';

    /** The tab of a plugin's shortcuts; no area page's id can start with an underscore. */
    public const string SHORTCUTS = '_shortcuts';

    public function __construct(
        private PluginRecords $records,
        private PluginRegistry $registry,
        private PluginAreas $areas,
        private PluginSettingsScreen $settings,
        private LoadedPlugins $loaded,
        private PluginLoader $loader,
    ) {}

    /**
     * What a pin names a plugin by.
     */
    public static function keyOf(string $code): string
    {
        return "plugin.{$code}";
    }

    /**
     * The key of every enabled plugin, whoever may open it: the keys a pin may name.
     *
     * @return list<string>
     */
    public function allKeys(): array
    {
        return array_map(fn ($record): string => self::keyOf((string) $record->code), $this->records->enabled());
    }

    /**
     * Every plugin with something this person may open, by name.
     *
     * @return list<Home>
     */
    public function forUser(User $user): array
    {
        $homes = [];

        foreach ($this->records->enabled() as $record) {
            $home = $this->find((string) $record->code, $user);

            if ($home !== null) {
                $homes[] = $home;
            }
        }

        usort($homes, fn (array $a, array $b): int => strnatcasecmp($a['label'], $b['label']) ?: strcmp($a['code'], $b['code']));

        return $homes;
    }

    /**
     * One plugin's page for this person, or null when it opens nothing for them.
     *
     * @return Home|null
     */
    public function find(string $code, User $user): ?array
    {
        $record = $this->record($code);
        $found = $record === null ? null : $this->registry->find((string) $record->name);
        $manifest = $found?->manifest;

        if ($record === null || $manifest === null) {
            return null;
        }

        $words = ManifestText::for($code);
        $locale = app()->getLocale();
        $area = $this->areas->find($code);
        $area = $area !== null && $user->can($area->ability()) ? $area : null;
        // A plugin that didn't start draws no page of its own; its area says so itself.
        $contributes = $this->runs($record, $found) ? $manifest->contributes() : [];
        $own = array_values(array_filter(
            DeclaredPages::entries($contributes),
            fn (array $page): bool => in_array($page['place'], DeclaredPages::MENU, true) && $user->can($page['permission'] ?? PluginPages::permissionFor($page['place'])),
        ));
        $shortcuts = $this->shortcuts($code, $contributes, $words->text($manifest->label(), $locale), $user);
        // Its settings group is there while it runs; on a page that starts no plugin, what it declares says so.
        $settings = $this->areas->hasSettingsTab($code) || ($this->loaded->resting() && ($contributes['settings'] ?? []) !== []);
        $tabs = $this->tabs($code, $area, array_map(fn (array $page): array => [
            'id' => $page['id'],
            'label' => $words->text($page['label'], $locale),
        ], $own), $shortcuts, $settings && $this->settings->maySee($user));

        if ($tabs === []) {
            return null;
        }

        return [
            'key' => self::keyOf($code),
            'code' => $code,
            'label' => $words->text($manifest->label(), $locale),
            'description' => $area !== null && $area->area->description !== ''
                ? AreaWords::text($code, $area->area->description)
                : $words->text($manifest->description(), $locale),
            // Never the plug of the Plugins entry itself, beside which a pin sits.
            'icon' => array_find([$area?->area->icon, $own[0]['icon'] ?? null], fn (?string $icon): bool => $icon !== null && $icon !== 'plug') ?? 'puzzle',
            // The plugin's own picture, which comes before the icon wherever the plugin is named (issue 1193).
            'picture' => $this->iconUrl($code),
            'href' => route('plugins.area.show', ['code' => $code], false),
            'navigation' => $area->area->navigation ?? 'tabs',
            'tabs' => $tabs,
            'shortcuts' => $shortcuts,
            // The part of the menu it fits, and whether everyone has it there (issue 1794).
            'fits' => MenuPlace::of($manifest->contributes())->value,
            'everyone' => (bool) $record->in_menu,
        ];
    }

    /**
     * The frame every one of the plugin's pages is drawn in: the plugin, its
     * tabs with the open one marked, and that tab's name. Null when the
     * person may open nothing, or not this tab.
     *
     * @return array{plugin: array{code: string, name: string, icon: string|null}, area: array{label: string, description: string, navigation: string}, tabs: list<array{id: string, label: string, group: string|null, current: bool, href?: string}>, current: array{id: string, label: string}, blocks: list<array<string, mixed>>}|null
     */
    public function frame(string $code, User $user, string $current): ?array
    {
        $home = $this->find($code, $user);
        $open = $home === null ? null : array_find($home['tabs'], fn (array $tab): bool => $tab['id'] === $current);

        if ($home === null || $open === null) {
            return null;
        }

        return [
            'plugin' => ['code' => $code, 'name' => $home['label'], 'icon' => $this->iconUrl($code)],
            'area' => ['label' => $home['label'], 'description' => $home['description'], 'navigation' => $home['navigation']],
            'tabs' => array_map(fn (array $tab): array => [
                'id' => $tab['id'],
                'label' => $tab['label'],
                'group' => $tab['group'],
                'current' => $tab['id'] === $current,
                // An area's page is found by its id; every other tab brings its address.
                ...($tab['area'] ? [] : ['href' => $tab['href']]),
            ], $home['tabs']),
            'current' => ['id' => $open['id'], 'label' => $open['label']],
            'blocks' => [],
        ];
    }

    /**
     * The address of the plugin's own picture, or null when its package has none.
     */
    public function iconUrl(string $code): ?string
    {
        $found = $this->plugin($code);

        if ($found?->manifest === null || PackagePictures::find($found->path, $found->manifest->icon()) === null) {
            return null;
        }

        return route('plugins.area.icon', ['code' => $code, 'v' => $found->manifest->version()]);
    }

    /**
     * What an admin page a plugin draws itself is called among the tabs: its
     * id could be an area page's too.
     */
    public static function pageTab(string $id): string
    {
        return "page/{$id}";
    }

    /**
     * @param  list<array{id: string, label: string}>  $own
     * @param  list<Shortcut>  $shortcuts
     *
     * @return list<HomeTab>
     */
    private function tabs(string $code, ?AreaPlugin $area, array $own, array $shortcuts, bool $settings): array
    {
        $tabs = [];

        foreach ($area->area->pages ?? [] as $page) {
            $tabs[] = [
                'id' => $page['id'],
                'label' => AreaWords::text($code, $page['label']),
                'group' => $page['group'] === null ? null : AreaWords::text($code, $page['group']),
                'href' => route('plugins.area.show', [$code, $page['id']], false),
                'area' => true,
            ];
        }

        // What follows the area's pages sits under their last heading.
        $group = $tabs === [] ? null : $tabs[count($tabs) - 1]['group'];

        foreach ($own as $page) {
            $tabs[] = ['id' => self::pageTab($page['id']), 'label' => $page['label'], 'group' => $group, 'href' => route('plugins.page', [$code, $page['id']], false), 'area' => false];
        }

        if ($shortcuts !== []) {
            $tabs[] = ['id' => self::SHORTCUTS, 'label' => __('Shortcuts'), 'group' => $group, 'href' => route('plugins.area.shortcuts', ['code' => $code], false), 'area' => false];
        }

        if ($settings) {
            $tabs[] = ['id' => self::SETTINGS, 'label' => __('Settings'), 'group' => $group, 'href' => route('plugins.area.settings', ['code' => $code], false), 'area' => false];
        }

        return $tabs;
    }

    /**
     * What the plugin points to beside its own pages (`contributes.admin`):
     * another site, its settings as a file, or the import of one. One that
     * only opens its settings is left out: they are a tab already.
     *
     * @param  array<string, mixed>  $contributes
     *
     * @return list<Shortcut>
     */
    private function shortcuts(string $code, array $contributes, string $label, User $user): array
    {
        if (! $user->can(PluginAccess::MANAGE)) {
            return [];
        }

        $words = ManifestText::for($code);
        $locale = app()->getLocale();
        $shortcuts = [];

        foreach (is_array($contributes['admin'] ?? null) ? $contributes['admin'] : [] as $link) {
            // ContributionsValidator has checked each one's shape before the plugin could be turned on.
            if (! is_array($link) || ! is_string($link['id'] ?? null) || ! is_string($link['label'] ?? null) || ! is_string($link['to'] ?? null) || $link['to'] === 'settings') {
                continue;
            }

            $shortcuts[] = [
                'key' => "plugin.{$code}.{$link['id']}",
                'label' => $words->text($link['label'], $locale),
                'description' => is_string($link['description'] ?? null) ? $words->text($link['description'], $locale) : __('Added by the :label plugin.', ['label' => $label]),
                'icon' => is_string($link['icon'] ?? null) ? $link['icon'] : 'plug',
                'href' => match ($link['to']) {
                    'settings-export' => route('settings.transfer.export', ['code' => $code], false),
                    // Opens the settings with the import's sheet already open.
                    'settings-import' => route('plugins.area.settings', ['code' => $code], false).'?import=1',
                    default => $link['to'],
                },
                // The export is a file to download, so it is a plain link like an outside address.
                'external' => $link['to'] !== 'settings-import',
            ];
        }

        usort($shortcuts, fn (array $a, array $b): int => strnatcasecmp($a['label'], $b['label']));

        return $shortcuts;
    }

    /**
     * Whether the plugin runs: it started for this request or, on a page
     * that starts none, such as Plugins itself, nothing stops it starting.
     */
    private function runs(PluginRecord $record, FoundPlugin $found): bool
    {
        return $this->loaded->resting()
            ? $this->loader->skipReason($record, $found) === null
            : isset($this->loaded->running()[(string) $record->name]);
    }

    private function plugin(string $code): ?FoundPlugin
    {
        $record = $this->record($code);

        return $record === null ? null : $this->registry->find((string) $record->name);
    }

    private function record(string $code): ?PluginRecord
    {
        return array_find($this->records->enabled(), fn (PluginRecord $record): bool => (string) $record->code === $code);
    }
}
