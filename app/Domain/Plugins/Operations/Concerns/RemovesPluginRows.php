<?php

/**
 * What removing a plugin's data takes out, shared by the Operations that do
 * it: its recorded tables, its saved settings group and secrets, its
 * scripts' approvals and allowed websites, its permissions, and on request
 * its own values on items. The caller holds the plugin's row locked, checks
 * it may be touched and logs what it removed.
 *
 * @package Teme
 * @since   1.22.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Plugins\Operations\Concerns;

use App\Domain\Contents\Models\Content;
use App\Domain\Contents\SearchText;
use App\Domain\Plugins\Area\PluginPermissions;
use App\Domain\Plugins\Downloads\DownloadFolders;
use App\Domain\Plugins\Models\PluginRecord;
use App\Domain\Plugins\Seo\PluginItemValues;
use App\Domain\Plugins\Seo\SeoDeclarations;
use App\Domain\Plugins\Tables\PluginMigrations;
use App\Domain\Settings\Models\SettingsGroupRecord;
use App\Domain\Settings\SettingsRepository;
use App\Domain\Site\Insertions\Scripts\ApprovedScripts;
use App\Domain\Site\Insertions\Scripts\PluginScript;
use App\Domain\Site\Insertions\Websites\PluginWebsite;
use App\Domain\Site\Insertions\Websites\PluginWebsites;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * @property PluginMigrations $migrations
 */
trait RemovesPluginRows
{
    /**
     * Drops the plugin's tables that still exist, forgets them on its row,
     * and removes its settings and secrets, script approvals, websites and
     * permissions, and its own values on items when asked. Cache and
     * downloads are cleared after commit.
     *
     * @return array{tables: list<string>, settings: bool, secrets: int, items: int}
     */
    protected function removeRows(PluginRecord $record, bool $deleteValues): array
    {
        // Only tables that still exist: a recorded name that is gone never blocks removal (T3).
        $tables = $this->migrations->existingOwnedTables($record->migrations);
        $prefix = str_replace('-', '_', $record->code).'_';

        foreach ($tables as $table) {
            if (! str_starts_with($table, $prefix)) {
                throw ValidationException::withMessages([
                    'plugin' => ["The table {$table} doesn’t start with its prefix \"{$prefix}\"."],
                ]);
            }
        }

        if ($tables !== []) {
            $grammar = DB::connection()->getQueryGrammar();
            $quoted = array_map(fn (string $table): string => $grammar->wrapTable($table), $tables);
            DB::statement('DROP TABLE '.implode(', ', $quoted));
        }

        $record->fill(['migrations' => []])->save();

        // The plugin's downloads go with its data, after commit (DownloadFolders).
        $downloads = $record->code;
        DB::afterCommit(fn () => DownloadFolders::remove($downloads));

        // Its saved settings and its secrets are one row, `plugin.{code}`; no other group is touched.
        $group = 'plugin.'.$record->code;
        $saved = SettingsGroupRecord::query()->find($group);
        $secrets = count($saved->secrets ?? []);
        SettingsGroupRecord::query()->where('group_key', $group)->delete();
        DB::afterCommit(function () use ($group): void {
            Cache::memo()->forget(SettingsRepository::cacheKey($group));
            Cache::memo()->forget(SettingsRepository::cacheKey($group, translations: true));
        });

        // Its scripts' approvals go with its data (docs/plans/plugin-sockets-2.md, B4).
        PluginScript::query()->where('plugin_code', $record->code)->delete();
        // And the websites allowed for its markup (issue 872).
        PluginWebsite::query()->where('plugin_code', $record->code)->delete();
        DB::afterCommit(PluginWebsites::forget(...));

        // So do its permissions, and who held them (docs/plans/plugin-sockets-2.md, A1).
        PluginPermissions::remove($record->code);

        $items = $deleteValues ? $this->deleteOwnValues($record->code) : 0;

        return ['tables' => $tables, 'settings' => $saved !== null, 'secrets' => $secrets, 'items' => $items];
    }

    /**
     * Run by BaseOperation after commit: the plugin's script approvals left
     * with its rows, so none is still read from the cache (docs/plans/plugin-sockets-2.md, B4).
     */
    protected function invalidateCache(mixed $result): void
    {
        ApprovedScripts::forget();
        parent::invalidateCache($result);
    }

    /**
     * Takes the plugin's own values out of every item, every version and
     * every unsaved work, and brings each published item's search words into
     * line. Returns how many items held them.
     */
    private function deleteOwnValues(string $code): int
    {
        $key = SeoDeclarations::fieldsKey($code);
        $ids = PluginItemValues::itemIds($code);

        foreach (PluginItemValues::TABLES as $table) {
            DB::update("UPDATE {$table} SET fields = fields - ? WHERE jsonb_exists(fields, ?)", [$key, $key]);
        }

        foreach (array_chunk($ids, 500) as $chunk) {
            Content::withTrashed()->whereKey($chunk)->lockForUpdate()->get()->each(SearchText::sync(...));
        }

        return count($ids);
    }
}
