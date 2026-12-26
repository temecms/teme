<?php

/**
 * What a plugin brought to the site, read from Teme's own records, and what
 * still depends on it: the list an uninstall shows before it removes
 * anything, and the refusals that stop it while content or another plugin
 * relies on the plugin.
 *
 * @package Teme
 * @since   1.22.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Plugins\Uninstall;

use App\Domain\Cards\Plugin\PluginCardNode;
use App\Domain\Fields\Stored\FieldValues;
use App\Domain\Fields\Stored\StoredFields;
use App\Domain\Plugins\Dependencies;
use App\Domain\Plugins\Doors\PluginSecurityLines;
use App\Domain\Plugins\Models\PluginRecord;
use App\Domain\Plugins\Seo\PluginItemValues;
use App\Domain\Plugins\Tables\PluginMigrations;
use App\Domain\Security\Gates\Models\GateRuleRecord;
use App\Domain\Settings\Models\SettingsGroupRecord;
use App\Domain\Site\Insertions\Scripts\PluginScript;
use App\Domain\Site\Insertions\Websites\PluginWebsite;
use App\Domain\Types\ContentTypeRegistry;
use App\Domain\Types\TypeOwners;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * @phpstan-type Brought array{tables: list<string>, settings: bool, secrets: int, scripts: int, websites: int, values: int, gateRules: bool, securityNotes: int, types: list<string>, taxonomies: list<string>, fields: list<string>}
 */
final readonly class PluginInventory
{
    public function __construct(
        private PluginMigrations $migrations,
        private Dependencies $dependencies,
    ) {}

    /**
     * Everything the plugin brought that an uninstall takes out: its tables
     * that still exist, its saved settings and how many secrets they keep,
     * its scripts and allowed websites, how many items hold its own values,
     * whether it published gate rules, its security log notes, and the
     * content types, taxonomies and fields it owns (kept for the site).
     *
     * @return Brought
     *
     * @since 1.22.0
     */
    public function of(PluginRecord $record): array
    {
        $saved = SettingsGroupRecord::query()->find('plugin.'.$record->code);
        $owned = TypeOwners::ownedBy($record->name);

        return [
            'tables' => $this->migrations->existingOwnedTables($record->migrations),
            'settings' => $saved !== null,
            'secrets' => count($saved->secrets ?? []),
            'scripts' => PluginScript::query()->where('plugin_code', $record->code)->count(),
            'websites' => PluginWebsite::query()->where('plugin_code', $record->code)->count(),
            'values' => PluginItemValues::itemCount($record->code),
            'gateRules' => GateRuleRecord::query()->whereKey($record->id)->exists(),
            'securityNotes' => self::notes($record->code)->count(),
            'types' => $owned['types'],
            'taxonomies' => $owned['taxonomies'],
            'fields' => $owned['fields'],
        ];
    }

    /**
     * What still depends on the plugin, each in one plain sentence naming
     * it: its cards placed in any document, an item of a type it owns, a
     * field it owns that items hold values for (the trash included in each),
     * and an enabled plugin that requires it. Empty when nothing does.
     *
     * @return list<string>
     *
     * @since 1.22.0
     */
    public function blockers(PluginRecord $record): array
    {
        return array_map(fn (array $dependent): string => $dependent['text'], $this->dependents($record));
    }

    /**
     * The same dependents as blockers(), each with where in the admin its
     * user can go to deal with it: the first item that holds a card, the
     * type's or the plugin's own screen. Empty when nothing depends on it.
     *
     * @return list<array{text: string, route: string, params: array<string, string>}>
     *
     * @since 1.23.0
     */
    public function dependents(PluginRecord $record): array
    {
        $found = [];

        foreach ($this->enabledDependents($record->name) as $name) {
            $found[] = ['text' => __(':plugin requires it and is enabled. Disable that plugin first.', ['plugin' => $name]), 'route' => 'plugins.index', 'params' => []];
        }

        $cards = $this->cardItems($record->code);

        if ($cards['ids'] !== []) {
            $count = count($cards['ids']);
            $gone = DB::table('contents')->whereIn('id', $cards['ids'])->whereNotNull('deleted_at')->pluck('type', 'id');
            $trashed = $gone->count();
            // An item in the trash has no editor to open: the first that isn't, else the trash itself (issue 1601).
            $open = array_values(array_filter($cards['ids'], fn (string $id): bool => ! $gone->has($id)))[0] ?? null;
            $types = app(ContentTypeRegistry::class);
            $type = $open === null ? (string) $gone->first() : '';
            $text = trans_choice('{1} Its cards are placed in 1 item or region. Remove them first.|[2,*] Its cards are placed in :count items or regions. Remove them first.', $count, ['count' => $count]);
            $found[] = [
                'text' => $trashed > 0 ? $text.' '.trans_choice('{1} 1 is in the trash.|[2,*] :count are in the trash.', $trashed, ['count' => $trashed]) : $text,
                'route' => $open === null && $types->has($type) ? 'content.index' : 'content.edit',
                'params' => $open === null && $types->has($type) ? ['type' => $types->get($type)->segment, 'tab' => 'trash'] : ['content' => $open ?? (string) $cards['ids'][0]],
            ];
        }

        $owned = TypeOwners::ownedBy($record->name);

        foreach ($owned['types'] as $type) {
            $items = DB::table('contents')->where('type', $type)->count();

            if ($items > 0) {
                $found[] = ['text' => __('The type :type has :count items, the trash included. Delete them first.', ['type' => $type, 'count' => $items]), 'route' => 'types.fields.index', 'params' => ['key' => $type]];
            }
        }

        foreach ($this->heldFields($owned['fields']) as $field => $items) {
            $found[] = ['text' => __('Its field :field holds values in :count items, the trash included.', ['field' => $field, 'count' => $items]), 'route' => 'types.fields.index', 'params' => ['key' => explode('.', $field)[0]]];
        }

        return $found;
    }

    /**
     * Deletes the plugin's security log notes; returns how many.
     *
     * @since 1.22.0
     */
    public static function forgetNotes(string $code): int
    {
        return self::notes($code)->delete();
    }

    /**
     * @return list<string>
     */
    private function enabledDependents(string $name): array
    {
        return $this->dependencies->enabledDependents($name);
    }

    /**
     * How many items hold a card of the plugin in their working or
     * published document, or in an unsaved draft, the trash included. Older
     * revisions don't count: only what the item shows or would show now.
     * Returns their ids.
     *
     * @return array{ids: list<string>}
     */
    private function cardItems(string $code): array
    {
        $path = '$.** ? (@.type == "'.(new PluginCardNode)->name().'" && @.attrs.card starts with $prefix)';
        $vars = json_encode(['prefix' => $code.':'], JSON_THROW_ON_ERROR);
        $has = 'jsonb_path_exists(r.document, ?::jsonpath, ?::jsonb)';

        $ids = DB::table('contents as c')
            ->join('content_revisions as r', fn ($join) => $join->on('r.id', '=', 'c.working_revision_id')->orOn('r.id', '=', 'c.published_revision_id'))
            ->whereRaw($has, [$path, $vars])
            ->pluck('c.id');

        $drafts = DB::table('content_autosaves as r')->whereRaw($has, [$path, $vars])->pluck('r.content_id');

        return ['ids' => $ids->merge($drafts)->unique()->map(fn ($id): string => (string) $id)->values()->all()];
    }

    /**
     * The owned fields that items hold values for, by "type.handle", with
     * how many items.
     *
     * @param  list<string>  $keys
     *
     * @return array<string, int>
     */
    private function heldFields(array $keys): array
    {
        if ($keys === []) {
            return [];
        }

        $held = [];

        foreach (DB::table(StoredFields::TABLE)->whereIn('key', $keys)->get(['key', 'content_type', 'handle']) as $field) {
            $count = FieldValues::counts((string) $field->content_type, [(string) $field->key])[(string) $field->key] ?? 0;

            if ($count > 0) {
                $held[$field->content_type.'.'.$field->handle] = $count;
            }
        }

        return $held;
    }

    private static function notes(string $code): Builder
    {
        return DB::table('security_events')->where('type', PluginSecurityLines::TYPE)->whereRaw("context->>'plugin' = ?", [$code]);
    }
}
