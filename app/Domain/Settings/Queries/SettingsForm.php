<?php

/**
 * Everything the generated settings page needs, and nothing it must not have:
 * secret values never leave the server — only whether each is set.
 *
 * @package Teme
 * @since   0.7.0-alpha.2
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Settings\Queries;

use App\Domain\Cards\CardMedia;
use App\Domain\Figures\ListSorts;
use App\Domain\Plugins\Contributions\DeclaredSettings;
use App\Domain\Plugins\Contributions\PluginSettingChoices;
use App\Domain\Plugins\Layout\FormLayouts;
use App\Domain\Plugins\PluginRegistry;
use App\Domain\Settings\Models\SettingsGroupRecord;
use App\Domain\Settings\SecretStore;
use App\Domain\Settings\SettingsRegistry;
use App\Domain\Types\ContentTypeRegistry;
use App\Domain\Users\Queries\AuthorOptions;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Support\Facades\DB;
use Teme\Contracts\Settings\Setting;
use Teme\Contracts\Settings\SettingsReader;
use Teme\Contracts\Settings\SettingType;

final class SettingsForm
{
    /** The most terms a term setting offers. */
    private const int MOST_TERMS = 500;

    public function __construct(
        private readonly SettingsRegistry $registry,
        private readonly SettingsReader $settings,
        private readonly SecretStore $secrets,
        private readonly CardMedia $media,
        private readonly AuthorOptions $authors,
        private readonly ContentTypeRegistry $types,
    ) {}

    /**
     * One settings group as its page needs it: the group, its fields, the
     * current values, whether each secret is set, each media setting's chosen
     * image, and the version to save against. Null for a group that does not exist. `screen` is the route
     * of the group's own screen, for a group the generic form never edits.
     * `media` is each media setting's chosen image, as the editor's cards get
     * it, or null when none is chosen or it is gone. A person setting's
     * field lists `people`, `list<array{value: string, label: string}>`:
     * who may write, by name, and the chosen person while they have an
     * account. A list, not a map, so the browser keeps its order. Each
     * field carries its `visibleWhen`: the other settings' values it shows for.
     * A plugin's group carries its words in the person's language.
     *
     * @return array{
     *     group: array{key: string, label: string, description: string, sensitive: bool},
     *     ability: string,
     *     screen: string|null,
     *     fields: list<array<string, mixed>>,
     *     values: array<string, mixed>,
     *     secrets: array<string, array{isSet: bool, source: 'database'|'environment'|null}>,
     *     media: array<string, array{variants: array<string, array{path: string, url: string, width: int, height: int, bytes: int}>, width: int, height: int, alt: string|null, title: string, focalX: int, focalY: int}|null>,
     *     version: int
     * }|null
     */
    public function find(string $group): ?array
    {
        $definition = $this->registry->find($group);

        if ($definition === null) {
            return null;
        }

        $secrets = [];

        foreach ($definition->settings as $setting) {
            if ($setting->type === SettingType::Secret) {
                $secrets[$setting->key] = $this->secrets->status($group, $setting->key);
            }
        }

        $values = $this->settings->group($group);
        $removed = $this->keepExistingPeople($definition->settings, $values);
        $chosen = [];

        foreach ($definition->settings as $setting) {
            if ($setting->type === SettingType::Media) {
                $chosen[$setting->key] = (string) ($values[$setting->key] ?? '');
            }
        }

        $images = $this->media->forIds(array_values($chosen));
        $media = array_map(fn (string $id): ?array => $images[$id] ?? null, $chosen);

        $form = [
            'group' => [
                'key' => $definition->key,
                'label' => $definition->label,
                'description' => $definition->description,
                'sensitive' => $definition->sensitive,
            ],
            'ability' => $definition->ability,
            'screen' => $definition->screen,
            'fields' => ListSorts::withUnavailable($group, $this->withPeople($this->withTerms(array_map(fn (Setting $setting): array => $this->field($setting, $group), $definition->settings), $definition->settings, $values), $values, $removed)),
            'values' => $values,
            'secrets' => $secrets,
            'media' => $media,
            'version' => (int) (SettingsGroupRecord::query()->whereKey($group)->value('version') ?? 0),
        ];

        // A plugin's words in the person's language, from its own lang folder (docs/plans/plugin-sockets-2.md).
        if (! str_starts_with($group, 'plugin.')) {
            return $form;
        }

        $form = DeclaredSettings::translated($form, app()->getLocale());
        $owner = $this->registry->ownerOf($group);
        $contributes = $owner === null ? [] : (app(PluginRegistry::class)->find($owner)?->manifest?->contributes() ?? []);

        // How each field looks, kept apart from what it is (docs/guides/developers/plugins/form-layout.md).
        return [...$form, 'fields' => app(FormLayouts::class)->settings(substr($group, strlen('plugin.')), $form['fields'], $contributes)];
    }

    /**
     * Each term setting's field with its chosen terms among the choices when
     * they come after the first 500: left out, they would show as none and be
     * saved as none (issue 1513).
     *
     * @param  list<array<string, mixed>>  $fields
     * @param  list<Setting>  $settings  in the fields' order
     * @param  array<string, mixed>  $values
     *
     * @return list<array<string, mixed>>
     */
    private function withTerms(array $fields, array $settings, array $values): array
    {
        foreach ($settings as $index => $setting) {
            if ($setting->type !== SettingType::Term) {
                continue;
            }

            /** @var array<string, string> $options */
            $options = $fields[$index]['options'];
            $chosen = array_filter((array) ($values[$setting->key] ?? []), fn (mixed $slug): bool => is_string($slug) && $slug !== '' && ! isset($options[$slug]));

            if ($chosen !== []) {
                $fields[$index]['options'] = $options + DB::table('terms')->where('taxonomy', (string) $setting->taxonomy)->whereIn('slug', $chosen)->orderBy('name')->pluck('name', 'slug')->map(strval(...))->all();
            }
        }

        return $fields;
    }

    /**
     * Each person setting's field with the people it offers: who may write,
     * by name, then the chosen people when they have an account but aren't
     * among them (suspended, or no longer writing). Who may write is read
     * once a form, and only when the group has a person setting. A several-
     * person setting also says how many of its accounts are gone (issue 858).
     *
     * @param  list<array<string, mixed>>  $fields
     * @param  array<string, mixed>  $values
     * @param  array<string, int>  $removed  each several-person setting's accounts that are gone, by key
     *
     * @return list<array<string, mixed>>
     */
    private function withPeople(array $fields, array $values, array $removed = []): array
    {
        $writers = null;

        foreach ($fields as $index => $field) {
            if ($field['type'] !== SettingType::Person->value) {
                continue;
            }

            $writers ??= array_map(fn (array $author): array => ['value' => (string) $author['value'], 'label' => $author['label']], $this->authors->all());
            $people = $writers;
            $chosen = $values[$field['key']] ?? '';

            foreach (($field['multiple'] ?? false) === true ? (is_array($chosen) ? $chosen : []) : [$chosen] as $id) {
                if (is_string($id) && preg_match('/^[1-9][0-9]{0,18}$/', $id) === 1 && ! in_array($id, array_column($people, 'value'), true)) {
                    $name = DB::table('users')->where('id', (int) $id)->value('name');

                    if (is_string($name)) {
                        $people[] = ['value' => $id, 'label' => $name];
                    }
                }
            }

            $fields[$index]['people'] = $people;

            if (($field['multiple'] ?? false) === true) {
                $fields[$index]['removed'] = $removed[$field['key']] ?? 0;
            }
        }

        return $fields;
    }

    /**
     * Drops from each several-person setting's stored list the accounts
     * that no longer exist, and counts them by key (issue 858). The form shows
     * the rest, so a save keeps only what the form shows.
     *
     * @param  iterable<Setting>  $settings
     * @param  array<string, mixed>  $values  by reference: the stored values, with the gone accounts dropped
     *
     * @return array<string, int>
     */
    private function keepExistingPeople(iterable $settings, array &$values): array
    {
        $removed = [];

        foreach ($settings as $setting) {
            if ($setting->type !== SettingType::Person || ! $setting->multiple || ! is_array($values[$setting->key] ?? null)) {
                continue;
            }

            $ids = array_values(array_filter(array_map(strval(...), array_filter($values[$setting->key], is_scalar(...))), fn (string $id): bool => $id !== ''));
            $existing = DB::table('users')->whereIn('id', array_map(intval(...), $ids))->pluck('id')->map(strval(...))->all();
            $kept = array_values(array_filter($ids, fn (string $id): bool => in_array($id, $existing, true)));

            $values[$setting->key] = $kept;
            $removed[$setting->key] = count($ids) - count($kept);
        }

        return $removed;
    }

    /**
     * Every time zone by its name, each labelled as a person reads it: the
     * name, its abbreviation where it has a word for one, and its offset
     * now, such as "Africa/Lagos (WAT, UTC+1)".
     *
     * @return array<string, string>
     */
    private static function timezones(): array
    {
        $now = new DateTimeImmutable('now');
        $zones = [];

        foreach (DateTimeZone::listIdentifiers() as $name) {
            $here = $now->setTimezone(new DateTimeZone($name));
            $seconds = $here->getOffset();
            $offset = 'UTC'.($seconds < 0 ? '−' : '+').intdiv(abs($seconds), 3600).(abs($seconds) % 3600 === 0 ? '' : sprintf(':%02d', intdiv(abs($seconds) % 3600, 60)));
            $abbreviation = $here->format('T');
            $zones[$name] = preg_match('/^[A-Z]{2,5}$/', $abbreviation) === 1 ? "{$name} ({$abbreviation}, {$offset})" : "{$name} ({$offset})";
        }

        return $zones;
    }

    /**
     * One setting as the settings form draws it, for another form built of
     * settings, such as a plugin card's fields.
     *
     * @return array<string, mixed>
     *
     * @since 1.5.0
     */
    public function fieldOf(Setting $setting): array
    {
        return $this->field($setting);
    }

    /**
     * @return array<string, mixed>
     */
    private function field(Setting $setting, ?string $group = null): array
    {
        $options = match ($setting->type) {
            SettingType::Timezone => self::timezones(),
            SettingType::Term => $this->terms((string) $setting->taxonomy),
            SettingType::ContentType => $this->publicTypes(),
            default => $setting->options,
        };

        return [
            'key' => $setting->key,
            'type' => $setting->type->value,
            'label' => $setting->label,
            'description' => $setting->description,
            'options' => $options,
            'min' => $setting->min,
            'max' => $setting->max,
            'maxLength' => $setting->maxLength,
            'required' => $setting->required,
            'example' => $setting->example,
            'unit' => $setting->unit,
            'visibleWhen' => $setting->visibleWhen,
            'enabledWhen' => $setting->enabledWhen,
            'section' => $setting->section,
            // Its switches, given by the plugin each time the page opens.
            ...($setting->type === SettingType::Switches ? ['choices' => $group === null ? [] : app(PluginSettingChoices::class)->for($group, $setting->key)] : []),
            // A repeater's items: its fields, one item's worth, and the field titling a collapsed item.
            ...($setting->type === SettingType::Repeater ? [
                'fields' => array_map($this->field(...), $setting->fields),
                'itemTitle' => $setting->itemTitle,
            ] : []),
            ...(in_array($setting->type, [SettingType::Term, SettingType::ContentType, SettingType::Person], true) ? ['multiple' => $setting->multiple] : []),
            // A secret the page generates: its key's length, and where the request goes (issue 868).
            ...($setting->generates !== null && $group !== null ? ['generate' => [
                'length' => $setting->generates,
                'url' => route('settings.secrets.generate', ['group' => $group, 'key' => $setting->key]),
            ]] : []),
        ];
    }

    /**
     * A term setting's choices: the taxonomy's terms, slug => name, by name.
     * A taxonomy can be large, so at most the first 500.
     *
     * @return array<string, string>
     */
    private function terms(string $taxonomy): array
    {
        /** @var array<string, string> */
        return DB::table('terms')->where('taxonomy', $taxonomy)
            ->orderBy('name')->orderBy('id')->limit(self::MOST_TERMS)
            ->pluck('name', 'slug')->map(strval(...))->all();
    }

    /**
     * A type setting's choices: the content types with public addresses,
     * key => plural name, in the registry's order.
     *
     * @return array<string, string>
     */
    private function publicTypes(): array
    {
        $types = [];

        foreach ($this->types->all() as $type) {
            if ($type->public) {
                $types[$type->key] = $type->plural;
            }
        }

        return $types;
    }
}
