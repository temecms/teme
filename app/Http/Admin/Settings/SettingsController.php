<?php

/**
 * The Settings pages. It shows a settings group from its declaration, on the
 * page that draws it, and hands saves to the `SaveSettingsPage` Operation; it
 * changes nothing itself.
 *
 * @package Teme
 * @since   0.7.0-alpha.2
 * @license MIT
 */

declare(strict_types=1);

namespace App\Http\Admin\Settings;

use App\Domain\Addresses\Operations\Input\ChangeAddressesInput;
use App\Domain\Design\Operations\Input\ChangeBrandColourInput;
use App\Domain\Languages\Operations\Input\SaveSettingsWordsInput;
use App\Domain\Languages\Operations\SaveSettingsWords;
use App\Domain\Languages\Queries\SettingsWords;
use App\Domain\Plugins\Area\CodeScripts;
use App\Domain\Plugins\Area\PluginAreas;
use App\Domain\Plugins\Lists\PluginActions;
use App\Domain\Plugins\Lists\PluginLists;
use App\Domain\Plugins\PluginAccess;
use App\Domain\Plugins\PluginRegistry;
use App\Domain\Plugins\Queries\PluginAreaScreen;
use App\Domain\Plugins\Queries\PluginSettingsScreen;
use App\Domain\Plugins\SettingHosts;
use App\Domain\Plugins\Transfer\PluginSettingsFile;
use App\Domain\Settings\Exceptions\StaleSettingsException;
use App\Domain\Settings\Operations\GenerateSettingSecret;
use App\Domain\Settings\Operations\Input\GenerateSettingSecretInput;
use App\Domain\Settings\Operations\Input\SaveSettingsPageInput;
use App\Domain\Settings\Operations\Input\UpdateSettingsInput;
use App\Domain\Settings\Operations\SaveSettingsPage;
use App\Domain\Settings\Queries\SettingsForm;
use App\Domain\Settings\Queries\SettingsPageSections;
use App\Domain\Settings\Queries\SettingsPanels;
use App\Domain\Settings\SettingsPlacement;
use App\Domain\Settings\SettingsRegistry;
use App\Domain\Updates\Updater\PlatformCheck;
use App\Domain\Updates\Updater\UpdaterPlatforms;
use App\Domain\Updates\UpdatesSettings;
use App\Http\Admin\PermissionLabels;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

final class SettingsController extends Controller
{
    /**
     * Lets a person see every settings group, and change none they may not manage.
     *
     * @since 1.2.0
     */
    public const string VIEW = 'settings.view';

    public function show(Request $request, string $group, SettingsForm $form, SettingsPageSections $sections, SettingHosts $hosts, PluginActions $actions, PluginLists $lists, SettingsRegistry $registry, PluginSettingsFile $transfer): Response|RedirectResponse
    {
        // A group drawn under another page's name opens on that page, so its
        // own address, such as /admin/settings/content, keeps working.
        $page = SettingsPlacement::pageShowing($group);

        if ($page !== $group) {
            return to_route('settings.show', ['group' => $page]);
        }

        $this->learnDriver($page);

        $data = $form->find(SettingsPlacement::groupShownOn($page));

        abort_if($data === null, 404);
        $user = $request->user();

        // abort(), not abort_unless(): PHPStan then knows $user is set.
        // Someone who may see settings but not change this group sees it
        // read-only, with a line naming the permission that changes it.
        if ($user === null || (! $user->can($data['ability']) && ! $user->can(self::VIEW))) {
            abort(403);
        }

        $readOnly = ! $user->can($data['ability']);

        // A group with its own screen is edited there, such as a theme's
        // menu places on Content › Navigation; its address typed by hand
        // goes to it rather than to a form that could never save.
        if ($data['screen'] !== null) {
            return to_route($data['screen']);
        }

        // A plugin with an area keeps its settings on that area's Settings tab.
        if (str_starts_with($page, 'plugin.')) {
            $code = substr($page, strlen('plugin.'));

            if ($this->mayOpenAreaSettings($request, $code)) {
                return to_route('plugins.area.settings', ['code' => $code]);
            }
        }

        $ability = $data['ability'];
        unset($data['ability'], $data['screen']);
        $renamed = SettingsPlacement::RENAMED[$page] ?? null;

        return Inertia::render('settings/group', [
            ...$data,
            // The page's own heading: a renamed group's, else the group's.
            // Not 'page': NoTypeLiteralsTest keeps a type's name off keys.
            'heading' => [
                'key' => $page,
                'label' => $renamed['label'] ?? $data['group']['label'],
                'description' => $renamed['description'] ?? $data['group']['description'],
            ],
            'section' => $renamed['section'] ?? null,
            'panels' => SettingsPanels::for($page),
            // "In other languages" (docs/proposals/multilingual-screens.md, 6): null on a site with one language.
            'words' => SettingsWords::for(SettingsPlacement::groupShownOn($page)),
            // A plugin's hosts from its settings (docs/plans/plugin-sockets-1.md, A2): null for every other group.
            'pluginHosts' => $this->pluginHosts($hosts, SettingsPlacement::groupShownOn($page)),
            // A plugin's own actions and lists, drawn below its settings (docs/proposals/plugin-sockets-1.md).
            'pluginActions' => $actions->forGroup(SettingsPlacement::groupShownOn($page)),
            'pluginLists' => $lists->forGroup(SettingsPlacement::groupShownOn($page)),
            // A plugin's settings to and from a file (issue 966): where the file goes, and whether this page shows the two actions.
            'pluginTransfer' => $user->can(PluginAccess::MANAGE) ? $transfer->placement(SettingsPlacement::groupShownOn($page)) : null,
            // A plugin's code settings' scripts that wait, and whether this person may approve them here.
            'pluginScripts' => $this->pluginScripts($registry, SettingsPlacement::groupShownOn($page), $data['values'], $request),
            // One sentence above the form when something needs the person: on Updates, that no installed driver has the
            // name TEME_UPDATER_PLATFORM gives, or why the updater can't use its host. Null on every other page.
            'notice' => $page === UpdatesSettings::GROUP ? self::updatesNotice(app(UpdaterPlatforms::class), app(PlatformCheck::class)->sentence()) : null,
            // A plugin's page names its plugin, for the mark after the title; null on core's.
            'plugin' => $this->pluginName($registry, SettingsPlacement::groupShownOn($page)),
            // View only: who may change this group, for the banner; null for someone who may.
            'readOnly' => $readOnly ? ['permission' => PermissionLabels::of($ability), 'holders' => PermissionLabels::holders($ability)] : null,
            ...$sections->for($page, $user),
        ]);
    }

    /**
     * Generates a secret setting's key and answers it once, as JSON that is
     * never cached: the page shows it, and reloading loses it (issue 868).
     */
    public function generate(Request $request, string $group, string $key, GenerateSettingSecret $generate): JsonResponse
    {
        $secret = $generate->execute(new GenerateSettingSecretInput($group, $key, (string) $request->user()?->getAuthIdentifier()));

        return response()->json(['secret' => $secret], 200, ['Cache-Control' => 'no-store']);
    }

    public function update(Request $request, string $group, SaveSettingsPage $save): RedirectResponse
    {
        /** @var array<string, mixed> $values */
        $values = (array) $request->input('values', []);
        /** @var list<string> $reset */
        $reset = array_values((array) $request->input('reset', []));
        /** @var array<string, ?string> $secrets */
        $secrets = (array) $request->input('secrets', []);

        foreach ((array) $request->input('clear_secrets', []) as $key) {
            $secrets[(string) $key] = null;
        }

        $actorId = (string) $request->user()?->getAuthIdentifier();
        $page = SettingsPlacement::pageShowing($group);
        $this->learnDriver($page);

        try {
            $result = $save->execute(new SaveSettingsPageInput(
                group: new UpdateSettingsInput(group: $group, values: $values, reset: $reset, secrets: $secrets, expectedVersion: $request->integer('expected_version'), actorId: $actorId, agreedHosts: array_values(array_filter($request->array('agreedHosts'), is_string(...)))),
                // Sent only when changed: saving the colour also drops one drafted in Design.
                brandColour: $page === 'general' && $request->has('accent')
                    ? new ChangeBrandColourInput(colour: $request->string('accent')->toString(), expectedVersion: $request->integer('accent_version'), actorId: $actorId)
                    : null,
                homePage: $page === 'reading' && $request->has('front_shows')
                    ? new ChangeAddressesInput(patterns: [], bases: [], authorBase: null, frontShows: $request->string('front_shows')->toString(), frontPageId: $request->string('front_page_id')->toString(), postsPageId: $request->string('posts_page_id')->toString(), actorId: $actorId)
                    : null,
            ));
        } catch (StaleSettingsException) {
            throw ValidationException::withMessages([
                'expected_version' => __('These settings were changed by someone else while you had them open. Reload the page and try again.'),
            ]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => $result['recompute']
            ? __('Settings saved. Moving every address in the background.')
            : __('Settings saved.')]);

        if (str_starts_with($page, 'plugin.')) {
            $code = substr($page, strlen('plugin.'));

            if ($this->mayOpenAreaSettings($request, $code)) {
                return to_route('plugins.area.settings', ['code' => $code]);
            }
        }

        return to_route('settings.show', ['group' => $page]);
    }

    /**
     * Whether this person may open the plugin's own Settings tab: the plugin
     * has one, they hold the area's permission, and they may see settings
     * there. Otherwise a save sends them to the settings group, never to a
     * page that would refuse them.
     */
    private function mayOpenAreaSettings(Request $request, string $code): bool
    {
        $user = $request->user();

        return $user !== null
            && app(PluginAreas::class)->hasSettingsTab($code)
            && app(PluginAreaScreen::class)->plugin($code, $user) !== null
            && app(PluginSettingsScreen::class)->maySee($user);
    }

    /**
     * Before Settings › Updates is shown or saved, learns which driver the updater runs: the web container of a
     * Compose site has no TEME_UPDATER_PLATFORM of its own.
     */
    private function learnDriver(string $page): void
    {
        if ($page === UpdatesSettings::GROUP) {
            app(UpdaterPlatforms::class)->learn();
        }
    }

    /**
     * The sentence Settings › Updates says above its form: that no installed driver has the name the server gives
     * (naming the ones that are), else the driver's own sentence from its last check.
     */
    private static function updatesNotice(UpdaterPlatforms $platforms, ?string $sentence): ?string
    {
        if ($platforms->unknown()) {
            $names = $platforms->names();

            return $names === []
                ? __('TEME_UPDATER_PLATFORM names “:name”, and this site has no updater driver installed.', ['name' => (string) $platforms->shown()])
                : __('TEME_UPDATER_PLATFORM names “:name”, but no installed driver has that name. The installed drivers are :names.', ['name' => (string) $platforms->shown(), 'names' => implode(', ', $names)]);
        }

        // The driver's sentence is in English; each viewer reads it in their own language.
        return $sentence === null ? null : __($sentence);
    }

    /**
     * What the page needs to ask before a plugin reaches a host entered in
     * its settings: the plugin's label, the settings it takes hosts from,
     * the hosts agreed in them, and its manifest's agreed hosts; null when
     * the group isn't such a plugin's. The server stays the judge.
     *
     * @return array{plugin: string, settings: list<string>, agreed: list<string>, declared: list<string>}|null
     */
    private function pluginHosts(SettingHosts $hosts, string $group): ?array
    {
        $plugin = $hosts->forGroup($group);

        return $plugin === null ? null : [
            'plugin' => $plugin['label'],
            'settings' => $plugin['keys'],
            'agreed' => $plugin['agreed'],
            'declared' => $plugin['hosts'],
        ];
    }

    /**
     * The name of the plugin a group belongs to, from its manifest, or null
     * for a core group.
     */
    private function pluginName(SettingsRegistry $registry, string $group): ?string
    {
        $owner = str_starts_with($group, 'plugin.') ? $registry->ownerOf($group) : null;

        return $owner === null ? null : (app(PluginRegistry::class)->find($owner)?->manifest?->name() ?? null);
    }

    /**
     * A plugin's code settings' inline scripts that wait for approval, by the
     * field's path, with the plugin's code and whether this person may
     * approve them in place; null when the group isn't a plugin's.
     *
     * @param  array<string, mixed>  $values
     *
     * @return array{code: string, waiting: array<string, list<array{id: string, script: string}>>, approver: bool, websites: array{pluginName: string, rows: list<array<string, mixed>>, unusable: array<string, list<string>>}}|null
     */
    private function pluginScripts(SettingsRegistry $registry, string $group, array $values, Request $request): ?array
    {
        $definition = str_starts_with($group, 'plugin.') ? $registry->find($group) : null;

        if ($definition === null) {
            return null;
        }

        $code = substr($group, strlen('plugin.'));
        $fields = CodeScripts::inSettings($definition->settings, $values);

        return [
            'code' => $code,
            'waiting' => CodeScripts::waiting($code, $fields),
            'approver' => CodeScripts::approver($request->user()),
            'websites' => CodeScripts::websites($code, $fields),
        ];
    }

    /**
     * Saves a group's words in other languages through SaveSettingsWords,
     * every language or none; an empty word falls back to the default
     * language's.
     *
     * @since 1.0.0
     */
    public function words(Request $request, string $group, SaveSettingsWords $save): RedirectResponse
    {
        $words = [];

        foreach ((array) $request->input('words', []) as $language => $values) {
            if (is_string($language) && is_array($values)) {
                $words[$language] = array_map(fn (mixed $value): string => is_scalar($value) ? trim((string) $value) : '', $values);
            }
        }

        try {
            $save->execute(new SaveSettingsWordsInput($group, $words, $request->integer('expected_version'), (string) $request->user()?->getAuthIdentifier()));
        } catch (StaleSettingsException) {
            throw ValidationException::withMessages([
                'expected_version' => __('These settings were changed by someone else while you had them open. Reload the page and try again.'),
            ]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Saved the words in other languages.')]);

        if (str_starts_with($group, 'plugin.')) {
            $code = substr($group, strlen('plugin.'));

            if ($this->mayOpenAreaSettings($request, $code)) {
                return to_route('plugins.area.settings', ['code' => $code]);
            }
        }

        return back(fallback: route('settings.show', ['group' => $group], false));
    }
}
