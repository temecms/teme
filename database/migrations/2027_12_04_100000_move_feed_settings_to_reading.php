<?php

/**
 * Migration: moves the feed settings from the seo group to reading.
 *
 * @package Teme
 * @since   0.7.0-alpha.2
 * @license MIT
 */

declare(strict_types=1);

use App\Domain\Settings\SettingsRepository;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/*
 * The feed settings (how many items, the full text or the excerpt) move from
 * Settings › Search and social to Settings › Reading (issue 444). A value a
 * site saved keeps its value; a key it never saved stays unsaved. Live and
 * draft values move alike. Recorded as the system's change, for both groups.
 */
return new class extends Migration
{
    /** @var list<string> */
    private const array KEYS = ['feed_items', 'feed_content'];

    public function up(): void
    {
        $this->move('seo', 'reading');
    }

    public function down(): void
    {
        $this->move('reading', 'seo');
    }

    private function move(string $from, string $to): void
    {
        $source = DB::table('settings')->where('group_key', $from)->lockForUpdate()->first(['overrides', 'draft_values']);

        if ($source === null) {
            return;
        }

        $held = (array) json_decode((string) $source->overrides, true);
        $movingLive = array_intersect_key($held, array_flip(self::KEYS));
        $draft = $source->draft_values === null ? null : (array) json_decode((string) $source->draft_values, true);
        $movingDraft = is_array($draft) ? array_intersect_key($draft, array_flip(self::KEYS)) : [];

        if ($movingLive === [] && $movingDraft === []) {
            return;
        }

        $target = DB::table('settings')->where('group_key', $to)->lockForUpdate()->first(['overrides', 'draft_values']);
        $targetLive = $target === null ? [] : (array) json_decode((string) $target->overrides, true);
        $targetDraft = $target === null || $target->draft_values === null ? [] : (array) json_decode((string) $target->draft_values, true);

        $sourceUpdate = ['updated_at' => now()];
        $targetUpdate = ['updated_at' => now()];

        if ($movingLive !== []) {
            $sourceUpdate['overrides'] = self::encode(array_diff_key($held, $movingLive));
            $sourceUpdate['version'] = DB::raw('version + 1');
            $targetUpdate['overrides'] = self::encode(array_merge($targetLive, $movingLive));
        }

        if ($movingDraft !== []) {
            $sourceUpdate['draft_values'] = self::encode(array_diff_key($draft, $movingDraft));
            $targetUpdate['draft_values'] = self::encode(array_merge($targetDraft, $movingDraft));
        }

        DB::table('settings')->where('group_key', $from)->update($sourceUpdate);

        if ($target === null) {
            DB::table('settings')->insert([
                'group_key' => $to,
                'overrides' => $targetUpdate['overrides'] ?? '{}',
                'draft_values' => $targetUpdate['draft_values'] ?? null,
                'version' => $movingLive === [] ? 0 : 1,
                'updated_at' => now(),
            ]);
        } else {
            if ($movingLive !== []) {
                $targetUpdate['version'] = DB::raw('version + 1');
            }

            DB::table('settings')->where('group_key', $to)->update($targetUpdate);
        }

        if ($movingLive !== []) {
            $this->record($from, $movingLive, array_fill_keys(array_keys($movingLive), null));
            $this->record($to, array_fill_keys(array_keys($movingLive), null), $movingLive);
        }

        Cache::memo()->forget(SettingsRepository::cacheKey($from));
        Cache::memo()->forget(SettingsRepository::cacheKey($to));
    }

    /**
     * A settings column's JSON: an object, even when empty (the column holds objects only).
     *
     * @param  array<string, mixed>  $values
     */
    private static function encode(array $values): string
    {
        return $values === [] ? '{}' : (string) json_encode($values);
    }

    /**
     * @param  array<string, mixed>  $before
     * @param  array<string, mixed>  $after
     */
    private function record(string $group, array $before, array $after): void
    {
        DB::table('settings_changes')->insert([
            'id' => strtolower((string) Str::ulid()),
            'group_key' => $group,
            'changed_keys' => json_encode(array_keys($after)),
            'before' => json_encode($before),
            'after' => json_encode($after),
            'actor_id' => null,
            'origin' => 'system',
            'created_at' => now(),
        ]);
    }
};
