<?php

declare(strict_types=1);

use App\Domain\Plugins\Contributions\ContributionsValidator;
use App\Domain\Plugins\Layout\FormLayout;
use App\Domain\Plugins\LoadedPlugins;
use App\Domain\Plugins\Operations\EnablePlugin;
use App\Domain\Plugins\Operations\Input\EnablePluginInput;
use App\Domain\Plugins\PluginLoader;
use App\Domain\Support\Security\Elevation;
use App\Domain\Support\Security\OperatorElevation;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Fixtures\Plugins\PluginFixtures;
use Tests\Fixtures\Plugins\Stylist\Stylist;

uses(RefreshDatabase::class);

foreach (glob(dirname(__DIR__, 3).'/Fixtures/plugins/stylist/src/*.php') ?: [] as $file) {
    require_once $file;
}

/*
 * How a plugin's fields look on the forms Teme draws (issue 1784): what a
 * manifest may ask, what the screens are given, the button beside a field, the
 * pictures, and the switch in a table's row.
 */
beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
    app()->instance(Elevation::class, new OperatorElevation);
    app()->instance(LoadedPlugins::class, new LoadedPlugins);
    Stylist::$asked = [];
    $this->admin = User::factory()->create()->assignRole('administrator');
    $this->editor = User::factory()->create()->assignRole('editor');

    $this->start = function (): void {
        PluginFixtures::use('stylist');
        app(EnablePlugin::class)->execute(new EnablePluginInput('tests/stylist', '1.0.0', ['admin.code'], [], [], null));
        app(PluginLoader::class)->load();
    };

    $this->press = fn (User $person, string $form, string $field, array $values = []) => $this->actingAs($person)
        ->postJson(route('plugins.field-button', ['code' => 'stylist']), ['form' => $form, 'field' => $field, 'values' => $values]);
});

afterEach(function (): void {
    PluginFixtures::forget();
});

it('gives the settings form each field’s layout, with the plugin’s own parts and pictures', function (): void {
    ($this->start)();

    $this->actingAs($this->admin)->get(route('plugins.area.settings', ['code' => 'stylist']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('fields.0.layout.help', "Keep it short.\nA phone shows about forty letters on one line.")
            ->where('fields.0.layout.width', null)
            ->where('fields.1.layout.width', 'half')
            ->where('fields.1.layout.look', 'buttons')
            ->where('fields.2.layout.look', 'slider')
            ->where('fields.3.layout.above.0.kind', 'line')
            ->where('fields.3.layout.above.1.label', 'Where it stands')
            ->where('fields.3.layout.pictures.top', fn (string $url): bool => str_starts_with($url, '/admin/_plugins/stylist/images/top.svg?v='))
            ->where('fields.4.layout.control.id', 'stars')
            ->where('fields.4.layout.control.script', fn (string $url): bool => str_starts_with($url, '/admin/_plugins/stylist/dist/stars.js?v='))
            ->where('fields.8.layout.button', 'Test it')
            ->where('fields.9.layout', null)
            // What the plugin calls one of them, for the Add button (issue 1791).
            ->where('fields.9.itemLabel', 'Partner')
            ->where('fields.9.fields.1.layout.button', 'Look it up')
            ->where('panels.0.preview.id', 'sample')
            ->missing('panels.1.preview'));
});

it('gives a record’s form the same, with its side column and its preview, to whoever may open the area', function (): void {
    ($this->start)();

    $this->actingAs($this->editor)->get(route('plugins.area.new', ['code' => 'stylist', 'record' => 'banner']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('sections.0.side', false)
            ->where('sections.0.preview.id', 'banner-sample')
            ->where('sections.0.fields.0.layout.width', 'half')
            ->where('sections.1.side', true)
            ->where('sections.1.preview', null)
            ->where('sections.1.fields.1.layout.control.id', 'weight'));

    // The parts' data are asked for with the same right; the settings' own part is not theirs.
    $this->getJson(route('plugins.page.data', ['code' => 'stylist', 'page' => 'weight']))->assertOk();
    $this->getJson(route('plugins.page.data', ['code' => 'stylist', 'page' => 'stars']))->assertForbidden();
});

it('serves a form’s pictures and no other file of the package', function (): void {
    ($this->start)();

    $response = $this->actingAs($this->admin)->get('/admin/_plugins/stylist/images/top.svg');
    $response->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');

    expect($response->headers->get('Content-Type'))->toContain('image/svg+xml')
        ->and($response->headers->all('content-security-policy')[1])->toContain('sandbox');

    $this->get('/admin/_plugins/stylist/composer.json')->assertNotFound();
    $this->get('/admin/_plugins/stylist/images/../teme-plugin.json')->assertNotFound();
});

it('gives a button what is typed, and shows its answer as plain text', function (): void {
    ($this->start)();

    ($this->press)($this->admin, 'settings', 'api_key', ['account' => 'Ada', 'api_key' => 'abc'])
        ->assertOk()->assertExactJson(['good' => true, 'text' => 'Connected as Ada.']);

    expect(Stylist::$asked)->toBe([['form' => 'settings', 'field' => 'api_key', 'values' => ['account' => 'Ada', 'api_key' => 'abc'], 'person' => (string) $this->admin->id]])
        ->and(DB::table('settings')->where('group_key', 'plugin.stylist')->exists())->toBeFalse();

    ($this->press)($this->admin, 'settings', 'api_key')->assertExactJson(['good' => false, 'text' => 'Type a key first.']);
    ($this->press)($this->admin, 'settings', 'partners.kind', ['name' => 'Ada', 'kind' => 'shop'])->assertExactJson(['good' => true, 'text' => 'Found the shop Ada.']);
    ($this->press)($this->admin, 'settings', 'api_key', ['api_key' => 'broken'])->assertExactJson(['good' => false, 'text' => 'The plugin couldn’t answer. Try again.']);
});

it('lets only a person who may change the form press its buttons, and only a declared one', function (): void {
    ($this->start)();

    ($this->press)($this->editor, 'settings', 'api_key', ['api_key' => 'abc'])->assertForbidden();
    ($this->press)($this->editor, 'banner', 'words', ['words' => 'two words'])->assertExactJson(['good' => true, 'text' => '2 words.']);
    ($this->press)(User::factory()->create()->assignRole('author'), 'banner', 'words')->assertForbidden();
    ($this->press)($this->admin, 'nothing', 'words')->assertForbidden();
    ($this->press)($this->admin, 'settings', 'words')->assertUnprocessable();
    ($this->press)($this->admin, 'settings', 'api_key', ['words' => str_repeat('a', 270_000)])->assertUnprocessable();

    expect(Stylist::$asked)->toHaveCount(1);
});

it('gives a table’s switch as on or off, which the row’s own actions flip', function (): void {
    ($this->start)();
    DB::table('stylist_banners')->insert([['name' => 'Spring', 'live' => true], ['name' => 'Winter', 'live' => false]]);

    $this->actingAs($this->editor)->get(route('plugins.area.show', ['code' => 'stylist']))
        ->assertInertia(fn (Assert $page) => $page->loadDeferredProps('block_banners', fn (Assert $loaded) => $loaded
            ->where('block_banners.rows.0.cells.live', ['kind' => 'switch', 'value' => 1])
            ->where('block_banners.rows.1.cells.live', ['kind' => 'switch', 'value' => 0])));

    $winter = (string) DB::table('stylist_banners')->where('name', 'Winter')->value('id');
    $this->post(route('plugins.area.act', ['code' => 'stylist', 'record' => 'banner']), ['action' => 'enable', 'ids' => [$winter]])->assertRedirect();

    expect(DB::table('stylist_banners')->where('live', true)->count())->toBe(2);
});

it('accepts the whole of the sample plugin', function (): void {
    expect(FormLayout::errors(PluginFixtures::manifest('stylist')['contributes']))->toBe([])
        ->and(app(ContributionsValidator::class)->errors(PluginFixtures::manifest('stylist')['contributes'], '1.0.0'))->toBe([]);
});

it('refuses a layout Teme can’t draw, saying why', function (array $field, string $why): void {
    $errors = FormLayout::errors(['settings' => [['key' => 'one', 'type' => 'text', ...$field]]]);

    expect($errors)->toHaveCount(1)
        ->and($errors[0])->toContain($why);
})->with([
    'not an object' => [['layout' => 'half'], 'must be an object'],
    'an unknown word' => [['layout' => ['colour' => 'red']], 'can’t have colour'],
    'a width of its own' => [['layout' => ['width' => 'quarter']], 'half or third'],
    'too long a help' => [['layout' => ['help' => str_repeat('a', 601)]], '1 to 600'],
    'an unknown look' => [['layout' => ['look' => 'wheel']], 'buttons, pictures or slider'],
    'buttons for a text' => [['layout' => ['look' => 'buttons']], 'only a select with its own options'],
    'a slider with no end' => [['type' => 'number', 'min' => 1, 'layout' => ['look' => 'slider']], 'a min and a larger max'],
    'pictures with one missing' => [['type' => 'select', 'options' => ['a' => 'A', 'b' => 'B'], 'layout' => ['look' => 'pictures', 'pictures' => ['a' => 'a.svg']]], 'a picture for each'],
    'a picture outside the plugin' => [['type' => 'select', 'options' => ['a' => 'A'], 'layout' => ['look' => 'pictures', 'pictures' => ['a' => '../a.svg']]], 'a picture for each'],
    'pictures nobody sees' => [['layout' => ['pictures' => ['a' => 'a.svg']]], 'only the look pictures shows'],
    'nothing above' => [['layout' => ['above' => []]], 'a list of 1 to 4'],
    'an unknown thing above' => [['layout' => ['above' => [['kind' => 'video']]]], 'a heading with a label'],
    'a picture with no words' => [['layout' => ['above' => [['kind' => 'picture', 'image' => 'a.png']]]], 'a heading with a label'],
    'a button with no label' => [['layout' => ['button' => []]], 'needs a label'],
    'a control that is no page' => [['layout' => ['control' => 'stars']], 'place is form-field'],
    'a repeater with a width' => [['type' => 'repeater', 'layout' => ['width' => 'half']], 'can only have above'],
]);

it('refuses a control for a secret, a preview that is no preview, and a form that is all side', function (): void {
    $pages = [['id' => 'stars', 'place' => 'form-field'], ['id' => 'sample', 'place' => 'form-preview']];

    expect(FormLayout::errors(['pages' => $pages, 'settings' => [['key' => 'key', 'type' => 'secret', 'layout' => ['control' => 'stars']]]])[0])->toContain('can’t have a control')
        ->and(FormLayout::errors(['pages' => $pages, 'settingsSections' => [['id' => 'look', 'preview' => 'stars']]])[0])->toContain('place is form-preview')
        ->and(FormLayout::errors(['pages' => $pages, 'area' => ['records' => [['id' => 'ad', 'sections' => [['id' => 'one', 'side' => true]]]]]])[0])->toContain('isn’t at the side')
        ->and(FormLayout::errors(['pages' => $pages, 'area' => ['records' => [['id' => 'ad', 'sections' => [['id' => 'one'], ['id' => 'two', 'side' => true, 'preview' => 'sample']]]]]])[0])->toContain('no room for a preview');
});

it('refuses a switch with nothing to run, and one in place of the row’s name', function (array $columns, array $actions, string $why): void {
    $contributes = PluginFixtures::manifest('stylist')['contributes'];
    $contributes['area']['pages'][0]['blocks'][0]['columns'] = $columns;
    $contributes['area']['pages'][0]['blocks'][0]['rowActions'] = $actions;

    expect(implode(' ', app(ContributionsValidator::class)->errors($contributes, '1.0.0')))->toContain($why);
})->with([
    'no actions' => [[['id' => 'name', 'label' => 'Name', 'kind' => 'text'], ['id' => 'live', 'label' => 'On', 'kind' => 'switch']], ['edit'], 'needs enable and disable'],
    'first' => [[['id' => 'live', 'label' => 'On', 'kind' => 'switch']], ['enable', 'disable'], 'can’t be a switch'],
]);
