<?php

declare(strict_types=1);

use App\Domain\Plugins\Models\PluginRecord;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

it('lets each enabled plugin that inserts markup keep, for thirty days at its version, the websites its markup already loads from', function (): void {
    $migration = require database_path('migrations/2027_12_11_110000_create_plugin_websites_table.php');
    $migration->down();

    PluginRecord::factory()->create(['code' => 'ads', 'version' => '2.3.0', 'consent' => ['capabilities' => ['pages.insert']]]);
    PluginRecord::factory()->create(['code' => 'cards', 'consent' => ['capabilities' => ['content.insert', 'http']]]);
    PluginRecord::factory()->create(['code' => 'quiet', 'consent' => ['capabilities' => ['http']]]);
    PluginRecord::factory()->create(['code' => 'off', 'state' => PluginRecord::DISABLED, 'disabled_reason' => PluginRecord::BY_USER, 'consent' => ['capabilities' => ['pages.insert']]]);

    $migration->up();
    $kept = DB::table('plugins')->orderBy('code')->get(['code', 'websites_kept_until', 'websites_kept_version'])->keyBy('code');

    expect($kept['ads']->websites_kept_version)->toBe('2.3.0')
        ->and(abs(now()->addDays(30)->diffInMinutes((string) $kept['ads']->websites_kept_until)))->toBeLessThan(5.0)
        ->and($kept['cards']->websites_kept_until)->not->toBeNull()
        ->and($kept['quiet']->websites_kept_until)->toBeNull()
        ->and($kept['off']->websites_kept_until)->toBeNull()
        ->and(DB::table('plugin_websites')->count())->toBe(0);
});
