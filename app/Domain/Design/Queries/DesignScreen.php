<?php

/**
 * What Structure › Themes shows of the design: the themes with their states, the
 * theme being previewed, the chosen theme's settings by fieldset and its menu
 * places, each value the draft's over the live one, and whether a draft is
 * pending, and whether that theme draws the site's logo. Also each
 * section's preview address, and a theme's screenshot.
 *
 * @package Teme
 * @since   0.7.0-alpha.2
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Design\Queries;

use App\Domain\Addresses\Addresses;
use App\Domain\Addresses\AddressSettings;
use App\Domain\Addresses\ListingTypes;
use App\Domain\Cards\CardMedia;
use App\Domain\Contents\Models\Content;
use App\Domain\Design\ThemeWords;
use App\Domain\Extensions\Queries\ExtensionsScreen;
use App\Domain\Languages\SiteLanguages;
use App\Domain\Menus\Models\Navigation;
use App\Domain\Menus\ThemeSlotSettings;
use App\Domain\Settings\DraftedWords;
use App\Domain\Settings\Models\SettingsGroupRecord;
use App\Domain\Settings\SettingsRegistry;
use App\Domain\Site\ListingViews;
use App\Domain\Taxonomy\Models\Term;
use App\Domain\Taxonomy\PrimaryCategory;
use App\Domain\Themes\ManifestValidator;
use App\Domain\Themes\Theme;
use App\Domain\Themes\ThemeRegistry;
use App\Domain\Updates\TemeVersion;
use App\Models\User;
use finfo;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Teme\Contracts\Settings\Setting;
use Teme\Contracts\Settings\SettingsReader;
use Teme\Contracts\Settings\SettingType;
use UnexpectedValueException;

final readonly class DesignScreen
{
    public const string DESIGN_GROUP = 'design';

    /** The image types a screenshot may be, by the extension its name gives. */
    private const array SCREENSHOT_TYPES = ['png' => 'image/png', 'jpg' => 'image/jpeg', 'webp' => 'image/webp'];

    public function __construct(
        private ThemeRegistry $themes,
        private SettingsRegistry $registry,
        private SettingsReader $settings,
        private ExtensionsScreen $extensions,
        private CardMedia $media,
        private ThemeWords $words,
        private SiteLanguages $languages,
    ) {}

    /**
     * The screen's props.
     *
     * @return array{
     *     themes: list<array{code: string, name: string, version: string, description: string, author: string, authorUrl: string, homepage: string, usable: bool, errors: list<string>, live: bool, state: string, screenshot: string|null, origin: 'image'|'extensions', source: string|null, package: string|null}>,
     *     theme: string,
     *     preview: array{code: string, name: string, version: string, changed: bool}|null,
     *     themeGroup: string|null,
     *     fieldsets: array<string, list<array{key: string, type: string, label: string, description: string, options: array<string, string>, visibleWhen: array<string, mixed>, group: string|null, min: int|null, max: int|null, step: int|null, unit: string|null, fields?: list<array<string, mixed>>, itemTitle?: string|null, taxonomy?: string, names?: array<string, string>}>>,
     *     values: array{design: array<string, mixed>, theme: array<string, mixed>},
     *     media: array<string, array<string, mixed>|null>,
     *     slots: list<array{slot: string, key: string, label: string, navigationId: string}>,
     *     menus: list<array{id: string, name: string}>,
     *     draft: array{by: string|null, at: string, count: int, values: array<string, array<string, mixed>>}|null,
     *     themeShowsLogo: bool,
     *     words: array{keys: list<string>, languages: list<array{tag: string, name: string, direction: string, isDefault: bool, paths: array<string, string>}>, values: array<string, array<string, string>>, brought: array<string, array<string, string>>, own: array<string, array{words: string, language: string}>}|null,
     * }
     */
    public function data(): array
    {
        $design = $this->values(self::DESIGN_GROUP);
        $liveTheme = $this->settings->string(self::DESIGN_GROUP, 'theme');
        $chosenCode = (string) $design['theme'];
        $chosen = $this->themes->find($chosenCode);
        $chosen = $chosen !== null && $chosen->usable() ? $chosen : null;
        $group = $chosen === null ? null : ThemeSlotSettings::groupKey($chosen->code);
        $definition = $group === null ? null : $this->registry->find($group);
        $themeValues = $definition === null ? [] : $this->values($definition->key);
        $themes = array_values($this->themes->all());
        // The theme the site names first, as people look for it first; the rest as found.
        usort($themes, fn (Theme $a, Theme $b): int => ($b->code === $liveTheme) <=> ($a->code === $liveTheme));
        $origins = $this->extensions->origins(array_column(array_map(fn (Theme $theme): array => [$theme->code, $theme->path], $themes), 1, 0));
        $fieldsets = $this->fieldsets($definition->settings ?? [], $themeValues);
        $themeMedia = $this->mediaOf($definition->settings ?? [], $themeValues);
        $siteIconId = (string) ($design['site_icon'] ?? '');
        $siteLogoId = (string) ($design['site_logo'] ?? '');
        $siteMedia = $this->media->forIds(array_values(array_filter([$siteIconId, $siteLogoId], fn (string $id): bool => $id !== '')));

        return [
            'themes' => array_map(fn (Theme $theme): array => [
                'code' => $theme->code,
                'name' => $theme->manifest?->name() ?? $theme->code,
                'version' => $theme->manifest?->version() ?? '',
                'description' => $theme->manifest?->description() ?? '',
                'author' => $theme->manifest?->author() ?? '',
                'authorUrl' => $theme->manifest?->authorUrl() ?? '',
                'homepage' => $theme->manifest?->homepage() ?? '',
                'usable' => $theme->usable(),
                'errors' => $theme->errors,
                'live' => $theme->code === $liveTheme,
                'state' => $this->state($theme, $liveTheme, $chosenCode),
                'screenshot' => $this->screenshot($theme->code) === null ? null : route('themes.screenshot', ['code' => $theme->code]),
                // Installed from the admin, or part of the site's build (I-211).
                ...($origins[$theme->code] ?? ['origin' => 'image', 'source' => null, 'package' => null]),
            ], $themes),
            'theme' => $chosenCode,
            'preview' => $chosen === null || $chosen->code === $liveTheme ? null : $this->preview($chosen),
            'themeGroup' => $definition?->key,
            'fieldsets' => $fieldsets,
            'values' => ['design' => $design, 'theme' => $themeValues],
            'media' => [
                ...$themeMedia,
                'site_icon' => $siteMedia[$siteIconId] ?? null,
                'site_logo' => $siteMedia[$siteLogoId] ?? null,
            ],
            // Whether the chosen theme draws a logo, which it declares with images.logo (issue 22).
            'themeShowsLogo' => $this->showsLogo($chosen ?? $this->themes->find($liveTheme)),
            'slots' => $this->slots($definition->settings ?? [], $themeValues),
            'menus' => Navigation::query()->orderBy('name')->orderBy('id')->get(['id', 'name'])
                ->map(fn (Navigation $menu): array => ['id' => $menu->id, 'name' => $menu->name])->values()->all(),
            'draft' => $this->draft(),
            'words' => $this->words($definition?->key),
        ];
    }

    /**
     * The chosen theme's words (issue 1940): the settings that hold them; the
     * site's languages, the default first, each with its own name and, but
     * for the default, the pages the preview shows in it; what the site has
     * in each other one, the draft's over the live; the words the theme
     * brings in each language; and its own default, which shows when nothing
     * else does. Null for a theme with none.
     *
     * @return array{keys: list<string>, languages: list<array{tag: string, name: string, direction: string, isDefault: bool, paths: array<string, string>}>, values: array<string, array<string, string>>, brought: array<string, array<string, string>>, own: array<string, array{words: string, language: string}>}|null
     */
    private function words(?string $group): ?array
    {
        $keys = $group === null ? [] : $this->words->keys($group);

        if ($group === null || $keys === []) {
            return null;
        }

        $record = SettingsGroupRecord::query()->find($group);
        $drafted = DraftedWords::in($record->draft_values ?? []);
        $languages = $this->languages->all();
        $values = [];
        $brought = [];
        $own = [];

        foreach (array_slice($languages, 1) as $tag) {
            $values[$tag] = array_map(strval(...), array_intersect_key([...($record->translations[$tag] ?? []), ...($drafted[$tag] ?? [])], array_flip($keys)));
        }

        foreach ($keys as $key) {
            $default = $this->words->own($group, $key);

            if ($default === null) {
                continue;
            }

            $own[$key] = ['words' => $default['words'], 'language' => $this->languages->native($default['tag'])];
            $brought[$key] = array_filter(array_combine($languages, array_map(fn (string $tag): ?string => $this->words->brought($group, $key, $tag), $languages)), is_string(...));
        }

        return [
            'keys' => $keys,
            // compact(): the key is a language's tag, never the taxonomy (NoTypeLiteralsTest).
            'languages' => array_map(fn (string $tag, int $at): array => compact('tag') + [
                'name' => $this->languages->native($tag),
                'direction' => $this->languages->direction($tag),
                'isDefault' => $at === 0,
                'paths' => $at === 0 ? [] : $this->previewPathsIn($tag),
            ], $languages, array_keys($languages)),
            'values' => $values,
            'brought' => $brought,
            'own' => $own,
        ];
    }

    /**
     * Whether a theme draws the site's logo: it declares the `logo` image
     * context, the space its header gives the logo (issue 22).
     */
    private function showsLogo(?Theme $theme): bool
    {
        return array_key_exists('logo', $theme?->manifest?->images() ?? []);
    }

    /**
     * The site-relative address a section's Preview opens, with the trailing
     * slash its pattern gives: the home page for Site; where the latest posts
     * are served for Latest posts; the newest item the home page lists for
     * Content; and that item's first term in its type's first hierarchical
     * taxonomy for Archive. '/' when there is none.
     */
    public function previewPath(string $section): string
    {
        return match ($section) {
            'site' => '/',
            'latest' => $this->latestPath(),
            'content' => $this->contentPath(),
            'archive' => $this->archiveTermPath($this->newestListedItem()),
            default => throw new InvalidArgumentException("No design section [{$section}]."),
        };
    }

    /**
     * The pages the live preview can show, for its page chooser: the home
     * page, the newest article and an archive, each with its site-relative
     * address, as previewPath() gives it.
     *
     * @since 1.23.0
     *
     * @return list<array{key: string, label: string, path: string}>
     */
    public function previewPages(): array
    {
        return [
            ['key' => 'site', 'label' => __('Home'), 'path' => $this->previewPath('site')],
            ['key' => 'content', 'label' => __('An article'), 'path' => $this->previewPath('content')],
            ['key' => 'archive', 'label' => __('An archive'), 'path' => $this->previewPath('archive')],
        ];
    }

    /**
     * The file and type of the screenshot a theme declares, installed with
     * this code, usable or not; or null unless the declared path passes the
     * manifest's check, resolves inside the theme's own folder, and holds the
     * image its name says. No path ever comes from the request.
     *
     * @return array{path: string, type: string}|null
     */
    public function screenshot(string $code): ?array
    {
        $theme = $this->themes->find($code);
        $declared = $theme?->manifest?->screenshot() ?? '';

        if ($theme === null || preg_match(ManifestValidator::SCREENSHOT, $declared) !== 1) {
            return null;
        }

        $folder = realpath($theme->path);
        $file = realpath($theme->path.'/'.$declared);

        if ($folder === false || $file === false || ! is_file($file) || ! str_starts_with($file, $folder.DIRECTORY_SEPARATOR)) {
            return null;
        }

        $type = (new finfo(FILEINFO_MIME_TYPE))->file($file);
        $named = self::SCREENSHOT_TYPES[strtolower(pathinfo($file, PATHINFO_EXTENSION))] ?? null;

        return $type !== false && $type === $named ? ['path' => $file, 'type' => $type] : null;
    }

    /**
     * The theme the design's draft would switch the site to, by its code,
     * usable or not; null when the draft holds no switch.
     */
    public function draftedTheme(): ?string
    {
        $drafted = SettingsGroupRecord::query()->find(self::DESIGN_GROUP)?->draft_values['theme'] ?? null;

        return is_string($drafted) && $drafted !== $this->settings->string(self::DESIGN_GROUP, 'theme') ? $drafted : null;
    }

    /**
     * How Structure › Themes names a theme's state: "active", the usable theme the
     * site is drawn with; "previewing", the usable theme the draft would make
     * live; "available", any other usable theme; "incompatible", one made for
     * another Teme; "broken", one with any other error.
     */
    private function state(Theme $theme, string $live, string $chosen): string
    {
        return match (true) {
            $theme->usable() && $theme->code === $live => 'active',
            $theme->usable() && $theme->code === $chosen => 'previewing',
            $theme->usable() => 'available',
            $this->incompatible($theme) => 'incompatible',
            default => 'broken',
        };
    }

    /**
     * Whether the theme's requires.teme is a constraint this Teme doesn't
     * meet. One that can't be read is the manifest's own error: broken.
     */
    private function incompatible(Theme $theme): bool
    {
        $constraint = $theme->manifest?->requiresTeme() ?? '';

        try {
            return $constraint !== '' && ! TemeVersion::meets($constraint);
        } catch (UnexpectedValueException) {
            return false;
        }
    }

    /**
     * The theme the draft would make live: its code, name and version, and
     * whether its own settings or places hold unpublished changes.
     *
     * @return array{code: string, name: string, version: string, changed: bool}
     */
    private function preview(Theme $theme): array
    {
        return [
            'code' => $theme->code,
            'name' => $theme->manifest?->name() ?? $theme->code,
            'version' => $theme->manifest?->version() ?? '',
            'changed' => SettingsGroupRecord::query()->find(ThemeSlotSettings::groupKey($theme->code))?->draft_values !== null,
        ];
    }

    /**
     * A group's values, the draft's over the live ones, key by key.
     *
     * @return array<string, mixed>
     */
    private function values(string $group): array
    {
        $values = $this->settings->group($group);
        $draft = SettingsGroupRecord::query()->find($group)->draft_values ?? [];

        return array_intersect_key($draft, $values) + $values;
    }

    /**
     * The theme's own settings, by fieldset, in manifest order; its slots
     * have none, and are shown as the menus section. A setting's group is
     * the foldable section it sits in; settings without one stay at the top.
     *
     * @param  list<Setting>  $settings
     * @param  array<string, mixed>  $values  the theme's values, for the names of the terms chosen
     *
     * @return array<string, list<array{key: string, type: string, label: string, description: string, options: array<string, string>, visibleWhen: array<string, mixed>, group: string|null, min: int|null, max: int|null, step: int|null, unit: string|null, fields?: list<array<string, mixed>>, itemTitle?: string|null, taxonomy?: string, names?: array<string, string>}>>
     */
    private function fieldsets(array $settings, array $values = []): array
    {
        $fieldsets = array_fill_keys(Setting::FIELDSETS, []);
        $declared = $this->declaredSettings();

        foreach ($settings as $setting) {
            if ($setting->fieldset !== null) {
                $raw = $declared[$setting->key] ?? [];
                $field = [
                    'key' => $setting->key,
                    'type' => $this->fieldType($setting, $raw),
                    'label' => $setting->label,
                    'description' => $setting->description === $setting->label ? '' : $setting->description,
                    'options' => $setting->options,
                    'visibleWhen' => $setting->visibleWhen,
                    'group' => $setting->group,
                    'min' => $setting->min,
                    'max' => $setting->max,
                    'step' => $setting->step,
                    'unit' => $setting->unit,
                ];

                if ($setting->type === SettingType::Term) {
                    $field['taxonomy'] = (string) $setting->taxonomy;
                    $field['names'] = $this->termNames($setting, $values);
                }

                if ($setting->type === SettingType::Repeater) {
                    $field['fields'] = array_map(fn (Setting $child): array => [
                        'key' => $child->key,
                        'type' => $child->type->value,
                        'label' => $child->label,
                        'description' => $child->description === $child->label ? '' : $child->description,
                        'options' => $child->options,
                        'visibleWhen' => $child->visibleWhen,
                        'group' => null,
                        'min' => $child->min,
                        'max' => $child->max,
                        'step' => null,
                        'unit' => $child->unit,
                    ], $setting->fields);
                    $field['itemTitle'] = $setting->itemTitle;
                }

                $fieldsets[$setting->fieldset][] = $field;
            }
        }

        return $fieldsets;
    }

    /**
     * The names of the terms a term setting holds, by slug, so the control draws names; a slug with no term now has none and is drawn as it is.
     *
     * @param  array<string, mixed>  $values
     *
     * @return array<string, string>
     */
    private function termNames(Setting $setting, array $values): array
    {
        $slugs = array_values(array_filter(array_map(fn (mixed $slug): string => is_string($slug) ? $slug : '', (array) ($values[$setting->key] ?? [])), fn (string $slug): bool => $slug !== ''));

        if ($slugs === []) {
            return [];
        }

        // Two languages may share a slug (issue 1516): the last one read stays, the default language's where it has the term.
        return DB::table('terms')->where('taxonomy', $setting->taxonomy)->whereIn('slug', $slugs)
            ->orderByRaw('(language IS NULL)::int')->pluck('name', 'slug')->map(fn (mixed $name): string => (string) $name)->all();
    }

    /**
     * Each media setting's chosen image, or null when none or gone.
     *
     * @param  list<Setting>  $settings
     * @param  array<string, mixed>  $values
     *
     * @return array<string, array<string, mixed>|null>
     */
    private function mediaOf(array $settings, array $values): array
    {
        $chosen = [];

        foreach ($settings as $setting) {
            if ($setting->type === SettingType::Media) {
                $chosen[$setting->key] = (string) ($values[$setting->key] ?? '');
            }
        }

        $images = $this->media->forIds(array_values($chosen));

        return array_map(fn (string $id): ?array => $images[$id] ?? null, $chosen);
    }

    /**
     * The chosen theme's declared settings, keyed by key, for presentation
     * details the Setting declaration does not keep (step, menu type).
     *
     * @return array<string, array<string, mixed>>
     */
    private function declaredSettings(): array
    {
        $code = (string) $this->values(self::DESIGN_GROUP)['theme'];
        $declared = [];

        foreach ($this->themes->find($code)?->manifest?->settings() ?? [] as $setting) {
            if (is_string($setting['key'] ?? null)) {
                $declared[$setting['key']] = $setting;
            }
        }

        return $declared;
    }

    /**
     * The control type the settings screen draws: a menu stays "menu" even
     * though it is stored as text; an image is the media control.
     *
     * @param  array<string, mixed>  $raw
     */
    private function fieldType(Setting $setting, array $raw): string
    {
        return match ($raw['type'] ?? $setting->type->value) {
            'menu' => 'menu',
            'image' => 'media',
            'links' => 'repeater',
            // The registry's one term type, drawn as one control or a list of them.
            'term', 'terms' => $setting->multiple ? 'terms' : 'term',
            default => $setting->type->value,
        };
    }

    /**
     * The theme's menu places, each with the menu it would show.
     *
     * @param  list<Setting>  $settings
     * @param  array<string, mixed>  $values
     *
     * @return list<array{slot: string, key: string, label: string, navigationId: string}>
     */
    private function slots(array $settings, array $values): array
    {
        $slots = [];

        foreach ($settings as $setting) {
            if (str_starts_with($setting->key, ThemeSlotSettings::SETTING_PREFIX)) {
                $slots[] = [
                    'slot' => substr($setting->key, strlen(ThemeSlotSettings::SETTING_PREFIX)),
                    'key' => $setting->key,
                    'label' => $setting->label,
                    'navigationId' => (string) ($values[$setting->key] ?? ''),
                ];
            }
        }

        return $slots;
    }

    /**
     * Who last changed the pending draft, and when; how many settings it
     * changes, and their values by group, which a discard's Undo sends back.
     * Null when nothing is pending.
     *
     * @return array{by: string|null, at: string, count: int, values: array<string, array<string, mixed>>}|null
     */
    private function draft(): ?array
    {
        $records = SettingsGroupRecord::query()
            ->whereNotNull('draft_values')
            ->where(fn ($query) => $query->where('group_key', self::DESIGN_GROUP)->orWhere('group_key', 'like', ThemeSlotSettings::GROUP_PREFIX.'%'))
            ->orderByDesc('draft_updated_at')
            ->get();

        $latest = $records->first();

        if ($latest === null) {
            return null;
        }

        $values = [];
        foreach ($records as $record) {
            $values[$record->group_key] = $record->draft_values ?? [];
        }

        return [
            'by' => $latest->draft_updated_by === null ? null : User::query()->find($latest->draft_updated_by)?->name,
            'at' => (string) $latest->draft_updated_at?->toIso8601String(),
            'count' => array_sum(array_map('count', $values)),
            'values' => $values,
        ];
    }

    private function latestPath(): string
    {
        $addresses = AddressSettings::current();

        if ($addresses->frontShows !== AddressSettings::FRONT_PAGE || $addresses->postsPageId === '') {
            return '/';
        }

        $postsPage = Content::query()->find($addresses->postsPageId);

        return $postsPage === null ? '/' : (Addresses::relativeUrl($postsPage) ?? '/');
    }

    /**
     * The page of a language the live preview shows for each of
     * previewPages(): its home page, its newest article and that article's
     * archive, or its home page while it has none (issue 1940).
     *
     * @return array<string, string>
     */
    private function previewPathsIn(string $tag): array
    {
        $home = '/'.$this->languages->prefix($tag).'/';
        $item = $this->newestListedItem($this->languages->stored($tag));

        return [
            'site' => $home,
            'content' => $item === null ? $home : (Addresses::relativeUrl($item) ?? $home),
            'archive' => $this->archiveTermPath($item, $home),
        ];
    }

    private function contentPath(): string
    {
        $item = $this->newestListedItem();

        return $item === null ? '/' : (Addresses::relativeUrl($item) ?? '/');
    }

    /** The newest item the home page lists, in any language, or in this other one. */
    private function newestListedItem(?string $language = null): ?Content
    {
        $types = ListingTypes::onHome();
        $id = $types === [] ? null : ListingViews::archive($types)
            ->when($language !== null, fn (Builder $items): Builder => $items->where('contents.language', $language))
            ->orderByDesc('published_at')->orderByDesc('id')->value('id');

        return $id === null ? null : Content::query()->find($id);
    }

    private function archiveTermPath(?Content $item, string $otherwise = '/'): string
    {
        $taxonomy = $item === null ? null : PrimaryCategory::taxonomyFor((string) $item->type);

        if ($item === null || $taxonomy === null) {
            return $otherwise;
        }

        $termId = DB::table('content_terms')
            ->join('terms', 'terms.id', '=', 'content_terms.term_id')
            ->where('content_terms.content_id', $item->id)
            ->where('content_terms.scope', 'published')
            ->where('terms.taxonomy', $taxonomy)
            ->orderBy('content_terms.position')
            ->value('terms.id');

        $term = $termId === null ? null : Term::query()->find($termId);

        return $term === null ? $otherwise : (Addresses::relativeUrl($term) ?? $otherwise);
    }
}
