<?php

declare(strict_types=1);

use App\Domain\Plugins\Area\AreaValidator;
use App\Domain\Plugins\Area\PluginAreas;
use App\Domain\Plugins\LoadedPlugins;
use App\Domain\Plugins\Operations\EnablePlugin;
use App\Domain\Plugins\Operations\Input\EnablePluginInput;
use App\Domain\Plugins\Operations\Input\SavePluginRecordInput;
use App\Domain\Plugins\Operations\SavePluginRecord;
use App\Domain\Plugins\PluginLoader;
use App\Domain\Plugins\PluginRegistry;
use App\Domain\Plugins\Queries\PluginRecordForm;
use App\Domain\Support\Security\Elevation;
use App\Domain\Support\Security\OperatorElevation;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Teme\Contracts\Admin\FieldChoice;
use Tests\Fixtures\Plugins\Placard\PlacardArea;
use Tests\Fixtures\Plugins\PluginFixtures;

// A multiselect may take its options from the plugin too (issue 875), as a select does.

uses(RefreshDatabase::class);

foreach (glob(dirname(__DIR__, 3).'/Fixtures/plugins/placard/src/*.php') ?: [] as $file) {
    require_once $file;
}

/** The placard fixture with one multiselect whose choices the plugin lists. */
function accountsMultiselectPlacard(): void
{
    $withAccount = function (array $node) use (&$withAccount): array {
        $node = array_map(fn (mixed $child): mixed => is_array($child) ? $withAccount($child) : $child, $node);

        if (array_is_list($node)) {
            foreach ($node as $index => $child) {
                if (is_array($child) && ($child['key'] ?? null) === 'terms') {
                    array_splice($node, $index + 1, 0, [['key' => 'account', 'type' => 'multiselect', 'label' => 'Ad network accounts', 'choices' => 'plugin']]);

                    break;
                }
            }
        }

        return $node;
    };
    $manifest = $withAccount(PluginFixtures::manifest('placard'));
    PluginFixtures::use(PluginFixtures::copy('placard', $manifest));
    app(PluginRegistry::class)->flush();
    app(EnablePlugin::class)->execute(new EnablePluginInput('tests/placard', $manifest['version'], $manifest['capabilities'], [], [], null));
    app(PluginLoader::class)->load();
}

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
    app()->instance(Elevation::class, new OperatorElevation);
    app()->instance(LoadedPlugins::class, new LoadedPlugins);
    PlacardArea::reset();
    $this->editor = User::factory()->create()->assignRole('editor');
    accountsMultiselectPlacard();
    $this->plugin = app(PluginAreas::class)->find('placard');
    $this->ad = ['name' => 'Sponsor banner', 'location' => 'after_paragraph', 'paragraph' => '3', 'versions' => [['label' => 'Wide', 'code' => '<div>Ad</div>', 'weight' => '2']], 'types' => ['post'], 'terms' => [], 'region' => 'footer', 'account' => ['acc-1']];
    $this->save = fn (array $values, ?string $id = null): array => app(SavePluginRecord::class)->execute(new SavePluginRecordInput('placard', 'ad', $id, $values, (string) $this->editor->id));
});

afterEach(function (): void {
    PlacardArea::reset();
    PluginFixtures::forget();
});

it('accepts a multiselect whose choices come from the plugin, and refuses one that names its options too', function (): void {
    $fromPlugin = ['key' => 'account', 'type' => 'multiselect', 'label' => 'Accounts', 'choices' => 'plugin'];
    $both = ['key' => 'account', 'type' => 'multiselect', 'label' => 'Accounts', 'choices' => 'plugin', 'options' => ['a' => 'A']];

    expect(app(AreaValidator::class)->fieldErrors($fromPlugin, [], true))->toBe([])
        ->and(app(AreaValidator::class)->fieldErrors($both, [], true))->toContain('A multiselect takes either its options or "choices": "plugin", not both.');
});

it('lists the options the plugin gives for a multiselect, in its order', function (): void {
    PlacardArea::$choices = [new FieldChoice('acc-1', 'Main account'), new FieldChoice('acc-2', 'Second account')];

    $form = app(PluginRecordForm::class)->find($this->plugin, 'ad', null, (string) $this->editor->id);
    $field = collect($form['sections'])->flatMap(fn (array $section): array => $section['fields'])->firstWhere('key', 'account');

    expect($field['type'])->toBe('multiselect')
        ->and($field['fromPlugin'])->toBeTrue()
        ->and($field['choices'])->toBe([['value' => 'acc-1', 'label' => 'Main account'], ['value' => 'acc-2', 'label' => 'Second account']]);
});

it('saves the accounts chosen, in the order chosen, without repeats', function (): void {
    PlacardArea::$choices = [new FieldChoice('acc-1', 'Main account'), new FieldChoice('acc-2', 'Second account')];

    ($this->save)([...$this->ad, 'account' => ['acc-2', 'acc-1', 'acc-2']]);

    $data = json_decode((string) DB::table('placard_ads')->value('data'), true);

    expect($data['account'] ?? null)->toBe(['acc-2', 'acc-1']);
});

it('refuses, writing nothing, a multiselect value the plugin does not offer', function (): void {
    PlacardArea::$choices = [new FieldChoice('acc-1', 'Main account')];

    expect(fn () => ($this->save)([...$this->ad, 'account' => ['acc-1', 'acc-9']]))->toThrow(ValidationException::class);
    expect(DB::table('placard_ads')->exists())->toBeFalse();
});

it('keeps the saved accounts, and saves the rest, when the plugin can’t answer at save', function (): void {
    PlacardArea::$choices = [new FieldChoice('acc-1', 'Main account'), new FieldChoice('acc-2', 'Second account')];
    ($this->save)([...$this->ad, 'account' => ['acc-1']]);
    $id = (string) DB::table('placard_ads')->value('id');
    PlacardArea::$choicesThrow = true;

    ($this->save)([...$this->ad, 'account' => ['acc-2'], 'name' => 'Renamed banner'], $id);

    $data = json_decode((string) DB::table('placard_ads')->where('id', $id)->value('data'), true);

    expect($data['account'] ?? null)->toBe(['acc-1'])
        ->and(DB::table('placard_ads')->where('id', $id)->value('name'))->toBe('Renamed banner');
});
