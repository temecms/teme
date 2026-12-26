<?php

/**
 * Structure › Themes: the installed themes, a theme's preview and activation, and
 * each chosen theme's settings page, every change drafted and published
 * through the design's Operations. It changes nothing itself.
 *
 * @package Teme
 * @since   0.7.0-alpha.2
 * @license MIT
 */

declare(strict_types=1);

namespace App\Http\Admin;

use App\Domain\Design\Operations\ActivateTheme;
use App\Domain\Design\Operations\CreateDesignPreview;
use App\Domain\Design\Operations\DiscardDesignDraft;
use App\Domain\Design\Operations\Input\ActivateThemeInput;
use App\Domain\Design\Operations\Input\CreateDesignPreviewInput;
use App\Domain\Design\Operations\Input\DiscardDesignDraftInput;
use App\Domain\Design\Operations\Input\PublishDesignInput;
use App\Domain\Design\Operations\Input\SaveDesignDraftInput;
use App\Domain\Design\Operations\Input\StopPreviewingThemeInput;
use App\Domain\Design\Operations\PublishDesign;
use App\Domain\Design\Operations\SaveDesignDraft;
use App\Domain\Design\Operations\StopPreviewingTheme;
use App\Domain\Design\Queries\DesignScreen;
use App\Domain\Design\Queries\ThemeSwitch;
use App\Domain\Extensions\ExtensionsAccess;
use App\Domain\Extensions\Queries\ExtensionsScreen;
use App\Domain\Menus\CarriedMenus;
use App\Domain\Menus\MenuWords;
use App\Domain\Regions\Queries\RegionScreens;
use App\Domain\Regions\RegionWords;
use App\Domain\Themes\ActiveTheme;
use App\Domain\Themes\Theme;
use App\Domain\Themes\ThemeRegistry;
use App\Domain\Themes\ThemeSwitchNotes;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Teme\Contracts\Settings\Setting;
use Teme\Contracts\Settings\SettingsReader;

final class ThemesController extends Controller
{
    public function index(Request $request, DesignScreen $screen, RegionScreens $regions, ThemeRegistry $themes, ExtensionsScreen $extensions, ActiveTheme $active, ThemeSwitchNotes $notes): Response
    {
        $data = $screen->data();
        $current = $active->get();

        return Inertia::render('themes/index', [
            ...$data,
            'regions' => $regions->index(),
            'canEditRegions' => $request->user()?->can('regions.manage') === true,
            // What a switch away from the active theme hides: its own cards, which draw only while it is active.
            'hiddenCards' => $current === null ? [] : $notes->hiddenByLeaving($current),
            // What a switch to each of the others does, asked before it (issue 1750).
            'switches' => app(ThemeSwitch::class)->all($current, array_values(array_filter($themes->all(), fn (Theme $theme): bool => $theme->usable() && $theme->code !== $current?->code)), $request->user()),
            // Installing from the admin (I-211), for whoever may.
            'extensions' => $request->user()?->can(ExtensionsAccess::INSTALL) === true ? $extensions->data() : null,
        ]);
    }

    /**
     * Add a theme: the directory, a ZIP or an address on GitHub, for whoever may install.
     *
     * @since 4.6.0
     */
    public function add(ThemeRegistry $themes, ExtensionsScreen $extensions): Response
    {
        $all = $themes->all();
        $origins = $extensions->origins(array_map(fn (Theme $theme): string => $theme->path, $all));

        $installed = [];

        foreach ($all as $theme) {
            // One that is part of the site's build is known by its own composer.json; one without isn't in any directory.
            $composer = is_file($theme->path.'/composer.json') ? json_decode((string) file_get_contents($theme->path.'/composer.json'), true) : null;
            $package = $origins[$theme->code]['package'] ?? (is_array($composer) ? ($composer['name'] ?? null) : null);

            if (is_string($package)) {
                $installed[] = ['package' => $package, 'version' => $theme->manifest?->version() ?? '', 'here' => $origins[$theme->code]['origin'] === 'extensions'];
            }
        }

        return Inertia::render('themes/add', [
            'themes' => $installed,
            'extensions' => $extensions->data(),
        ]);
    }

    /**
     * One theme's own settings and menu places. Only the theme the design
     * names has them to change (the one previewed, else the one in use), so
     * any other installed theme's address leads back to the list.
     *
     * @since 0.8.0-alpha.1
     */
    public function settings(string $code, Request $request, DesignScreen $screen, ThemeRegistry $themes, RegionScreens $regions, ActiveTheme $active, ThemeSwitchNotes $notes): Response|RedirectResponse
    {
        $theme = $themes->find($code) ?? abort(404);
        $data = $screen->data();

        if ($theme->code !== $data['theme'] || ! $theme->usable()) {
            return to_route('themes.index');
        }

        $current = $active->get();

        return Inertia::render('themes/settings', [
            ...$data,
            'regions' => $regions->forTheme($theme),
            'previewPages' => $screen->previewPages(),
            'switches' => $theme->code === $current?->code ? [] : app(ThemeSwitch::class)->all($current, [$theme], $request->user()),
            'canEditRegions' => $request->user()?->can('regions.manage') === true,
            // What a switch away from the active theme hides: its own cards.
            'hiddenCards' => $current === null ? [] : $notes->hiddenByLeaving($current),
        ]);
    }

    /**
     * Previews a theme: SaveDesignDraft drafts the switch, refusing a theme
     * the brand colour fails, and the screen then shows the theme's settings
     * and places beside the site drawn with it.
     */
    public function startPreview(Request $request, string $code, SaveDesignDraft $save): RedirectResponse
    {
        $save->execute(new SaveDesignDraftInput(['design' => ['theme' => $code]], (string) $request->user()?->getAuthIdentifier()));

        return to_route('themes.settings', $code);
    }

    public function stopPreview(Request $request, string $code, StopPreviewingTheme $stop): RedirectResponse
    {
        $name = $stop->execute(new StopPreviewingThemeInput($code, (string) $request->user()?->getAuthIdentifier()));

        if (is_string($name)) {
            Inertia::flash('toast', ['type' => 'success', 'message' => __('Stopped previewing :name.', ['name' => $name])]);
        }

        return to_route('themes.index');
    }

    /**
     * Saves the keys changed since the last save. A refusal answers 422,
     * each message keyed `groups.{group}.{key}`.
     */
    public function saveDraft(Request $request, SaveDesignDraft $save, DesignScreen $screen): JsonResponse
    {
        $save->execute(new SaveDesignDraftInput(
            groups: (array) $request->input('groups', []),
            actorId: (string) $request->user()?->getAuthIdentifier(),
        ));

        return response()->json(['draft' => $screen->data()['draft']]);
    }

    /**
     * Activates a theme through ActivateTheme, then says it is live and how
     * many of its regions wait to be filled.
     */
    public function activate(Request $request, string $code, ActivateTheme $activate, RegionScreens $regions): RedirectResponse
    {
        $from = app(SettingsReader::class)->string('design', 'theme');
        $leaving = app(ActiveTheme::class)->get();
        $hidden = $leaving === null || $leaving->code === $code ? [] : app(ThemeSwitchNotes::class)->hiddenByLeaving($leaving);

        // What the question before the switch asked: a menu for a place that would show none, and the regions to copy.
        $chosen = $request->validate([
            'menus' => ['sometimes', 'array', 'max:50'],
            'menus.*' => ['nullable', 'string', 'max:64'],
            'regions' => ['sometimes', 'array', 'max:50'],
            'regions.*' => ['string', 'max:100'],
        ]);

        /** @var Theme $theme */
        $theme = $activate->execute(new ActivateThemeInput(
            $code,
            (string) $request->user()?->getAuthIdentifier(),
            array_map(strval(...), $chosen['menus'] ?? []),
            array_values($chosen['regions'] ?? []),
        ));
        $empty = array_filter($regions->forTheme($theme)['regions'], fn (array $region): bool => $region['state'] === 'empty');
        $kept = array_sum(array_column($hidden, 'regions'));
        $menus = app(CarriedMenus::class)->report($from, $theme);
        $message = implode(' ', array_filter([
            RegionWords::live($theme->manifest?->name() ?? $theme->code, count($empty)),
            MenuWords::switched($menus['carried'], $menus['empty']),
        ]));

        Inertia::flash('toast', ['type' => 'success', 'message' => $kept === 0 ? $message : $message.' '.RegionWords::keptCards($kept)]);

        return to_route('themes.index');
    }

    /**
     * Publishes the design's draft. A draft that switches the theme goes
     * live only through ActivateTheme, which checks the theme can be used and
     * the brand colour against it.
     */
    public function publish(Request $request, DesignScreen $screen, PublishDesign $publish, ActivateTheme $activate, RegionScreens $regions): RedirectResponse
    {
        $drafted = $screen->draftedTheme();

        if ($drafted !== null) {
            return $this->activate($request, $drafted, $activate, $regions);
        }

        $publish->execute(new PublishDesignInput((string) $request->user()?->getAuthIdentifier()));

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Design published.')]);

        return back(fallback: route('themes.index'));
    }

    public function discard(Request $request, DiscardDesignDraft $discard): RedirectResponse
    {
        $discard->execute(new DiscardDesignDraftInput((string) $request->user()?->getAuthIdentifier()));

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Unpublished design changes discarded.')]);

        return back(fallback: route('themes.index'));
    }

    /**
     * A signed link that opens the page a section is about with the drafts shown.
     */
    public function previewLink(Request $request, DesignScreen $screen, CreateDesignPreview $create): JsonResponse
    {
        $given = $request->validate([
            'section' => ['required_without:path', 'nullable', 'string', Rule::in(Setting::FIELDSETS)],
            // Checked as a site-relative address by the operation.
            'path' => ['required_without:section', 'nullable', 'string', 'max:2000'],
            'embed' => ['sometimes', 'boolean'],
        ]);

        return response()->json(['url' => $create->execute(new CreateDesignPreviewInput(
            path: $given['path'] ?? $screen->previewPath($given['section']),
            actorId: (string) $request->user()?->getAuthIdentifier(),
            embed: (bool) ($given['embed'] ?? false),
        ))]);
    }

    /**
     * The screenshot a theme declares; the request names only the theme.
     */
    public function screenshot(string $code, DesignScreen $screen): BinaryFileResponse
    {
        $screenshot = $screen->screenshot($code) ?? abort(404);

        return response()->file($screenshot['path'], ['Content-Type' => $screenshot['type']]);
    }
}
