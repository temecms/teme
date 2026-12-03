<?php

declare(strict_types=1);

use App\Domain\Plugins\Models\PluginRecord;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

it('marks every plugin that inserts markup, enabled or not, for the update\'s one snapshot, and asks the release for it', function (): void {
    $migration = require database_path('migrations/2027_12_11_110000_create_plugin_websites_table.php');
    $migration->down();

    PluginRecord::factory()->create(['code' => 'ads', 'version' => '2.3.0', 'consent' => ['capabilities' => ['pages.insert']]]);
    PluginRecord::factory()->create(['code' => 'cards', 'consent' => ['capabilities' => ['content.insert', 'http']]]);
    PluginRecord::factory()->create(['code' => 'quiet', 'consent' => ['capabilities' => ['http']]]);
    PluginRecord::factory()->create(['code' => 'off', 'state' => PluginRecord::DISABLED, 'disabled_reason' => PluginRecord::BY_USER, 'consent' => ['capabilities' => ['pages.insert']]]);

    $migration->up();

    expect(DB::table('plugins')->orderBy('code')->pluck('websites_snapshot_pending', 'code')->all())->toBe(['ads' => true, 'cards' => true, 'off' => true, 'quiet' => false])
        ->and(DB::table('release_rebuilds')->where('rebuild', 'plugin-websites')->whereNull('queued_at')->exists())->toBeTrue()
        ->and(DB::table('plugin_websites')->count())->toBe(0);
});

it('asks the release for nothing on a site with no plugin', function (): void {
    $migration = require database_path('migrations/2027_12_11_110000_create_plugin_websites_table.php');
    $migration->down();
    $migration->up();

    expect(DB::table('release_rebuilds')->where('rebuild', 'plugin-websites')->exists())->toBeFalse();
});
