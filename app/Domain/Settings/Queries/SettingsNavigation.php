<?php

/**
 * The Settings pages a person may open, for the Settings menu, the palette
 * and Find a setting: the settings groups they may manage and the pages
 * that aren't groups, in the menu's order. Groups and pages they may not
 * manage are never listed.
 *
 * @package Teme
 * @since   0.7.0-alpha.2
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Settings\Queries;

use App\Domain\Plugins\Area\PluginAreas;
use App\Domain\Plugins\ManifestText;
use App\Domain\Settings\SettingsPage;
use App\Domain\Settings\SettingsPlacement;
use App\Domain\Settings\SettingsRegistry;
use App\Domain\Settings\SettingsSubjects;
use App\Models\User;
use Illuminate\Contracts\Container\Container;

final class SettingsNavigation
{
    /** Lets a person see every settings group (SettingsController::VIEW). */
    private const string VIEW = 'settings.view';

    /** The heading over plugins' groups, which are on their plugins' own pages. */
    public const string PLUGINS = 'Plugins';

    public function __construct(
        private readonly SettingsRegistry $registry,
        private readonly Container $container,
        private readonly PluginAreas $areas,
    ) {}

    /**
     * The Settings pages this user may open, each with its relative address
     * and its heading: core's under its subject (SettingsSubjects), a plugin's group (its key starts
     * `plugin.`) under Plugins, leading to the Settings tab of the plugin's
     * own page, for a search to find. The Settings menu itself is coreFor(). In the
     * subjects' order, then as they registered.
     *
     * @return list<array{key: string, label: string, href: string, heading: string, plugin: bool}>
     */
    public function forUser(int|string|null $userId): array
    {
        $user = $userId === null ? null : User::query()->find($userId);

        if ($user === null) {
            return [];
        }

        $found = [];

        foreach ($this->registry->all() as $group) {
            // A section of another page is listed as that page; an unlisted one nowhere.
            if (isset(SettingsPlacement::SECTIONS[$group->key]) || in_array($group->key, SettingsSubjects::UNLISTED, true)) {
                continue;
            }

            // A group is its own page when it has no screen, or when its
            // screen is the Settings route named for it, as Addresses' is.
            // The design's groups, changed on Structure › Themes, aren't.
            if ($group->screen !== null && ! in_array($group->screen, ['settings.'.$group->key, 'settings.'.$group->key.'.show'], true)) {
                continue;
            }

            // Someone who may see settings sees every group, read-only where they may not manage it.
            if ($user->can($group->ability) || ($user->can(self::VIEW) && $group->screen === null)) {
                // A group drawn under another page's name is listed as that
                // page, as the content group is as Writing.
                $page = SettingsPlacement::pageShowing($group->key);
                $label = SettingsPlacement::RENAMED[$page]['label'] ?? $group->label;
                // A plugin's group in the person's language, from its own lang folder (docs/plans/plugin-sockets-2.md).
                $found[] = ['key' => $page, 'label' => str_starts_with($group->key, 'plugin.') ? ManifestText::for(substr($group->key, strlen('plugin.')))->text($label, app()->getLocale()) : $label];
            }
        }

        // Then the Settings pages that aren't groups, such as Site code.
        foreach ($this->container->tagged(SettingsPage::TAG) as $page) {
            if ($page instanceof SettingsPage && $user->can($page->ability())) {
                $found[] = ['key' => $page->key(), 'label' => $page->label()];
            }
        }

        $ranked = [];

        foreach ($found as $position => $item) {
            $plugin = str_starts_with($item['key'], 'plugin.');
            $code = $plugin ? substr($item['key'], strlen('plugin.')) : '';
            $ownPage = $plugin && $this->areas->hasSettingsTab($code);
            $place = SettingsSubjects::position($item['key']);

            $ranked[] = [
                [$plugin ? 1 : 0, $place, $position],
                [
                    'key' => $item['key'],
                    'label' => $item['label'],
                    'href' => $ownPage
                        ? route('plugins.area.settings', ['code' => $code], false)
                        : route('settings.show', ['group' => $item['key']], false),
                    'heading' => $plugin ? self::PLUGINS : SettingsSubjects::of($item['key']),
                    'plugin' => $plugin,
                ],
            ];
        }

        usort($ranked, fn (array $a, array $b): int => $a[0] <=> $b[0]);

        return array_map(fn (array $entry): array => $entry[1], $ranked);
    }

    /**
     * Teme's own Settings pages this user may open: what Settings lists. A
     * plugin's settings are on the plugin's page (issue 1758).
     *
     * @return list<array{key: string, label: string, href: string, heading: string, plugin: bool}>
     *
     * @since 4.0.0
     */
    public function coreFor(int|string|null $userId): array
    {
        return array_values(array_filter($this->forUser($userId), fn (array $page): bool => ! $page['plugin']));
    }
}
