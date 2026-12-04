<?php

declare(strict_types=1);

use App\Domain\Feeds\FeedsSection;
use App\Domain\Seo\WholeSite;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
});

/**
 * Stores a group's overrides by hand, as a site saved them before the move.
 *
 * @param  array<string, mixed>  $overrides
 */
function feedsMoveStore(string $group, array $overrides, int $version = 2): void
{
    DB::table('settings')->updateOrInsert(['group_key' => $group], ['overrides' => json_encode($overrides), 'version' => $version, 'updated_at' => now()]);
}

function feedsMoveRun(bool $down = false): void
{
    $migration = require database_path('migrations/2027_12_04_100000_move_feed_settings_to_reading.php');

    $down ? $migration->down() : $migration->up();
}

/**
 * @return array<string, mixed>
 */
function feedsMoveOverrides(string $group): array
{
    return json_decode((string) DB::table('settings')->where('group_key', $group)->value('overrides'), true) ?? [];
}

it('moves a site\'s saved feed values from seo to reading, keeping their values, and leaves the rest of seo as it was', function (): void {
    feedsMoveStore('seo', ['feed_items' => 25, 'feed_content' => 'excerpt', WholeSite::DISCOURAGE => true]);

    feedsMoveRun();

    expect(feedsMoveOverrides('seo'))->toEqual([WholeSite::DISCOURAGE => true])
        ->and(feedsMoveOverrides('reading'))->toEqual(['feed_items' => 25, 'feed_content' => 'excerpt'])
        ->and((int) DB::table('settings')->where('group_key', 'seo')->value('version'))->toBe(3)
        ->and((int) DB::table('settings')->where('group_key', 'reading')->value('version'))->toBe(1);
});

it('keeps the listing settings a site already saved on reading when the feed values come over', function (): void {
    feedsMoveStore('reading', ['posts_per_page' => 5]);
    feedsMoveStore('seo', ['feed_items' => 25]);

    feedsMoveRun();

    expect(feedsMoveOverrides('reading'))->toEqual(['posts_per_page' => 5, 'feed_items' => 25]);
});

it('records each move as the system\'s change, on both groups', function (): void {
    feedsMoveStore('seo', ['feed_content' => 'excerpt']);

    feedsMoveRun();

    $from = DB::table('settings_changes')->where('group_key', 'seo')->sole();
    $to = DB::table('settings_changes')->where('group_key', 'reading')->sole();

    expect($from->origin)->toBe('system')
        ->and(json_decode((string) $from->before, true))->toEqual(['feed_content' => 'excerpt'])
        ->and(json_decode((string) $from->after, true))->toEqual(['feed_content' => null])
        ->and($to->origin)->toBe('system')
        ->and(json_decode((string) $to->after, true))->toEqual(['feed_content' => 'excerpt']);
});

it('changes nothing for a site that never saved a feed value', function (): void {
    feedsMoveStore('seo', [WholeSite::DISCOURAGE => true]);

    feedsMoveRun();

    expect(feedsMoveOverrides('seo'))->toEqual([WholeSite::DISCOURAGE => true])
        ->and(DB::table('settings')->where('group_key', 'reading')->exists())->toBeFalse()
        ->and(DB::table('settings_changes')->count())->toBe(0);
});

it('moves the values back to seo when reversed', function (): void {
    feedsMoveStore('seo', ['feed_items' => 25]);
    feedsMoveRun();

    feedsMoveRun(down: true);

    expect(feedsMoveOverrides('seo'))->toEqual(['feed_items' => 25])
        ->and(feedsMoveOverrides('reading'))->toEqual([]);
});

it('moves a draft value with the live ones, and leaves the rest of each draft alone', function (): void {
    DB::table('settings')->updateOrInsert(['group_key' => 'seo'], [
        'overrides' => json_encode([WholeSite::DISCOURAGE => true]),
        'draft_values' => json_encode(['feed_content' => 'excerpt', WholeSite::DISCOURAGE => false]),
        'version' => 2,
        'updated_at' => now(),
    ]);

    feedsMoveRun();

    $seoDraft = json_decode((string) DB::table('settings')->where('group_key', 'seo')->value('draft_values'), true);
    $readingDraft = json_decode((string) DB::table('settings')->where('group_key', 'reading')->value('draft_values'), true);

    expect($seoDraft)->toEqual([WholeSite::DISCOURAGE => false])
        ->and($readingDraft)->toEqual(['feed_content' => 'excerpt']);
});

it('does nothing the second time it runs', function (): void {
    feedsMoveStore('seo', ['feed_items' => 25, WholeSite::DISCOURAGE => true]);
    feedsMoveRun();
    $before = [
        'seo' => (int) DB::table('settings')->where('group_key', 'seo')->value('version'),
        'reading' => (int) DB::table('settings')->where('group_key', 'reading')->value('version'),
        'changes' => DB::table('settings_changes')->count(),
    ];

    feedsMoveRun();

    expect(feedsMoveOverrides('reading'))->toEqual(['feed_items' => 25])
        ->and(feedsMoveOverrides('seo'))->toEqual([WholeSite::DISCOURAGE => true])
        ->and((int) DB::table('settings')->where('group_key', 'seo')->value('version'))->toBe($before['seo'])
        ->and((int) DB::table('settings')->where('group_key', 'reading')->value('version'))->toBe($before['reading'])
        ->and(DB::table('settings_changes')->count())->toBe($before['changes']);
});

it('reads the moved values through FeedsSection, so a feed holds the number the site saved', function (): void {
    feedsMoveStore('seo', ['feed_items' => 25, 'feed_content' => 'excerpt']);

    expect(FeedsSection::items())->toBe(10);

    feedsMoveRun();

    expect(FeedsSection::items())->toBe(25)
        ->and(FeedsSection::fullText())->toBeFalse();
});
