<?php

/**
 * Saves changes on Settings › Design as a draft, which no reader sees until
 * PublishDesign. The draft holds only the keys changed, each stored as
 * publishing would store it; a value put back to the live one leaves the
 * draft. A slot's menu must exist, and an accent must pass contrast against
 * the light background of the theme that would be active (I-457).
 *
 * @package Teme
 * @since   0.7.0-alpha.2
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Design\Operations;

use App\Domain\Design\Contrast;
use App\Domain\Design\Operations\Concerns\ManagesDesign;
use App\Domain\Design\Operations\Input\SaveDesignDraftInput;
use App\Domain\Design\ThemeWords;
use App\Domain\Languages\SiteLanguages;
use App\Domain\Menus\CarriedMenus;
use App\Domain\Menus\Models\Navigation;
use App\Domain\Menus\ThemeSlotSettings;
use App\Domain\Settings\DraftedWords;
use App\Domain\Settings\Models\SettingsGroupRecord;
use App\Domain\Settings\SettingRules;
use App\Domain\Settings\SettingsCheck;
use App\Domain\Settings\SettingsRegistry;
use App\Domain\Support\Operations\BaseOperation;
use App\Domain\Themes\ManifestValidator;
use App\Domain\Themes\ThemeRegistry;
use Illuminate\Contracts\Container\Container;
use Illuminate\Validation\ValidationException;
use LogicException;
use Teme\Contracts\Operations\OperationInput;
use Teme\Contracts\Settings\Setting;
use Teme\Contracts\Settings\SettingType;

final class SaveDesignDraft extends BaseOperation
{
    use ManagesDesign;

    public function __construct(
        private readonly SettingsRegistry $registry,
        private readonly ThemeRegistry $themes,
        private readonly Container $container,
        private readonly CarriedMenus $menus,
    ) {}

    protected function authorize(OperationInput $input): void
    {
        /** @var SaveDesignDraftInput $input */
        $this->authorizeDesign($input);
    }

    protected function validate(OperationInput $input): void
    {
        /** @var SaveDesignDraftInput $input */
        $problems = [];

        foreach ($input->groups as $group => $values) {
            $definition = $this->isDesignGroup((string) $group) ? $this->registry->find((string) $group) : null;

            if ($definition === null || ! is_array($values)) {
                $problems["groups.{$group}"] = [__('These settings aren\'t part of the design.')];

                continue;
            }

            foreach (array_keys($values) as $key) {
                $words = DraftedWords::split((string) $key);

                // A theme's own words in one of the site's other languages, `footer_note@fr` (issue 1940).
                if ($words !== null) {
                    if (! in_array($words[0], $this->container->make(ThemeWords::class)->keys((string) $group), true) || ! in_array($words[1], $this->container->make(SiteLanguages::class)->others(), true)) {
                        $problems["groups.{$group}.{$key}"] = [__('This setting has no words in that language.')];
                    }

                    continue;
                }

                $setting = $definition->setting((string) $key);

                if ($setting === null || $setting->type === SettingType::Secret) {
                    $problems["groups.{$group}.{$key}"] = [__('This setting does not exist.')];

                    continue;
                }

                // An emptied repeater arrives as '' or null.
                if ($setting->type === SettingType::Repeater && ($values[$key] === '' || $values[$key] === null)) {
                    $values[$key] = [];
                }
            }

            $validator = $this->valuesValidator($definition, $values);

            foreach ($validator->errors()->messages() as $key => $messages) {
                $problems["groups.{$group}.{$key}"] = $messages;
            }

            // A group's own checks, as UpdateSettings asks them, such as the logo's picture type.
            foreach ($this->container->tagged(SettingsCheck::TAG) as $check) {
                if ($check instanceof SettingsCheck && $check->group() === $group) {
                    foreach ($check->problems($values) as $field => $message) {
                        $problems['groups.'.$group.'.'.preg_replace('/^values\./', '', $field)] ??= [$message];
                    }
                }
            }
        }

        if ($problems !== []) {
            throw ValidationException::withMessages($problems);
        }
    }

    /**
     * @return array<string, array<string, mixed>> each group saved => its draft after the save, [] when nothing is pending
     */
    protected function perform(OperationInput $input): array
    {
        /** @var SaveDesignDraftInput $input */
        $records = [];
        $values = [];
        $groups = $this->withCarriedMenus($input->groups);

        foreach ($groups as $group => $changes) {
            $group = (string) $group;
            SettingsGroupRecord::query()->insertOrIgnore(['group_key' => $group, 'overrides' => '{}', 'version' => 0]);
            $records[$group] = SettingsGroupRecord::query()->lockForUpdate()->findOrFail($group);

            foreach ((array) $changes as $key => $raw) {
                $values[$group][(string) $key] = SettingRules::normalise($this->setting($group, (string) $key), $raw);
            }
        }

        $this->checkMenus($values);
        $this->checkAccent($values, $records);

        $drafts = [];

        foreach ($values as $group => $changes) {
            $record = $records[$group];
            $draft = $record->draft_values ?? [];

            foreach ($changes as $key => $value) {
                $words = DraftedWords::split($key);
                $live = $words === null ? $this->live($record, $this->setting($group, $key)) : ($record->translations[$words[1]][$words[0]] ?? '');

                if ($value === $live) {
                    unset($draft[$key]);
                } else {
                    $draft[$key] = $value;
                }
            }

            $drafts[$group] = $draft;

            if ($draft === []) {
                $this->clearDraft($record);

                continue;
            }

            $record->draft_values = $draft;
            $record->draft_updated_by = (int) $input->actorId;
            $record->draft_updated_at = now();
            // The live columns describe the live values: `updated_at` among
            // them, and `version`, which the generic form's stale check reads.
            $record->timestamps = false;
            $record->save();
        }

        return $drafts;
    }

    /**
     * A save that starts a switch to another theme brings the live theme's
     * menus along, so a preview shows them too (CarriedMenus). Only when it
     * starts: a place emptied during the preview is not filled again. What
     * the save itself says of a place always wins.
     *
     * @param  array<string, mixed>  $groups
     *
     * @return array<string, mixed>
     */
    private function withCarriedMenus(array $groups): array
    {
        $code = $groups[self::DESIGN_GROUP]['theme'] ?? null;
        $theme = is_string($code) ? $this->themes->find($code) : null;

        if ($theme === null || ! $theme->usable() || $this->registry->find(ThemeSlotSettings::groupKey($theme->code)) === null) {
            return $groups;
        }

        $record = SettingsGroupRecord::query()->lockForUpdate()->find(self::DESIGN_GROUP);
        $live = $record?->overrides['theme'] ?? $this->setting(self::DESIGN_GROUP, 'theme')->default;

        if (! is_string($live) || ($record?->draft_values['theme'] ?? null) === $theme->code) {
            return $groups;
        }

        $menus = $this->menus->toDraft($live, $theme);

        if ($menus !== []) {
            $own = ThemeSlotSettings::groupKey($theme->code);
            $groups[$own] = [...$menus, ...(array) ($groups[$own] ?? [])];
        }

        return $groups;
    }

    /**
     * A slot's menu, or a theme menu setting, must be none or a menu that
     * exists; locked, so one being deleted now can't be drafted as it goes.
     * Both are stored as text, so their type rule alone takes any string.
     *
     * @param  array<string, array<string, mixed>>  $values
     */
    private function checkMenus(array $values): void
    {
        $problems = [];
        $menuKeys = $this->menuSettingKeys(array_keys($values));

        foreach ($values as $group => $changes) {
            foreach ($changes as $key => $value) {
                $isMenu = str_starts_with($key, ThemeSlotSettings::SETTING_PREFIX)
                    || in_array($key, $menuKeys[$group] ?? [], true);

                if ($isMenu && $value !== '' && Navigation::query()->lockForUpdate()->find($value) === null) {
                    $problems["groups.{$group}.{$key}"] = __('There is no such menu.');
                }
            }
        }

        if ($problems !== []) {
            throw ValidationException::withMessages($problems);
        }
    }

    /**
     * Each theme group's keys whose manifest type is menu.
     *
     * @param  list<array-key>  $groups
     *
     * @return array<string, list<string>>
     */
    private function menuSettingKeys(array $groups): array
    {
        $keys = [];

        foreach ($groups as $group) {
            $group = (string) $group;

            if (! str_starts_with($group, ThemeSlotSettings::GROUP_PREFIX)) {
                continue;
            }

            $theme = $this->themes->find(substr($group, strlen(ThemeSlotSettings::GROUP_PREFIX)));

            foreach ($theme?->manifest?->settings() ?? [] as $setting) {
                if (($setting['type'] ?? null) === 'menu' && is_string($setting['key'] ?? null)) {
                    $keys[$group][] = $setting['key'];
                }
            }
        }

        return $keys;
    }

    /**
     * When this save changes the brand or the theme, the brand that would
     * be live must pass contrast against the light background of the theme
     * that would be active, so a theme switch can't slip past a brand the
     * new theme fails; the dark scheme takes a lighter version of it (I-457).
     * Each is this save's, else the draft's, else the live one. So for the
     * theme's style, and for whether the theme uses the brand (issue 1517).
     *
     * @param  array<string, array<string, mixed>>  $values
     * @param  array<string, SettingsGroupRecord>  $records
     */
    private function checkAccent(array $values, array $records): void
    {
        $changes = $values[self::DESIGN_GROUP] ?? [];
        $record = $records[self::DESIGN_GROUP] ?? SettingsGroupRecord::query()->find(self::DESIGN_GROUP);

        // Nothing kept and nothing said: the site has no brand of its own.
        if ($record === null) {
            return;
        }

        $wouldBe = fn (string $key): string => (string) ($changes[$key] ?? $record->draft_values[$key] ?? $this->live($record, $this->setting(self::DESIGN_GROUP, $key)));
        $theme = $this->themes->find($wouldBe('theme'));
        $group = $theme === null ? '' : ThemeSlotSettings::groupKey($theme->code);
        $own = array_intersect_key($values[$group] ?? [], [ManifestValidator::STYLE_SETTING => true, 'use_brand_colour' => true]);
        $brand = $wouldBe('brand');

        if ($brand === '' || (! array_key_exists('brand', $changes) && ! array_key_exists('theme', $changes) && $own === [])) {
            return;
        }

        $problems = Contrast::accentProblems($brand, $this->accentBase($this->registry, $theme, $values[$group] ?? []));

        if ($problems !== []) {
            $field = match (true) {
                array_key_exists('brand', $changes) => self::DESIGN_GROUP.'.brand',
                array_key_exists('theme', $changes) => self::DESIGN_GROUP.'.theme',
                default => $group.'.'.array_key_first($own),
            };

            throw ValidationException::withMessages(["groups.{$field}" => implode(' ', $problems)]);
        }
    }

    private function setting(string $group, string $key): Setting
    {
        // validate() has checked both exist; words in another language are their setting's.
        return $this->registry->find($group)?->setting(DraftedWords::split($key)[0] ?? $key) ?? throw new LogicException("No setting [{$key}] in group [{$group}].");
    }

    /**
     * The value a setting has live: its stored override, else its default.
     */
    private function live(SettingsGroupRecord $record, Setting $setting): mixed
    {
        return array_key_exists($setting->key, $record->overrides) ? $record->overrides[$setting->key] : $setting->default;
    }
}
