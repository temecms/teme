<?php

declare(strict_types=1);

use App\Domain\Cards\CardManifest;
use App\Domain\Cards\CardRegistry;
use App\Domain\Hooks\ListenerFaults;
use App\Domain\Plugins\Columns\ColumnClock;
use App\Domain\Plugins\ImportedBlocks\ImportedConverters;
use App\Domain\Plugins\LoadedPlugins;
use App\Domain\Plugins\Operations\DisablePlugin;
use App\Domain\Plugins\Operations\EnablePlugin;
use App\Domain\Plugins\Operations\Input\DisablePluginInput;
use App\Domain\Plugins\Operations\Input\EnablePluginInput;
use App\Domain\Plugins\PluginLoader;
use App\Domain\Plugins\PluginRegistry;
use App\Domain\Support\Security\Elevation;
use App\Domain\Support\Security\OperatorElevation;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\Fixtures\Plugins\Adplacr\Adplacr;
use Tests\Fixtures\Plugins\PluginFixtures;

uses(RefreshDatabase::class);

/*
 * A plugin that takes over the blocks and shortcodes an import kept, and
 * the editor's Convert button's read of it (issue 970): offered only while
 * the plugin is enabled, read only, contained when the plugin fails.
 */

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
    app()->instance(Elevation::class, new OperatorElevation);
    $this->editor = User::factory()->create()->assignRole('editor');
    $this->author = User::factory()->create()->assignRole('author');
    $this->admin = User::factory()->create()->assignRole('administrator');
    $this->post = lifecycleDraft($this->editor, 'Pruning roses');

    $this->restart = function (): void {
        app()->instance(LoadedPlugins::class, new LoadedPlugins);
        // PluginCards, scoped, still holds the loaded plugins it was made with.
        app()->forgetScopedInstances();
        app(PluginLoader::class)->load();
    };
    $this->enable = function (): void {
        PluginFixtures::use('adplacr');
        $manifest = app(PluginRegistry::class)->all()['tests/adplacr']->manifest;
        app(EnablePlugin::class)->execute(new EnablePluginInput('tests/adplacr', $manifest->version(), $manifest->capabilities(), $manifest->hosts(), [], null));
        ($this->restart)();
        Adplacr::$asked = 0;
    };
    $this->convert = fn (User $who, array $block): TestResponse => $this->actingAs($who)->postJson(
        route('content.imported-blocks.convert', ['content' => $this->post->id]),
        [...['kind' => 'shortcode', 'name' => 'ad_inserter', 'settings' => ['block' => '3'], 'original' => '[ad_inserter block="3"]'], ...$block],
    );
    $this->faults = new class implements ListenerFaults
    {
        /** @var list<string> */
        public array $recorded = [];

        public function record(string $owner, string $id, string $hook, Throwable $failure): void
        {
            $this->recorded[] = "{$owner} {$id}: {$failure->getMessage()}";
        }
    };
    app()->instance(ListenerFaults::class, $this->faults);
});

afterEach(fn () => PluginFixtures::forget());

it('offers a converter only while the plugin that declares it is enabled, and tells the editor which', function (): void {
    expect(app(ImportedConverters::class)->forBrowser())->toBe([])
        ->and(CardManifest::forBrowser(app(CardRegistry::class))['importedConverters'])->toBe([]);

    ($this->enable)();

    $expected = [
        ['kind' => 'shortcode', 'name' => 'ad_inserter', 'plugin' => 'adplacr', 'pluginLabel' => 'AdPlacr', 'card' => 'adplacr:slot'],
        ['kind' => 'block', 'name' => 'acme/ad', 'plugin' => 'adplacr', 'pluginLabel' => 'AdPlacr', 'card' => 'adplacr:slot'],
    ];

    expect(CardManifest::forBrowser(app(CardRegistry::class))['importedConverters'])->toBe($expected);

    app(DisablePlugin::class)->execute(new DisablePluginInput('tests/adplacr', (string) $this->admin->id));
    ($this->restart)();

    expect(CardManifest::forBrowser(app(CardRegistry::class))['importedConverters'])->toBe([]);
});

it('returns the card and its values for a block the plugin takes over, and writes nothing', function (): void {
    ($this->enable)();
    $statements = [];
    DB::listen(function ($query) use (&$statements): void {
        if (preg_match('/^\s*(insert|update|delete)/i', $query->sql) === 1) {
            $statements[] = $query->sql;
        }
    });

    ($this->convert)($this->editor, [])->assertOk()->assertExactJson(['card' => 'adplacr:slot', 'values' => ['ad' => 'slot-3', 'label' => 'Sponsored']]);
    ($this->convert)($this->editor, ['kind' => 'block', 'name' => 'acme/ad', 'settings' => ['ad' => 'top'], 'original' => '<!-- wp:acme/ad /-->'])
        ->assertOk()->assertJsonPath('values.ad', 'slot-top');

    expect($statements)->toBe([])
        ->and($this->faults->recorded)->toBe([]);
});

it('refuses without edit permission, answers 404 for a block no plugin takes over, and never asks the plugin', function (): void {
    ($this->enable)();

    ($this->convert)($this->author, [])->assertForbidden();
    ($this->convert)($this->editor, ['name' => 'unknown_code'])->assertNotFound();
    ($this->convert)($this->editor, ['kind' => 'block'])->assertNotFound();

    expect(Adplacr::$asked)->toBe(0);
});

it('answers 404 while the plugin is disabled', function (): void {
    ($this->enable)();
    app(DisablePlugin::class)->execute(new DisablePluginInput('tests/adplacr', (string) $this->admin->id));
    ($this->restart)();

    ($this->convert)($this->editor, [])->assertNotFound();
});

it('contains a converter that throws, gives nothing, gives values its card refuses, or runs over, and records the throw and the overrun as faults', function (): void {
    ($this->enable)();

    ($this->convert)($this->editor, ['settings' => ['boom' => '1']])->assertStatus(422)->assertJsonPath('message', 'AdPlacr couldn’t convert this block.');
    ($this->convert)($this->editor, ['settings' => ['skip' => '1']])->assertStatus(422);
    ($this->convert)($this->editor, ['settings' => ['wrong' => '1']])->assertStatus(422);

    expect($this->faults->recorded)->toHaveCount(2)
        ->and($this->faults->recorded[0])->toBe('tests/adplacr tests/adplacr#imported-blocks: The slot is broken.');

    $clock = new class implements ColumnClock
    {
        public int $now = 0;

        /** @var list<int> */
        public array $steps = [0, 300_000_000];

        public function nanoseconds(): int
        {
            $this->now += array_shift($this->steps) ?? 0;

            return $this->now;
        }
    };
    app()->instance(ColumnClock::class, $clock);
    $this->faults->recorded = [];

    ($this->convert)($this->editor, [])->assertStatus(422);

    expect($this->faults->recorded)->toHaveCount(1)
        ->and($this->faults->recorded[0])->toContain('over the 250 ms budget');
});
