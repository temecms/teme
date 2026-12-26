<?php

/**
 * Tests that uninstalling a plugin is refused while its cards are placed in a
 * region, and goes once they are taken out.
 *
 * @package Teme
 * @since   next
 * @license MIT
 */

declare(strict_types=1);

use App\Domain\Plugins\Models\PluginRecord;
use App\Domain\Plugins\Operations\DisablePlugin;
use App\Domain\Plugins\Operations\EnablePlugin;
use App\Domain\Plugins\Operations\Input\DisablePluginInput;
use App\Domain\Plugins\Operations\Input\EnablePluginInput;
use App\Domain\Plugins\Operations\Input\UninstallPluginInput;
use App\Domain\Plugins\Operations\UninstallPlugin;
use App\Domain\Plugins\PluginRegistry;
use App\Domain\Plugins\Uninstall\PluginInventory;
use App\Domain\Support\Security\Elevation;
use App\Domain\Support\Security\OperatorElevation;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\Fixtures\Plugins\PluginFixtures;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
    app()->instance(Elevation::class, new OperatorElevation);
});

afterEach(fn () => PluginFixtures::forget());

it('refuses while its cards are placed in a region, then goes once they are taken out', function (): void {
    config(['teme.theme_paths' => [base_path('tests/Fixtures/themes/open')]]);
    themeActivate('open');
    PluginFixtures::use('cardbox');
    $manifest = app(PluginRegistry::class)->find('tests/cardbox')?->manifest;
    app(EnablePlugin::class)->execute(new EnablePluginInput('tests/cardbox', $manifest?->version() ?? '1.0.0', $manifest?->capabilities() ?? [], $manifest?->hosts() ?? [], $manifest?->hooks() ?? [], null));
    $editor = User::factory()->create()->assignRole('editor');
    $region = regionCreate($editor, 'open', 'sidebar');
    regionSave($region, $editor, [['type' => 'plugin-card', 'attrs' => ['id' => (string) Str::ulid(), 'card' => 'cardbox:note', 'values' => ['body' => 'Hi']]]]);
    app(DisablePlugin::class)->execute(new DisablePluginInput('tests/cardbox', null));

    expect(fn () => app(UninstallPlugin::class)->execute(new UninstallPluginInput('tests/cardbox')))->toThrow(ValidationException::class, 'Its cards are placed in 1 item or region');

    regionSave($region, $editor, []);
    app(UninstallPlugin::class)->execute(new UninstallPluginInput('tests/cardbox'));

    expect(PluginRecord::query()->where('name', 'tests/cardbox')->exists())->toBeFalse();
});

it('leads to an item that can be opened, else to the trash (issue 1601)', function (): void {
    PluginFixtures::use('cardbox');
    $manifest = app(PluginRegistry::class)->find('tests/cardbox')?->manifest;
    app(EnablePlugin::class)->execute(new EnablePluginInput('tests/cardbox', $manifest?->version() ?? '1.0.0', $manifest?->capabilities() ?? [], $manifest?->hosts() ?? [], $manifest?->hooks() ?? [], null));
    $editor = User::factory()->create()->assignRole('editor');
    $card = json_encode(['type' => 'doc', 'content' => [['type' => 'plugin-card', 'attrs' => ['id' => (string) Str::ulid(), 'card' => 'cardbox:note', 'values' => []]]]], JSON_THROW_ON_ERROR);
    $items = [lifecycleDraft($editor, 'First'), lifecycleDraft($editor, 'Second')];
    DB::table('content_revisions')->whereIn('id', array_column(array_map(fn ($item): array => $item->refresh()->toArray(), $items), 'working_revision_id'))->update(['document' => $card]);
    $leads = fn (): array => array_values(array_filter(app(PluginInventory::class)->dependents(PluginRecord::query()->where('name', 'tests/cardbox')->sole()), fn (array $one): bool => str_contains($one['text'], 'cards')))[0];
    $first = $leads()['params']['content'];

    DB::table('contents')->where('id', $first)->update(['deleted_at' => now()]);
    expect($leads()['route'])->toBe('content.edit')->and($leads()['params']['content'])->not->toBe($first);

    DB::table('contents')->update(['deleted_at' => now()]);
    expect($leads())->toMatchArray(['route' => 'content.index', 'params' => ['type' => 'posts', 'tab' => 'trash']]);
});
