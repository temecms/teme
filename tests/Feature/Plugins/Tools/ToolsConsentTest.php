<?php

declare(strict_types=1);

use App\Domain\ManageApi\Queries\ManagementApiScreen;
use App\Domain\Plugins\LoadedPlugins;
use App\Domain\Plugins\Models\PluginRecord;
use App\Domain\Plugins\Operations\EnablePlugin;
use App\Domain\Plugins\Operations\Input\EnablePluginInput;
use App\Domain\Plugins\PluginRegistry;
use App\Domain\Plugins\Queries\PluginsScreen;
use App\Domain\Support\Security\Elevation;
use App\Domain\Support\Security\OperatorElevation;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Teme\Contracts\Tools\PreviewsChanges;
use Teme\Contracts\Tools\ToolHandler;
use Tests\Fixtures\Plugins\PluginFixtures;
use Tests\Fixtures\Plugins\Toolbox\Toolbox;

require_once __DIR__.'/Toolbox.php';

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
    Toolbox::reset();
    app()->instance(Elevation::class, new OperatorElevation);
    app()->instance(LoadedPlugins::class, new LoadedPlugins);
    PluginFixtures::use('toolbox');
    $manifest = app(PluginRegistry::class)->find('tests/toolbox')?->manifest;
    $this->enable = fn () => app(EnablePlugin::class)->execute(new EnablePluginInput('tests/toolbox', '1.0.0', $manifest?->capabilities() ?? [], $manifest?->hosts() ?? [], [], null));
});

afterEach(function (): void {
    Toolbox::reset();
    PluginFixtures::forget();
});

it('enables a plugin that hands over exactly the tools it declares', function (): void {
    ($this->enable)();

    expect(PluginRecord::query()->where('name', 'tests/toolbox')->value('state'))->toBe(PluginRecord::ENABLED);
});

it('refuses to enable a plugin whose tools don’t match what it declares, and enables nothing', function (Closure $tools, string $why): void {
    $handed = $tools((new ReflectionClass(Toolbox::class))->newInstanceWithoutConstructor()->tools());
    Toolbox::$tools = $handed;

    expect(fn () => ($this->enable)())->toThrow(fn (ValidationException $refused) => expect($refused->errors()['plugin'][0])->toBe($why))
        ->and(PluginRecord::query()->where('name', 'tests/toolbox')->value('state'))->not->toBe(PluginRecord::ENABLED);
})->with([
    'one missing' => [fn (array $tools): array => array_diff_key($tools, ['clear-notes' => true]), 'Its tools() must give exactly the tools it declares: add-note, clear-notes, count-notes, draft-post.'],
    'one more' => [fn (array $tools): array => [...$tools, 'sharpen' => $tools['count-notes']], 'Its tools() must give exactly the tools it declares: add-note, clear-notes, count-notes, draft-post.'],
    'a write tool that can’t preview' => [fn (array $tools): array => [...$tools, 'add-note' => $tools['count-notes']], 'Its tool add-note changes things, so it must implement '.PreviewsChanges::class.'.'],
    'not a handler' => [fn (array $tools): array => [...$tools, 'count-notes' => 'count'], 'Its tool count-notes must implement '.ToolHandler::class.'.'],
]);

it('lists the tools it offers for the consent dialog, and says how many in what it asks to do', function (): void {
    $row = collect(app(PluginsScreen::class)->rows())->firstWhere('name', 'tests/toolbox');

    expect($row['tools'])->toBe([
        ['id' => 'count-notes', 'label' => 'Count notes', 'description' => 'Counts the notes the toolbox keeps.', 'writes' => false, 'permission' => 'Keep notes'],
        ['id' => 'add-note', 'label' => 'Add a note', 'description' => 'Adds one note to the toolbox.', 'writes' => true, 'permission' => 'Keep notes'],
        ['id' => 'draft-post', 'label' => 'Draft a post', 'description' => 'Drafts a post with the title given.', 'writes' => true, 'permission' => 'content.create'],
        ['id' => 'clear-notes', 'label' => 'Clear notes', 'description' => 'Removes every note.', 'writes' => true, 'permission' => null],
    ])->and(array_column($row['asks'], 'words'))->toContain('Offer 4 tools that can be run from the management API');
});

it('names each tool’s permission in words on the Plugins page, as the consent dialog shows it', function (): void {
    $admin = User::factory()->create()->assignRole('administrator');
    $row = collect($this->actingAs($admin)->get('/admin/plugins')->assertOk()->viewData('page')['props']['plugins'])->firstWhere('name', 'tests/toolbox');

    expect(array_column($row['tools'], 'permission', 'id'))->toBe([
        'count-notes' => 'Keep notes',
        'add-note' => 'Keep notes',
        'draft-post' => 'Write posts',
        'clear-notes' => null,
    ]);
});

it('offers keys the ability to run plugin tools, with its hint', function (): void {
    $abilities = collect(app(ManagementApiScreen::class)->data()['abilities'])->keyBy('value');

    expect($abilities['tools.run'])->toBe(['value' => 'tools.run', 'label' => 'Run plugin tools', 'hint' => 'This token may run plugin tools, with a preview first.'])
        ->and($abilities['site.read'])->not->toHaveKey('hint');
});
