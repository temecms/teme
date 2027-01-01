<?php

declare(strict_types=1);

use App\Domain\Plugins\Columns\DeclaredColumn;
use App\Domain\Plugins\Columns\PluginColumns;
use App\Domain\Plugins\Contributions\ContributionsValidator;
use App\Domain\Plugins\Contributions\ShownTypes;
use App\Domain\Plugins\Editor\DeclaredPanel;
use App\Domain\Plugins\Editor\EditorPanels;
use App\Domain\Plugins\LoadedPlugins;
use App\Domain\Plugins\Manifest;
use App\Domain\Plugins\Operations\EnablePlugin;
use App\Domain\Plugins\Operations\Input\EnablePluginInput;
use App\Domain\Plugins\PluginLoader;
use App\Domain\Plugins\PluginRegistry;
use App\Domain\Plugins\Seo\SeoValidator;
use App\Domain\Settings\Models\SettingsGroupRecord;
use App\Domain\Settings\Operations\Input\UpdateSettingsInput;
use App\Domain\Settings\Operations\UpdateSettings;
use App\Domain\Support\Security\Elevation;
use App\Domain\Support\Security\OperatorElevation;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Fixtures\Plugins\Linkfinder\Linkfinder;
use Tests\Fixtures\Plugins\PluginFixtures;

uses(RefreshDatabase::class);

// The content types a plugin's editor panel and list columns show on: every
// type, or the ones chosen in the plugin's settings (issue 1768).

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
    app()->instance(Elevation::class, new OperatorElevation);
    $this->admin = User::factory()->create()->assignRole('administrator');

    $this->setting = ['key' => 'show_on', 'type' => 'type', 'label' => 'Show on', 'description' => 'Where it shows.', 'multiple' => true];

    // The fixture's contributions with these keys on its first entry under $surface, and the content type setting.
    $this->contributes = function (string $folder, string $surface, array $changes): array {
        $contributes = PluginFixtures::manifest($folder)['contributes'];
        $contributes[$surface][0] = [...$contributes[$surface][0], ...$changes];
        $contributes['settings'] = [...$contributes['settings'] ?? [], $this->setting];

        return $contributes;
    };

    $this->enable = function (string $folder, string $surface, array $changes): void {
        PluginFixtures::loadFromOriginal($folder);
        PluginFixtures::use(PluginFixtures::copy($folder, ['contributes' => ($this->contributes)($folder, $surface, $changes)]));
        app()->instance(LoadedPlugins::class, new LoadedPlugins);
        $manifest = app(PluginRegistry::class)->find('tests/'.$folder)->manifest;
        app(EnablePlugin::class)->execute(new EnablePluginInput('tests/'.$folder, $manifest->version(), $manifest->capabilities(), $manifest->hosts(), $manifest->hooks(), (string) $this->admin->id));
        app(PluginLoader::class)->load();
    };

    $this->choose = fn (string $code, array $types) => app(UpdateSettings::class)->execute(new UpdateSettingsInput(
        "plugin.{$code}", ['show_on' => $types], [], [], (int) (SettingsGroupRecord::query()->whereKey("plugin.{$code}")->value('version') ?? 0), (string) $this->admin->id,
    ));

    $this->item = lifecycleDraft($this->admin, 'Pruning roses');
    $this->about = lifecycleDraft($this->admin, 'About us', 'page');
    // The types whose editor shows the panel, of a post and a page.
    $this->shownOn = fn (): array => array_keys(array_filter([
        'post' => app(EditorPanels::class)->on($this->item, (string) $this->admin->id),
        'page' => app(EditorPanels::class)->on($this->about, (string) $this->admin->id),
    ]));
    // The types whose list offers the fixture's first column.
    $this->offeredOn = fn (): array => array_values(array_filter(
        ['post', 'page'],
        fn (string $type): bool => array_any(app(PluginColumns::class)->for($type), fn (DeclaredColumn $column): bool => $column->id === 'score'),
    ));
});

afterEach(function (): void {
    Linkfinder::reset();
    PluginFixtures::forget();
});

it('shows a panel on every content type for "*", and lets it be pinned', function (): void {
    ($this->enable)('linkfinder', 'editorPanels', ['types' => ['*'], 'permission' => 'suggest']);
    $this->admin->givePermissionTo('plugin.linkfinder.suggest');

    expect(($this->shownOn)())->toBe(['post', 'page'])
        ->and(app(EditorPanels::class)->toolIdsFor((string) $this->admin->id))->toBe(['plugin.linkfinder.links'])
        ->and(app(EditorPanels::class)->all()[0]->panel->types)->not->toContain('region');
});

it('shows a panel only on the types chosen in the plugin’s settings, and on none while nothing is', function (): void {
    ($this->enable)('linkfinder', 'editorPanels', ['types' => ['*'], 'typesFrom' => 'show_on']);
    $this->admin->givePermissionTo('plugin.linkfinder.suggest');

    expect(($this->shownOn)())->toBe([]);

    ($this->choose)('linkfinder', ['page']);
    expect(($this->shownOn)())->toBe(['page']);

    ($this->choose)('linkfinder', ['page', 'post']);
    expect(($this->shownOn)())->toBe(['post', 'page']);
});

it('never shows a panel on a chosen type it doesn’t name', function (): void {
    ($this->enable)('linkfinder', 'editorPanels', ['types' => ['post'], 'typesFrom' => 'show_on']);
    $this->admin->givePermissionTo('plugin.linkfinder.suggest');
    ($this->choose)('linkfinder', ['page', 'post']);

    expect(($this->shownOn)())->toBe(['post']);
});

it('offers a column on every type for "*", and only on the chosen ones with a setting', function (): void {
    ($this->enable)('columns', 'columns', ['types' => ['*']]);
    expect(($this->offeredOn)())->toBe(['post', 'page']);
});

it('offers a column only on the types chosen in the plugin’s settings', function (array $changes): void {
    ($this->enable)('columns', 'columns', $changes);
    expect(($this->offeredOn)())->toBe([]);

    ($this->choose)('columns', ['page']);
    expect(($this->offeredOn)())->toBe(['page']);
})->with(['with "*"' => [['types' => ['*'], 'typesFrom' => 'show_on']], 'naming no types' => [['typesFrom' => 'show_on']]]);

it('refuses "*" beside another type, and a setting that isn’t one of its content type settings', function (string $folder, string $surface, array $capabilities, string $what): void {
    $errors = fn (array $changes): array => app(ContributionsValidator::class)->errors(($this->contributes)($folder, $surface, $changes), '1.0.0', $capabilities);

    expect($errors(['types' => ['*'], 'typesFrom' => 'show_on']))->toBe([])
        ->and($errors(['types' => ['*', 'post']]))->toBe(["{$what} names every content type with \"*\" alone."])
        ->and($errors(['types' => ['*'], 'typesFrom' => 'missing']))->toBe(["{$what}’s typesFrom names \"missing\", which isn’t one of the plugin’s content type settings."])
        ->and($errors(['types' => ['*'], 'typesFrom' => ['show_on']]))->toBe(["{$what}’s typesFrom names \"\", which isn’t one of the plugin’s content type settings."]);
})->with([
    'a panel' => ['linkfinder', 'editorPanels', ['content.read', 'jobs', 'ai'], 'An editor panel'],
    'a column' => ['columns', 'columns', ['content.read'], 'A column'],
]);

it('says in the consent that a panel is for every type, or for the ones chosen', function (array $changes, string $words): void {
    $manifest = new Manifest([...PluginFixtures::manifest('linkfinder'), 'contributes' => ($this->contributes)('linkfinder', 'editorPanels', $changes)]);

    expect(DeclaredPanel::consentWords($manifest)[0])->toStartWith("Add a panel to the editor for {$words}: “Link suggestions”");
})->with([
    'every type' => [['types' => ['*']], 'every content type'],
    'the chosen ones' => [['types' => ['*'], 'typesFrom' => 'show_on'], 'the content types you choose in its settings'],
]);

it('names every type with the same sign everywhere', function (): void {
    expect(ShownTypes::EVERY)->toBe(SeoValidator::EVERY_TYPE);
});
