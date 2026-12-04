<?php

declare(strict_types=1);

use App\Domain\Plugins\Area\AreaForms;
use App\Domain\Plugins\Area\AreaValidator;
use App\Domain\Plugins\Area\DeclaredArea;
use App\Domain\Plugins\Area\PluginAreas;
use App\Domain\Plugins\Contributions\ContributionsValidator;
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
use Tests\Fixtures\Plugins\Placard\PlacardArea;
use Tests\Fixtures\Plugins\PluginFixtures;

uses(RefreshDatabase::class);

foreach (glob(dirname(__DIR__, 3).'/Fixtures/plugins/placard/src/*.php') ?: [] as $file) {
    require_once $file;
}

/** The placard fixture with a several-person field and a single-person field on the ad form. */
function peoplePlacard(): void
{
    $withPeople = function (array $node) use (&$withPeople): array {
        $node = array_map(fn (mixed $child): mixed => is_array($child) ? $withPeople($child) : $child, $node);

        if (array_is_list($node)) {
            foreach ($node as $index => $child) {
                if (is_array($child) && ($child['key'] ?? null) === 'terms') {
                    array_splice($node, $index + 1, 0, [
                        ['key' => 'authors', 'type' => 'person', 'label' => 'Authors', 'description' => 'Who rotates through this ad.', 'multiple' => true],
                        ['key' => 'editor', 'type' => 'person', 'label' => 'Editor', 'description' => 'Who to ask.'],
                    ]);

                    break;
                }
            }
        }

        return $node;
    };
    $manifest = $withPeople(PluginFixtures::manifest('placard'));
    PluginFixtures::use(PluginFixtures::copy('placard', $manifest));
    app(PluginRegistry::class)->flush();
    app(EnablePlugin::class)->execute(new EnablePluginInput('tests/placard', $manifest['version'], $manifest['capabilities'], [], [], null));
    app(PluginLoader::class)->load();
}

/** A declared person field, filled with the keys DeclaredArea gives. @return array<string, mixed> */
function personField(array $over): array
{
    return array_merge([
        'key' => 'authors', 'type' => 'person', 'label' => 'Authors', 'description' => '', 'required' => false,
        'default' => null, 'options' => [], 'min' => null, 'max' => null, 'maxLength' => null, 'taxonomy' => null, 'storeAs' => null,
        'choices' => null, 'fields' => [], 'minItems' => 0, 'maxItems' => 20, 'itemLabel' => '', 'itemTitle' => null,
        'visibleWhen' => [], 'scripts' => false, 'multiple' => true,
    ], $over);
}

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
    app()->instance(Elevation::class, new OperatorElevation);
    app()->instance(LoadedPlugins::class, new LoadedPlugins);
    PlacardArea::reset();
    $this->editor = User::factory()->create()->assignRole('editor');
    peoplePlacard();
    $this->plugin = app(PluginAreas::class)->find('placard');
    $this->ad = [
        'name' => 'Sponsor banner',
        'location' => 'after_paragraph',
        'paragraph' => '3',
        'versions' => [['label' => 'Wide', 'code' => '<div>Ad</div>', 'weight' => '2']],
        'types' => ['post'],
        'terms' => [],
        'region' => 'footer',
        'authors' => [],
        'editor' => '',
    ];
    $this->save = fn (array $values, ?string $id = null): array => app(SavePluginRecord::class)
        ->execute(new SavePluginRecordInput('placard', 'ad', $id, $values, (string) $this->editor->id));
});

afterEach(function (): void {
    PlacardArea::reset();
    PluginFixtures::forget();
});

it('accepts a several-person field in an area form, and keeps a single one as it was', function (): void {
    $contributes = PluginFixtures::manifest('placard')['contributes'];
    $area = $contributes['area'];
    $area['records'][0]['sections'][0]['fields'][] = ['key' => 'authors', 'type' => 'person', 'label' => 'Authors', 'multiple' => true];
    $area['records'][0]['sections'][0]['fields'][] = ['key' => 'editor', 'type' => 'person', 'label' => 'Editor'];

    expect(app(ContributionsValidator::class)->errors([...$contributes, 'area' => $area], '1.0.0', ['jobs']))->toBe([])
        ->and(in_array('person', AreaValidator::FIELD_TYPES, true))->toBeTrue();

    $declared = DeclaredArea::from($area);
    $authors = collect($declared->fields('ad'))->firstWhere('key', 'authors');
    $editor = collect($declared->fields('ad'))->firstWhere('key', 'editor');

    expect($authors['type'])->toBe('person')
        ->and($authors['multiple'])->toBeTrue()
        ->and($editor['multiple'])->toBeFalse()
        ->and(AreaForms::empty($authors))->toBe([])
        ->and(AreaForms::empty($editor))->toBe('');
});

it('stores several chosen people in the order chosen, without repeats, and the plugin receives the list', function (): void {
    $first = User::factory()->create()->assignRole('author');
    $second = User::factory()->create()->assignRole('author');

    $saved = ($this->save)([
        ...$this->ad,
        'authors' => [(string) $second->id, (string) $first->id, (string) $second->id],
        'editor' => (string) $first->id,
    ]);

    $values = PlacardArea::$calls[0][1][2];

    expect($saved['changed'])->toBeTrue()
        ->and($values['authors'])->toBe([(string) $second->id, (string) $first->id])
        ->and($values['editor'])->toBe((string) $first->id);
});

it('refuses an account that can’t write, or has none, writing nothing', function (Closure $pick): void {
    expect(fn () => ($this->save)([...$this->ad, 'authors' => $pick()]))->toThrow(ValidationException::class);
    expect(DB::table('placard_ads')->count())->toBe(0);
})->with([
    'someone with no role' => [fn (): array => [(string) User::factory()->create()->id]],
    'an account with no person' => [fn (): array => ['999999']],
    'one of several who can’t write' => [fn (): array => [
        (string) User::factory()->create()->assignRole('author')->id,
        (string) User::factory()->create()->id,
    ]],
    'a single account for a list' => [fn (): string => (string) User::factory()->create()->assignRole('author')->id],
]);

it('draws a several-person field as a choice of the people who may write', function (): void {
    $writer = User::factory()->create(['name' => 'Wren Writer'])->assignRole('author');

    $form = app(PluginRecordForm::class)->find($this->plugin, 'ad', null, (string) $this->editor->id);
    $authors = collect($form['sections'])->flatMap(fn (array $section): array => $section['fields'])->firstWhere('key', 'authors');
    $editor = collect($form['sections'])->flatMap(fn (array $section): array => $section['fields'])->firstWhere('key', 'editor');

    expect($authors['type'])->toBe('person')
        ->and($authors['multiple'])->toBeTrue()
        ->and(collect($authors['people'])->pluck('value'))->toContain((string) $writer->id)
        ->and($editor['multiple'])->toBeFalse()
        ->and($form['values']['authors'])->toBe([])
        ->and($form['values']['editor'])->toBe('');
});

it('drops an account that is gone from the list the form shows, and says how many', function (): void {
    $writer = User::factory()->create()->assignRole('author');
    $id = (string) DB::table('placard_ads')->insertGetId([
        'name' => 'Stale authors',
        'status' => 'active',
        'impressions' => 0,
        'data' => json_encode([
            'location' => 'between_items',
            'versions' => [['label' => 'Wide', 'code' => '<div>Ad</div>', 'weight' => 1]],
            'types' => [],
            'terms' => [],
            'authors' => [(string) $writer->id, '999999'],
            'editor' => '',
        ]),
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $form = app(PluginRecordForm::class)->find($this->plugin, 'ad', $id, (string) $this->editor->id);
    $authors = collect($form['sections'])->flatMap(fn (array $section): array => $section['fields'])->firstWhere('key', 'authors');

    expect($form['values']['authors'])->toBe([(string) $writer->id])
        ->and($authors['removed'])->toBe(1);
});

it('keeps account IDs in order when AreaForms validates a several-person field', function (): void {
    $first = User::factory()->create()->assignRole('author');
    $second = User::factory()->create()->assignRole('author');

    expect(AreaForms::validated(
        [personField([]), personField(['key' => 'editor', 'label' => 'Editor', 'multiple' => false])],
        ['authors' => [(string) $second->id, (string) $first->id], 'editor' => (string) $first->id],
    ))->toBe([
        'authors' => [(string) $second->id, (string) $first->id],
        'editor' => (string) $first->id,
    ]);
});

/** An ad stored with this single person as its editor, by its ID. */
function adWithEditor(string $editor): string
{
    return (string) DB::table('placard_ads')->insertGetId([
        'name' => 'Held editor',
        'status' => 'active',
        'impressions' => 0,
        'data' => json_encode([
            'location' => 'between_items',
            'versions' => [['label' => 'Wide', 'code' => '<div>Ad</div>', 'weight' => 1]],
            'types' => [],
            'terms' => [],
            'authors' => [],
            'editor' => $editor,
        ]),
        'created_at' => now(),
        'updated_at' => now(),
    ]);
}

it('refuses a single person who can’t write, writing nothing', function (Closure $pick): void {
    expect(fn () => ($this->save)([...$this->ad, 'editor' => $pick()]))->toThrow(ValidationException::class);
    expect(DB::table('placard_ads')->count())->toBe(0);
})->with([
    'someone with no role' => [fn (): string => (string) User::factory()->create()->id],
    'a suspended writer' => [fn (): string => (string) User::factory()->create(['suspended_at' => now()])->assignRole('author')->id],
]);

it('saves a stored single person unchanged after they stopped writing', function (): void {
    $writer = User::factory()->create()->assignRole('author');
    $id = adWithEditor((string) $writer->id);
    $writer->syncRoles([]);

    $saved = ($this->save)([...$this->ad, 'editor' => (string) $writer->id], $id);

    expect($saved['changed'])->toBeTrue()
        ->and(collect(PlacardArea::$calls)->firstWhere(0, 'save')[1][2]['editor'])->toBe((string) $writer->id);
});

it('never shows the name of an account outside the writers list when a record is reopened', function (): void {
    $writer = User::factory()->create(['name' => 'Wren Writer'])->assignRole('author');
    $outsider = User::factory()->create(['name' => 'Olive Outsider']);
    $id = adWithEditor((string) $writer->id);

    expect(fn () => ($this->save)([...$this->ad, 'editor' => (string) $outsider->id], $id))->toThrow(ValidationException::class);

    $form = app(PluginRecordForm::class)->find($this->plugin, 'ad', $id, (string) $this->editor->id);
    $people = collect($form['sections'])->flatMap(fn (array $section): array => $section['fields'])
        ->whereIn('key', ['authors', 'editor'])->flatMap(fn (array $field): array => $field['people']);

    expect($form['values']['editor'])->toBe((string) $writer->id)
        ->and($people->pluck('label'))->not->toContain('Olive Outsider')
        ->and($people->pluck('value'))->not->toContain((string) $outsider->id)
        ->and($people->pluck('label'))->toContain('Wren Writer');
});

it('refuses a person field inside a repeater, in a plain sentence', function (bool $multiple): void {
    $field = ['key' => 'authors', 'type' => 'person', 'label' => 'Authors', 'multiple' => $multiple];

    expect(app(AreaValidator::class)->fieldErrors($field, [], false))
        ->toContain('A person field can’t go inside a repeater; put it in the form itself.')
        ->and(app(AreaValidator::class)->fieldErrors($field, [], true))->toBe([]);
})->with(['one person' => [false], 'several people' => [true]]);

it('shows a single person whose account is gone as nobody chosen, so a save doesn’t send their ID', function (): void {
    $id = adWithEditor('999999');

    $form = app(PluginRecordForm::class)->find($this->plugin, 'ad', $id, (string) $this->editor->id);
    $editor = collect($form['sections'])->flatMap(fn (array $section): array => $section['fields'])->firstWhere('key', 'editor');

    expect($form['values']['editor'])->toBe('')
        ->and(collect($editor['people'])->pluck('value'))->not->toContain('999999');
});

it('reads who may write once for a form, however many person fields it has', function (): void {
    User::factory()->create()->assignRole('author');
    $asked = 0;
    DB::listen(function ($query) use (&$asked): void {
        if (str_contains($query->sql, 'suspended_at') && str_contains($query->sql, 'order by "name"')) {
            $asked++;
        }
    });

    app(PluginRecordForm::class)->find($this->plugin, 'ad', null, (string) $this->editor->id);

    expect($asked)->toBe(1);
});
