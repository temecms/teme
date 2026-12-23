<?php

declare(strict_types=1);

use App\Domain\Plugins\Actions\ActionRunner;
use App\Domain\Plugins\Actions\DeclaredActions;
use App\Domain\Plugins\Columns\ColumnClock;
use App\Domain\Plugins\Consent;
use App\Domain\Plugins\Contributions\ContributionsValidator;
use App\Domain\Plugins\Dependencies;
use App\Domain\Plugins\LoadedPlugins;
use App\Domain\Plugins\Manifest;
use App\Domain\Plugins\ManifestValidator;
use App\Domain\Plugins\Models\PluginRecord;
use App\Domain\Plugins\Operations\EnablePlugin;
use App\Domain\Plugins\Operations\Input\EnablePluginInput;
use App\Domain\Plugins\PluginLoader;
use App\Domain\Plugins\PluginRecords;
use App\Domain\Plugins\PluginRegistry;
use App\Domain\Support\Security\Elevation;
use App\Domain\Support\Security\OperatorElevation;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Teme\Contracts\Plugins\ActionAnswer;
use Tests\Fixtures\Plugins\Asker\AskerPlugin;
use Tests\Fixtures\Plugins\PluginFixtures;
use Tests\Fixtures\Plugins\Sharer\SharerPlugin;

uses(RefreshDatabase::class);

/*
 * A plugin asks another to act (docs/guides/developers/plugins/plugin-actions.md):
 * core checks the agreement, the receiver, the action, the person and the
 * payload, and only then calls the receiver, within two seconds.
 */
beforeEach(function (): void {
    PluginFixtures::loadFromOriginal('sharer');
    PluginFixtures::loadFromOriginal('asker');
    $this->seed(RoleSeeder::class);
    app()->instance(Elevation::class, new OperatorElevation);
    app()->instance(LoadedPlugins::class, new LoadedPlugins);
    hkRecordFaults();

    PluginFixtures::use('sharer', 'asker');

    foreach (['tests/sharer', 'tests/asker'] as $name) {
        $manifest = app(PluginRegistry::class)->find($name)?->manifest;
        app(EnablePlugin::class)->execute(new EnablePluginInput($name, $manifest?->version() ?? '1.0.0', $manifest?->capabilities() ?? [], $manifest?->hosts() ?? [], $manifest?->hooks() ?? [], null));
    }

    app(PluginLoader::class)->load();

    $this->editor = User::factory()->create()->assignRole('editor');
    $this->contributor = User::factory()->create()->assignRole('contributor');
    $this->admin = User::factory()->create()->assignRole('administrator');
    $this->sharer = app(LoadedPlugins::class)->running()['tests/sharer'];
    $this->asker = app(LoadedPlugins::class)->running()['tests/asker'];

    expect($this->sharer)->toBeInstanceOf(SharerPlugin::class)
        ->and($this->asker)->toBeInstanceOf(AskerPlugin::class);

    $this->ask = fn (string $action, array $payload, ?User $person = null, string $plugin = 'sharer'): ActionAnswer => $this->asker->actions->ask($plugin, $action, $payload, (string) ($person ?? $this->editor)->getKey());
    $this->share = ['itemId' => 'a1', 'channels' => ['mastodon', 'bluesky']];
});

afterEach(fn () => PluginFixtures::forget());

it('runs the receiver and hands back its answer', function (): void {
    $answer = ($this->ask)('share-item', $this->share);

    expect($answer->accepted)->toBeTrue()
        ->and($answer->data)->toBe(['queued' => 2])
        ->and($this->sharer->handled)->toHaveCount(1)
        ->and($this->sharer->handled[0]->caller)->toBe('asker')
        ->and($this->sharer->handled[0]->action)->toBe('share-item')
        ->and($this->sharer->handled[0]->personId)->toBe((string) $this->editor->getKey());
});

it('passes on the receiver’s own refusal and its reason', function (): void {
    $answer = ($this->ask)('share-item', ['itemId' => 'locked', 'channels' => []]);

    expect($answer->accepted)->toBeFalse()->and($answer->reason)->toBe('That item is locked.');
});

it('refuses for a person without the action’s permission, and never calls the receiver', function (): void {
    $answer = ($this->ask)('share-item', $this->share, $this->contributor);

    expect($answer->accepted)->toBeFalse()
        ->and($answer->reason)->toBe('That person isn’t allowed to do this.')
        ->and($this->sharer->handled)->toBe([]);
});

it('lets only administrators do an action that names no permission', function (): void {
    expect(($this->ask)('admin-only', [], $this->editor)->accepted)->toBeFalse()
        ->and($this->sharer->handled)->toBe([])
        ->and(($this->ask)('admin-only', [], $this->admin)->accepted)->toBeTrue();
});

it('refuses without a person to act for', function (): void {
    $answer = $this->asker->actions->ask('sharer', 'share-item', $this->share, '');

    expect($answer->accepted)->toBeFalse()->and($this->sharer->handled)->toBe([]);
});

it('refuses an action the asking plugin never listed', function (): void {
    $answer = ($this->ask)('shout', []);

    expect($answer->accepted)->toBeFalse()
        ->and($answer->reason)->toBe('It hasn’t been agreed that it asks sharer to shout.')
        ->and($this->sharer->handled)->toBe([]);
});

it('refuses an action nobody agreed to, even when the manifest lists it', function (): void {
    $record = PluginRecord::query()->where('name', 'tests/asker')->firstOrFail();
    $consent = $record->consent;
    $consent['asks'] = ['sharer:admin-only'];
    $record->forceFill(['consent' => $consent])->save();
    app(PluginRecords::class)->changed();

    expect(($this->ask)('share-item', $this->share)->accepted)->toBeFalse()
        ->and($this->sharer->handled)->toBe([])
        ->and(($this->ask)('admin-only', [], $this->admin)->accepted)->toBeTrue();
});

it('refuses a request from a plugin that was never given plugins.ask', function (): void {
    $answer = app(ActionRunner::class)->run('tests/sharer', 'sharer', 'asker', 'share-item', [], (string) $this->editor->getKey());

    expect($answer->accepted)->toBeFalse()->and($answer->reason)->toBe('It isn’t allowed to ask other plugins to act.');
});

it('refuses a plugin asking itself', function (): void {
    $answer = app(ActionRunner::class)->run('tests/asker', 'asker', 'asker', 'share-item', [], (string) $this->editor->getKey());

    expect($answer->accepted)->toBeFalse()->and($answer->reason)->toBe('A plugin can’t ask itself to act.');
});

it('refuses with a sentence when the receiver is off or missing', function (string $plugin, string $state): void {
    PluginRecord::query()->where('name', 'tests/sharer')->update(['state' => $state]);
    app(PluginRecords::class)->changed();

    $answer = ($this->ask)('share-item', $this->share, null, $plugin);

    expect($answer->accepted)->toBeFalse()->and($this->sharer->handled)->toBe([]);
})->with([
    'disabled' => ['sharer', PluginRecord::DISABLED],
    'not installed' => ['nobody', PluginRecord::ENABLED],
]);

it('refuses a payload that isn’t the declared shape, before the receiver runs', function (array $payload, string $reason): void {
    $answer = ($this->ask)('share-item', $payload);

    expect($answer->accepted)->toBeFalse()
        ->and($answer->reason)->toBe($reason)
        ->and($this->sharer->handled)->toBe([]);
})->with([
    'a wrong type' => [['itemId' => 'a1', 'channels' => 'mastodon'], 'channels should be string[].'],
    'a missing value' => [['itemId' => 'a1'], 'It left out channels.'],
    'an extra value' => [['itemId' => 'a1', 'channels' => [], 'oops' => 1], 'It sent oops, which the action doesn’t take.'],
]);

it('refuses and records an answer that took longer than two seconds', function (): void {
    app()->instance(ColumnClock::class, new class implements ColumnClock
    {
        private int $now = 0;

        public function nanoseconds(): int
        {
            return $this->now += 3_000_000_000;
        }
    });

    $answer = ($this->ask)('slow', []);

    expect($answer->accepted)->toBeFalse()
        ->and($answer->reason)->toBe('It took too long.')
        ->and(hkFaults())->toHaveCount(1)
        ->and(hkFaults()[0]['owner'])->toBe('tests/sharer');
});

it('refuses and records a receiver that throws', function (): void {
    $answer = ($this->ask)('explode', []);

    expect($answer->accepted)->toBeFalse()
        ->and(hkFaults())->toHaveCount(1)
        ->and(hkFaults()[0]['owner'])->toBe('tests/sharer')
        ->and(hkFaults()[0]['message'])->toBe('Sharer fell over.');
});

it('refuses an answer carrying more than 4 KB of data', function (): void {
    $answer = ($this->ask)('big', []);

    expect($answer->accepted)->toBeFalse()->and($answer->reason)->toBe('Its answer was too large.')
        ->and(hkFaults())->toHaveCount(1);
});

it('asks again for a name added in an update, and not for one taken away', function (): void {
    $manifest = fn (array $asks): Manifest => new Manifest([...PluginFixtures::manifest('asker'), 'asks' => $asks]);
    $consent = PluginFixtures::agreed(PluginFixtures::manifest('asker'));

    expect(Consent::covers($consent, $manifest(['sharer' => ['share-item', 'admin-only', 'slow', 'explode', 'big']])))->toBeTrue()
        ->and(Consent::covers($consent, $manifest(['sharer' => ['share-item']])))->toBeTrue()
        ->and(Consent::covers($consent, $manifest(['sharer' => ['share-item', 'extra']])))->toBeFalse()
        ->and(Consent::added($consent, $manifest(['sharer' => ['share-item', 'extra']]))['asks'])->toBe(['sharer:extra']);
});

it('refuses a manifest that asks without the capability, or lists what it can’t', function (array $change, string $error): void {
    $errors = app(ManifestValidator::class)->errorsGiven([...PluginFixtures::manifest('asker'), ...$change], null, null);

    expect(implode("\n", $errors))->toContain($error);
})->with([
    'asks without plugins.ask' => [['capabilities' => []], 'It lists asks but doesn’t ask for plugins.ask.'],
    'plugins.ask without asks' => [['asks' => null], 'asks must be an object'],
    'a bad name' => [['asks' => ['sharer' => ['Share Item']]], 'names an action that isn’t a name'],
]);

it('refuses a plugin that asks a plugin it doesn’t require, or an action that plugin doesn’t offer', function (): void {
    $dependencies = app(Dependencies::class);
    $without = new Manifest([...PluginFixtures::manifest('asker'), 'requires' => ['teme' => '^0.5']]);
    $ghost = new Manifest([...PluginFixtures::manifest('asker'), 'asks' => ['sharer' => ['ghost']]]);

    expect($dependencies->problems($without))->toContain('It asks tests/sharer to act, but doesn’t list tests/sharer under requires.plugins.')
        ->and($dependencies->problems($ghost))->toContain('It asks tests/sharer to ghost, which tests/sharer doesn’t offer.')
        ->and($dependencies->problems(new Manifest(PluginFixtures::manifest('asker'))))->toBe([]);
});

it('lets a plugin ask one it only works with, and enables it when that plugin is missing (issue 1303)', function (): void {
    $dependencies = app(Dependencies::class);
    $optional = fn (array $change = []): Manifest => new Manifest([...PluginFixtures::manifest('asker'), 'requires' => ['teme' => '^0.5'], 'worksWith' => ['tests/sharer' => '^1.0'], ...$change]);

    expect($dependencies->problems($optional()))->toBe([])
        ->and($dependencies->problems($optional(['asks' => ['sharer' => ['ghost']]])))->toBe([])
        ->and($dependencies->problems($optional(['asks' => ['nobody-here' => ['wave']]])))->toBe([])
        ->and($dependencies->unmet($optional()))->toBeNull()
        ->and(Dependencies::names($optional(), 'tests/sharer', '1.4.0'))->toBeTrue()
        ->and(Dependencies::names($optional(), 'tests/sharer', '2.0.0'))->toBeFalse()
        ->and(Dependencies::names($optional(), 'tests/other', '1.0.0'))->toBeFalse();
});

it('refuses a worksWith that isn’t plugin names and versions', function (mixed $worksWith, string $error): void {
    expect(implode(' ', app(ManifestValidator::class)->errorsGiven([...PluginFixtures::manifest('asker'), 'worksWith' => $worksWith], null, null)))->toContain($error);
})->with([
    'a list' => [['tests/sharer'], 'worksWith must be an object'],
    'not a name' => [['Sharer' => '^1.0'], 'worksWith names "Sharer"'],
    'no version' => [['tests/sharer' => ''], 'worksWith "tests/sharer" needs a version constraint'],
]);

it('checks the declared actions’ shape', function (array $action, string $error): void {
    $errors = DeclaredActions::errors([[...['name' => 'share-item', 'label' => 'Share', 'payload' => ['id' => 'string']], ...$action]], []);

    expect(implode("\n", $errors))->toContain($error);
})->with([
    'a bad name' => [['name' => 'Share'], 'An action’s name must be'],
    'a bad type' => [['payload' => ['id' => 'float']], 'which isn’t a name with one of'],
    'an unknown permission' => [['permission' => 'nobody.has.this'], 'must be one the plugin declares'],
    'an unknown key' => [['colour' => 'red'], 'and nothing else'],
]);

it('accepts the declared actions of the fixture and states the schema’s limits as the validator does', function (): void {
    $schema = json_decode((string) file_get_contents(base_path('packages/teme-contracts/schema/teme-plugin.schema.json')), true, flags: JSON_THROW_ON_ERROR);
    $actions = $schema['properties']['contributes']['properties']['pluginActions'];

    expect($actions['maxItems'])->toBe(DeclaredActions::MOST)
        ->and($actions['items']['properties']['name']['pattern'])->toBe(trim(DeclaredActions::NAME, '/D'))
        ->and($actions['items']['properties']['payload']['maxProperties'])->toBe(DeclaredActions::MOST_KEYS)
        ->and($actions['items']['properties']['payload']['additionalProperties']['enum'])->toBe(DeclaredActions::TYPES)
        ->and($schema['properties']['asks']['maxProperties'])->toBe(DeclaredActions::MOST_PLUGINS)
        ->and(app(ContributionsValidator::class)->errors(PluginFixtures::manifest('sharer')['contributes'], '1.0.0', []))->toBe([]);
});
