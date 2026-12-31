<?php

/**
 * Registers each usable theme's `theme.{code}` settings group (spec §5.9):
 * the settings its manifest declares, in manifest order, then its navigation
 * slots, as ThemeSlotSettings builds them. Structure › Themes is its screen.
 *
 * @package Teme
 * @since   0.7.0-alpha.2
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Design;

use App\Domain\Cache\PageTags;
use App\Domain\Menus\ThemeSlotSettings;
use App\Domain\Settings\SettingsRegistry;
use App\Domain\Themes\Manifest;
use App\Domain\Themes\ManifestValidator;
use App\Domain\Themes\ThemeRegistry;
use Teme\Contracts\Settings\Setting;
use Teme\Contracts\Settings\SettingsGroup;

final readonly class ThemeSettings
{
    public function __construct(private SettingsRegistry $registry) {}

    /**
     * Builds the group of each usable theme that declares settings or
     * navigation slots, through replace(), so running it again, as tests do
     * after changing the theme paths, rebuilds them.
     */
    public function register(ThemeRegistry $themes): void
    {
        foreach ($themes->all() as $theme) {
            $manifest = $theme->usable() ? $theme->manifest : null;

            if ($manifest === null) {
                continue;
            }

            $settings = [
                ...$this->styleSetting($manifest),
                ...array_map($this->setting(...), $manifest->settings()),
                ...ThemeSlotSettings::settings($manifest),
            ];

            if ($settings === []) {
                continue;
            }

            $name = $manifest->name();

            $this->registry->replace(new SettingsGroup(
                key: ThemeSlotSettings::groupKey($theme->code),
                label: $name,
                description: "The {$name} theme's own settings, and which menu each place in it shows.",
                section: 'site',
                ability: 'settings.design.manage',
                settings: $settings,
                since: '0.1.0',
                cacheTags: [PageTags::THEME],
                screen: 'themes.index',
            ));
        }
    }

    /**
     * The Style select core adds when the theme declares styles (issue 371),
     * defaulting to the first style, or [] when it declares none.
     *
     * @return list<Setting>
     */
    private function styleSetting(Manifest $manifest): array
    {
        $styles = $manifest->styles();

        if ($styles === []) {
            return [];
        }

        $options = [];

        foreach ($styles as $name => $style) {
            $options[$name] = $style['label'];
        }

        return [
            Setting::select(ManifestValidator::STYLE_SETTING, 'Style', 'Which look the theme draws with.', '1.8.0', $options)
                ->default((string) array_key_first($options))
                ->fieldset('site'),
        ];
    }

    /**
     * One manifest setting as a declaration. ManifestValidator has checked
     * it, so the theme is usable only when this can't throw; a setting
     * without a description is described by its label.
     *
     * @param  array<string, mixed>  $declared
     */
    private function setting(array $declared): Setting
    {
        $key = (string) $declared['key'];
        $label = (string) $declared['label'];
        $description = (string) ($declared['description'] ?? $label);
        // Words by language are ThemeWords' to give: the setting itself is empty until the site writes its own.
        $default = in_array($declared['type'], ['text', 'textarea'], true) && is_array($declared['default']) ? '' : $declared['default'];

        $setting = match ($declared['type']) {
            'select' => Setting::select($key, $label, $description, '0.1.0', array_map(strval(...), (array) $declared['options']))->default((string) $default),
            'boolean' => Setting::boolean($key, $label, $description, '0.1.0')->default((bool) $default),
            'color' => Setting::color($key, $label, $description, '0.1.0')->default(strtolower((string) $default)),
            'number' => $this->number($key, $label, $description, $declared, (int) $default),
            'image' => Setting::media($key, $label, $description, '1.8.0')->default(''),
            'menu' => Setting::text($key, $label, $description, '1.8.0')->default((string) $default),
            'links' => Setting::repeater($key, $label, $description, '1.8.0', [
                Setting::text('label', 'Label', 'The link’s label.', '1.8.0')->required(),
                Setting::url('address', 'Address', 'The link’s address.', '1.8.0')->required(),
            ])->max(ManifestValidator::MOST_LINKS)->itemTitle('label')->default(is_array($default) ? $default : []),
            'term' => Setting::term($key, $label, $description, '1.22.0', (string) $declared['taxonomy'])->default(''),
            'terms' => Setting::term($key, $label, $description, '1.22.0', (string) $declared['taxonomy'], true)->default([]),
            'url' => Setting::url($key, $label, $description, '1.8.0')->default((string) $default),
            'textarea' => Setting::textarea($key, $label, $description, '1.8.0')->default((string) $default),
            default => Setting::text($key, $label, $description, '0.1.0')->default((string) $default),
        };

        $setting = $setting->fieldset((string) $declared['fieldset']);

        if (isset($declared['group']) && is_string($declared['group'])) {
            $setting = $setting->group($declared['group']);
        }

        return isset($declared['visible_when']) ? $setting->visibleWhen((array) $declared['visible_when']) : $setting;
    }

    /**
     * A number setting with its optional min, max and unit.
     *
     * @param  array<string, mixed>  $declared
     */
    private function number(string $key, string $label, string $description, array $declared, int $default): Setting
    {
        // Required so clearing the field can't store 0 when that is below min.
        $setting = Setting::number($key, $label, $description, '1.8.0')->default($default)->required();

        if (isset($declared['min']) && is_int($declared['min'])) {
            $setting = $setting->min($declared['min']);
        }

        if (isset($declared['max']) && is_int($declared['max'])) {
            $setting = $setting->max($declared['max']);
        }

        if (isset($declared['step']) && is_int($declared['step']) && $declared['step'] >= 1) {
            $setting = $setting->step($declared['step']);
        }

        if (isset($declared['unit']) && is_string($declared['unit']) && $declared['unit'] !== '') {
            $setting = $setting->unit($declared['unit']);
        }

        return $setting;
    }
}
