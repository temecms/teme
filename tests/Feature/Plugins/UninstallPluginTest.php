<?php

/**
 * Tests uninstalling a plugin from Teme's records: what it lists, what stops
 * it, that everything the plugin brought goes in one step, that only the
 * operator may do it, and the console command over it.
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
use App\Domain\Plugins\Queries\UninstallPreview;
use App\Domain\Plugins\Uninstall\PluginInventory;
use App\Domain\Security\Gates\GateRuleSets;
use App\Domain\Security\Gates\Models\GateRuleRecord;
use App\Domain\Settings\Models\SettingsGroupRecord;
use App\Domain\Site\Insertions\Scripts\PluginScript;
use App\Domain\Site\Insertions\Websites\PluginWebsite;
use App\Domain\Support\Security\Elevation;
use App\Domain\Support\Security\OperatorElevation;
use Database\Seeders\RoleSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Teme\Contracts\Security\GateRuleSet;
use Teme\Testing\InteractsWithTeme;
use Tests\Fixtures\Plugins\PluginFixtures;

uses(RefreshDatabase::class, InteractsWithTeme::class);

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
    app()->instance(Elevation::class, new OperatorElevation);

    $this->enable = function (string $name): string {
        $manifest = app(PluginRegistry::class)->find($name)?->manifest;

        return app(EnablePlugin::class)->execute(new EnablePluginInput($name, $manifest?->version() ?? '1.0.0', $manifest?->capabilities() ?? [], $manifest?->hosts() ?? [], $manifest?->hooks() ?? [], null));
    };
    $this->disable = fn (string $name): string => app(DisablePlugin::class)->execute(new DisablePluginInput($name, null));
    $this->uninstall = fn (string $name): array => app(UninstallPlugin::class)->execute(new UninstallPluginInput($name));

    // Everything the tables fixture can have brought besides its tables.
    $this->bring = function (): void {
        $code = (string) PluginRecord::query()->where('name', 'tests/tables')->value('code');

        SettingsGroupRecord::query()->create(['group_key' => 'plugin.'.$code, 'overrides' => ['mode' => 'fast'], 'secrets' => ['token' => 'sealed'], 'version' => 1, 'updated_at' => now()]);
        PluginScript::query()->create(['id' => (string) Str::ulid(), 'plugin_code' => $code, 'name' => 'Tag', 'hash' => hash('sha256', 'x'), 'script' => 'x', 'state' => 'approved', 'requested_at' => now()]);
        PluginWebsite::query()->create(['id' => (string) Str::ulid(), 'plugin_code' => $code, 'kind' => 'script', 'host' => 'ads.example.com', 'state' => 'allowed', 'source' => 'person', 'requested_at' => now()]);
        GateRuleRecord::query()->create(['plugin_id' => PluginRecord::query()->where('name', 'tests/tables')->value('id'), 'rules' => GateRuleSets::read(new GateRuleSet(countries: ['FR'])), 'published_at' => now()]);
        DB::table('security_events')->insert([
            ['type' => 'plugin.note', 'subject' => 'x', 'ip' => '', 'hour' => now()->startOfHour(), 'context' => json_encode(['plugin' => $code, 'kind' => 'k', 'text' => 'one']), 'first_at' => now(), 'last_at' => now(), 'counted' => false, 'count' => 1],
            ['type' => 'plugin.note', 'subject' => 'x', 'ip' => '', 'hour' => now()->startOfHour(), 'context' => json_encode(['plugin' => 'someone-else', 'kind' => 'k', 'text' => 'two']), 'first_at' => now(), 'last_at' => now(), 'counted' => false, 'count' => 1],
        ]);
    };
});

afterEach(fn () => PluginFixtures::forget());

it('lists from Teme’s own records what the plugin brought', function (): void {
    PluginFixtures::use('tables');
    ($this->enable)('tests/tables');
    ($this->bring)();

    $brought = app(PluginInventory::class)->of(PluginRecord::query()->sole());

    expect($brought['tables'])->toEqualCanonicalizing(['tables_links', 'tables_clicks'])
        ->and($brought['settings'])->toBeTrue()
        ->and($brought['secrets'])->toBe(1)
        ->and($brought['scripts'])->toBe(1)
        ->and($brought['websites'])->toBe(1)
        ->and($brought['gateRules'])->toBeTrue()
        ->and($brought['securityNotes'])->toBe(1);
});

it('removes everything the plugin brought in one step, keeps another plugin’s, and logs it', function (): void {
    PluginFixtures::use('tables');
    ($this->enable)('tests/tables');
    ($this->bring)();
    SettingsGroupRecord::query()->create(['group_key' => 'plugin.someone-else', 'overrides' => [], 'version' => 1, 'updated_at' => now()]);
    ($this->disable)('tests/tables');

    $brought = ($this->uninstall)('tests/tables');

    expect($brought['tables'])->toHaveCount(2)
        ->and(PluginRecord::query()->count())->toBe(0)
        ->and(Schema::hasTable('tables_links'))->toBeFalse()
        ->and(Schema::hasTable('tables_clicks'))->toBeFalse()
        ->and(SettingsGroupRecord::query()->where('group_key', 'plugin.tables')->exists())->toBeFalse()
        ->and(SettingsGroupRecord::query()->where('group_key', 'plugin.someone-else')->exists())->toBeTrue()
        ->and(PluginScript::query()->count())->toBe(0)
        ->and(PluginWebsite::query()->count())->toBe(0)
        ->and(GateRuleRecord::query()->count())->toBe(0)
        ->and(DB::table('security_events')->where('type', 'plugin.note')->count())->toBe(1)
        ->and(DB::table('security_events')->where('type', 'plugin.uninstalled')->count())->toBe(1);

    $context = json_decode((string) DB::table('security_events')->where('type', 'plugin.uninstalled')->value('context'), true);

    expect($context['plugin'])->toBe('tests/tables')
        ->and($context['security_notes_removed'])->toBe(1)
        ->and($context['gate_rules_removed'])->toBeTrue();
});

it('refuses a plugin that is still enabled, and removes nothing', function (): void {
    PluginFixtures::use('tables');
    ($this->enable)('tests/tables');

    expect(fn () => ($this->uninstall)('tests/tables'))->toThrow(ValidationException::class, 'Turn it off before you uninstall it.');

    expect(PluginRecord::query()->count())->toBe(1)
        ->and(Schema::hasTable('tables_links'))->toBeTrue();
});

it('refuses a plugin nobody installed', function (): void {
    expect(fn () => ($this->uninstall)('tests/nothing'))->toThrow(ValidationException::class, 'No plugin is named "tests/nothing".');
});

it('refuses while an item of its types exists, the trash included, naming the type, and removes nothing', function (): void {
    PluginFixtures::use('recipes', 'cuisines');
    ($this->enable)('tests/recipes');
    $item = $this->draft('Pancakes', 'recipe');
    $this->trash($item);
    ($this->disable)('tests/recipes');

    try {
        ($this->uninstall)('tests/recipes');
        $this->fail('The uninstall should have been refused.');
    } catch (ValidationException $refused) {
        expect($refused->errors()['plugin'][0])->toContain('The type recipe has 1 items');
    }

    expect(PluginRecord::query()->where('name', 'tests/recipes')->exists())->toBeTrue();

    DB::table('contents')->where('id', $item->id)->delete();
    ($this->uninstall)('tests/recipes');

    // The type it brought stays, as the site's own, once nothing holds items.
    expect(PluginRecord::query()->where('name', 'tests/recipes')->exists())->toBeFalse()
        ->and(DB::table('content_type_definitions')->where('key', 'recipe')->value('plugin'))->toBeNull();
});

it('refuses while an enabled plugin requires it', function (): void {
    PluginFixtures::use('relay', 'relay-pro');
    ($this->enable)('tests/relay');
    ($this->enable)('tests/relay-pro');
    // Disabling refuses while a dependent runs, so the row is set aside as a crash would leave it.
    DB::table('plugins')->where('name', 'tests/relay')->update(['state' => 'disabled']);

    expect(fn () => ($this->uninstall)('tests/relay'))->toThrow(ValidationException::class, 'tests/relay-pro requires it and is enabled');

    expect(PluginRecord::query()->where('name', 'tests/relay')->exists())->toBeTrue();
});

it('is the operator’s alone: anyone else is refused and nothing is written', function (): void {
    PluginFixtures::use('tables');
    ($this->enable)('tests/tables');
    ($this->bring)();
    ($this->disable)('tests/tables');
    app()->forgetInstance(Elevation::class);
    $events = DB::table('security_events')->count();

    expect(fn () => ($this->uninstall)('tests/tables'))->toThrow(AuthorizationException::class);

    expect(PluginRecord::query()->count())->toBe(1)
        ->and(Schema::hasTable('tables_links'))->toBeTrue()
        ->and(PluginScript::query()->count())->toBe(1)
        ->and(GateRuleRecord::query()->count())->toBe(1)
        ->and(DB::table('security_events')->count())->toBe($events);
});

it('lists and stops at a dry run, and removes with --force at the console', function (): void {
    PluginFixtures::use('tables');
    ($this->enable)('tests/tables');
    ($this->bring)();
    ($this->disable)('tests/tables');

    $this->artisan('teme:plugins:uninstall', ['name' => 'tests/tables', '--dry-run' => true])
        ->expectsOutputToContain('tables_links')
        ->expectsOutputToContain('Dry run: nothing was removed.')
        ->assertSuccessful();

    expect(PluginRecord::query()->count())->toBe(1);

    $this->artisan('teme:plugins:uninstall', ['name' => 'tests/tables', '--force' => true])->assertSuccessful();

    expect(PluginRecord::query()->count())->toBe(0)
        ->and(Schema::hasTable('tables_links'))->toBeFalse();
});

it('names what stops it at the console and fails, even with --force', function (): void {
    PluginFixtures::use('relay', 'relay-pro');
    ($this->enable)('tests/relay');
    ($this->enable)('tests/relay-pro');
    DB::table('plugins')->where('name', 'tests/relay')->update(['state' => 'disabled']);

    $this->artisan('teme:plugins:uninstall', ['name' => 'tests/relay', '--force' => true])
        ->expectsOutputToContain('tests/relay-pro requires it and is enabled')
        ->assertFailed();

    expect(PluginRecord::query()->where('name', 'tests/relay')->exists())->toBeTrue();
});

it('names each dependent with where to go, and leaves out the uninstall button’s reason to be offered', function (): void {
    PluginFixtures::use('recipes', 'cuisines');
    ($this->enable)('tests/recipes');
    $item = $this->draft('Pancakes', 'recipe');
    $this->trash($item);
    ($this->disable)('tests/recipes');

    $preview = app(UninstallPreview::class)->for((string) PluginRecord::query()->where('name', 'tests/recipes')->value('code'));

    expect($preview['canUninstall'])->toBeFalse()
        ->and($preview['blockers'])->toHaveCount(1)
        ->and($preview['blockers'][0]['text'])->toContain('The type recipe has 1 items')
        ->and($preview['blockers'][0]['href'])->toStartWith('/');
});
