<?php

/**
 * The cards, embed providers and image sizes as the editor in the browser
 * needs them. It exists so that the browser never carries a second copy of
 * a card's definition: each card's name, label, menu entry, attributes and
 * defaults come from its CardType on the server, and the editor reads them
 * from here.
 *
 * @package Teme
 * @since   0.7.0-alpha.2
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Cards;

use App\Domain\Cards\Attributes\PluginCardAttributes;
use App\Domain\Cards\Plugin\PluginCards;
use App\Domain\Cards\Theme\ThemeCards;
use App\Domain\Plugins\ImportedBlocks\ImportedConverters;
use App\Domain\Plugins\ManifestText;
use App\Domain\Plugins\Models\PluginRecord;
use App\Domain\Plugins\PluginRegistry;
use App\Domain\Settings\Queries\SettingsForm;
use App\Domain\Themes\ActiveTheme;
use Teme\Contracts\Settings\Setting;

final class CardManifest
{
    /**
     * @return array{
     *     cards: list<array{name: string, label: string, description: string, menuLabel: string, group: string, keywords: list<string>, icon: string, inMenus: bool, regionOnly: bool, attributes: list<array{name: string, default: mixed, options: list<string>|null}>}>,
     *     embedProviders: list<array{name: string, match: string, frame: string, kind: string}>,
     *     imageSizes: array<string, string>,
     *     pluginCards: list<array{key: string, code: string, plugin: string, label: string, description: string, icon: string, keywords: list<string>, places: list<string>, edit: string, fields: list<array<string, mixed>>}>,
     *     themeCards: list<array{key: string, theme: string, themeName: string, label: string, description: string, icon: string, keywords: list<string>, fields: list<array<string, mixed>>}>,
     *     cardAttributes: list<array{card: string, code: string, plugin: string, key: string, type: string, label: string, default: mixed, options: list<array{value: string, label: string}>}>,
     *     importedConverters: list<array{kind: string, name: string, plugin: string, pluginLabel: string, card: string}>,
     *     declaredCards: list<array{key: string, label: string, plugin: string, as: string|null}>,
     * }
     */
    public static function forBrowser(CardRegistry $registry): array
    {
        $cards = [];

        foreach ($registry->all() as $card) {
            $menu = $card->menu();
            $attributes = [];

            foreach ($card->attributes() as $name => $attribute) {
                $attributes[] = ['name' => $name, 'default' => $attribute->default, 'options' => self::options($attribute)];
            }

            $cards[] = [
                'name' => $card->name(),
                'label' => $card->label(),
                'description' => $card->description(),
                'menuLabel' => $menu->label,
                'group' => $menu->group,
                'keywords' => $menu->keywords,
                'icon' => $menu->icon,
                'inMenus' => $menu->inMenus,
                'regionOnly' => $menu->regionOnly,
                'attributes' => $attributes,
            ];
        }

        $providers = [];

        // The patterns carry PHP's ~ delimiters; the browser builds them with
        // new RegExp(), and they use nothing JavaScript's patterns lack.
        foreach ((array) config('embeds.providers', []) as $name => $provider) {
            $providers[] = [
                'name' => (string) $name,
                'match' => substr((string) $provider['match'], 1, -1),
                'frame' => (string) $provider['frame'],
                'kind' => (string) ($provider['kind'] ?? 'link'),
            ];
        }

        // The active theme's image contexts, so the editor's images carry
        // the sizes the site's do (I-245).
        $imageSizes = app(ActiveTheme::class)->get()?->manifest?->images() ?? [];

        return ['cards' => $cards, 'embedProviders' => $providers, 'imageSizes' => $imageSizes, 'pluginCards' => self::pluginCards(), 'themeCards' => self::themeCards(), 'cardAttributes' => app(PluginCardAttributes::class)->forBrowser(), 'importedConverters' => app(ImportedConverters::class)->forBrowser(), 'declaredCards' => self::declaredCards()];
    }

    /**
     * The running plugins' cards, each with its fields as the settings form
     * draws them, a choice field as type "choice", and its plugin's words in
     * the current locale (docs/guides/developers/plugins/cards.md).
     *
     * @return list<array{key: string, code: string, plugin: string, label: string, description: string, icon: string, keywords: list<string>, places: list<string>, edit: string, fields: list<array<string, mixed>>}>
     */
    private static function pluginCards(): array
    {
        $form = app(SettingsForm::class);
        $locale = app()->getLocale();
        $cards = [];

        foreach (app(PluginCards::class)->all() as $definition) {
            $words = ManifestText::for($definition->code);
            $fields = [];

            foreach ($definition->fields as $field) {
                $shaped = $form->fieldOf($field);
                $shaped['label'] = $words->text($field->label, $locale);
                $shaped['description'] = $words->text($field->description, $locale);
                $shaped['default'] = $field->default;

                if (in_array($field->key, $definition->choiceKeys, true)) {
                    $shaped['type'] = 'choice';
                }

                $fields[] = $shaped;
            }

            $cards[] = [
                'key' => $definition->key(),
                'code' => $definition->code,
                'plugin' => $words->text($definition->plugin, $locale),
                'label' => $words->text($definition->label, $locale),
                'description' => $words->text($definition->description, $locale),
                'icon' => $definition->icon,
                'keywords' => $definition->keywords,
                'places' => $definition->places,
                'edit' => $definition->edit(),
                'fields' => $fields,
            ];
        }

        return $cards;
    }

    /**
     * Every card an installed plugin declares, running or not, by key, with
     * its label, its plugin's label and the stand-in it leaves: what the editor
     * says of a card whose plugin is off (docs/guides/developers/plugins/cards.md).
     *
     * @return list<array{key: string, label: string, plugin: string, as: string|null}>
     */
    private static function declaredCards(): array
    {
        $locale = app()->getLocale();
        $codes = PluginRecord::query()->pluck('code', 'name')->all();
        $cards = [];

        foreach (app(PluginRegistry::class)->all() as $name => $found) {
            $code = $codes[$name] ?? null;
            $manifest = $found->manifest ?? null;

            if ($code === null || $manifest === null) {
                continue;
            }

            $words = ManifestText::for((string) $code);

            foreach (is_array($manifest->contributes()['cards'] ?? null) ? $manifest->contributes()['cards'] : [] as $card) {
                if (! is_array($card) || ! is_string($card['id'] ?? null)) {
                    continue;
                }

                $cards[] = [
                    'key' => $code.':'.$card['id'],
                    'label' => $words->text(is_string($card['label'] ?? null) ? $card['label'] : $card['id'], $locale),
                    'plugin' => $words->text($manifest->label(), $locale),
                    'as' => is_array($card['fallback'] ?? null) ? (string) ($card['fallback']['as'] ?? '') : null,
                ];
            }
        }

        return $cards;
    }

    /**
     * Every installed theme's cards, each with its theme's name and its
     * fields as the settings form draws them, so a region kept from another
     * theme still shows what it holds (docs/guides/developers/themes/regions.md).
     *
     * @return list<array{key: string, theme: string, themeName: string, label: string, description: string, icon: string, keywords: list<string>, fields: list<array<string, mixed>>}>
     */
    private static function themeCards(): array
    {
        $form = app(SettingsForm::class);
        $cards = [];

        foreach (app(ThemeCards::class)->all() as $definition) {
            $cards[] = [
                'key' => $definition->key(),
                'theme' => $definition->theme,
                'themeName' => $definition->themeName,
                'label' => $definition->label,
                'description' => $definition->description,
                'icon' => $definition->icon,
                'keywords' => $definition->keywords,
                'fields' => array_map(fn (Setting $field): array => [...$form->fieldOf($field), 'default' => $field->default], $definition->fields),
            ];
        }

        return $cards;
    }

    /**
     * The values an attribute's `in:` rule allows, for the card views to
     * offer as a choice, or null when it has no such rule.
     *
     * @return list<string>|null
     */
    private static function options(CardAttribute $attribute): ?array
    {
        foreach ($attribute->rules as $rule) {
            if (is_string($rule) && str_starts_with($rule, 'in:')) {
                return explode(',', substr($rule, 3));
            }
        }

        return null;
    }
}
