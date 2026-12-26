<?php

declare(strict_types=1);

use App\Domain\Contents\Models\Content;
use App\Domain\Plugins\Contributions\ContributionsValidator;
use App\Domain\Plugins\LoadedPlugins;
use App\Domain\Plugins\Operations\EnablePlugin;
use App\Domain\Plugins\Operations\Input\EnablePluginInput;
use App\Domain\Plugins\PluginLoader;
use App\Domain\Support\Security\Elevation;
use App\Domain\Support\Security\OperatorElevation;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Teme\Contracts\Admin\Part;
use Teme\Contracts\Admin\PartBar;
use Teme\Contracts\Admin\PartButton;
use Tests\Fixtures\Plugins\Mapper\MapperArea;
use Tests\Fixtures\Plugins\PluginFixtures;

uses(RefreshDatabase::class);

foreach (glob(dirname(__DIR__, 3).'/Fixtures/plugins/mapper/src/*.php') ?: [] as $file) {
    require_once $file;
}

/*
 * A page a plugin draws from Teme's ready-made parts (issues 1785, 1786 and
 * 1787): what it is given when it opens, what a button does, and what is left
 * out when a plugin gives something that can't be drawn.
 */
beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
    app()->instance(Elevation::class, new OperatorElevation);
    app()->instance(LoadedPlugins::class, new LoadedPlugins);
    MapperArea::reset();
    $this->admin = User::factory()->create()->assignRole('administrator');
    $this->editor = User::factory()->create()->assignRole('editor');
    $this->author = User::factory()->create()->assignRole('author');
    PluginFixtures::use('mapper');
    app(EnablePlugin::class)->execute(new EnablePluginInput('tests/mapper', '1.0.0', ['jobs'], [], [], null));
    app(PluginLoader::class)->load();

    $this->open = fn (string $page = 'map') => $this->actingAs($this->editor)->get(route('plugins.area.show', ['code' => 'mapper', 'page' => $page]))->assertOk();
    $this->press = fn (User $person, string $action, string $value = '', string $page = 'map') => $this->actingAs($person)
        ->post(route('plugins.area.press', ['code' => 'mapper', 'page' => $page]), ['action' => $action, 'value' => $value]);
    /** @return list<array<string, mixed>> what the page draws when the plugin gives these */
    $this->drawn = function (array $parts): array {
        MapperArea::$parts = fn (string $page): array => $parts;

        return ($this->open)()->viewData('page')['props']['parts']['list'];
    };
});

afterEach(function (): void {
    MapperArea::reset();
    PluginFixtures::forget();
});

it('shows what the plugin gives now, and only the blocks it placed', function (): void {
    ($this->open)()->assertInertia(fn (Assert $page) => $page
        ->component('plugins/area')
        ->where('parts.failed', null)
        ->where('parts.list.0.kind', 'nothing-yet')
        ->where('parts.list.0.button', ['label' => 'Scan site', 'href' => null, 'action' => 'scan', 'value' => '', 'question' => '', 'explanation' => ''])
        ->where('parts.list.1.inside.0.parts.0.text', 'It never changes your articles.')
        ->where('blocks', [])
        // No figures on it yet, so no period to choose.
        ->where('period', null));

    ($this->press)($this->editor, 'scan')->assertRedirect(route('plugins.area.show', ['code' => 'mapper', 'page' => 'map']));

    ($this->open)()->assertInertia(fn (Assert $page) => $page
        ->where('parts.list.0.title', 'Scanned just now')
        ->has('period.id')
        ->where('parts.list.0.button.question', 'Forget the scan?')
        ->where('parts.list.1', ['kind' => 'block', 'id' => 'totals'])
        ->where('parts.list.2.inside.0.parts.0.bars.0', ['label' => 'Another article links to it', 'value' => 92, 'outOf' => 100, 'shown' => '92%'])
        ->where('parts.list.2.inside.1.parts.1.src', fn (string $src): bool => str_starts_with($src, '/admin/_plugins/mapper/images/map.svg?v='))
        ->has('blocks', 2)
        ->loadDeferredProps('block_totals', fn (Assert $loaded) => $loaded->where('block_totals.items.0.value', 148)));

    expect(MapperArea::$pressed)->toBe([['map', 'scan', '']]);
});

it('opens another of the plugin’s pages, and an item for someone who may edit it', function (): void {
    ($this->open)('explore')->assertInertia(fn (Assert $page) => $page->where('parts.list.0.button.href', '/admin/plugin/mapper/map'));

    $item = Content::factory()->create();
    MapperArea::$item = (string) $item->id;
    ($this->press)($this->editor, 'scan');

    ($this->open)('explore')->assertInertia(fn (Assert $page) => $page
        ->where('parts.list.1.inside.1.parts.0.values.0.href', route('content.edit', ['content' => $item->id], false))
        ->where('parts.list.1.inside.1.parts.0.values.1.href', null));

    MapperArea::$item = 'nothing';
    ($this->open)('explore')->assertInertia(fn (Assert $page) => $page->where('parts.list.1.inside.1.parts.0.values.0', ['name' => '2 Dec', 'value' => 'Harmattan skin care', 'href' => null]));
});

it('lets only whoever may open the area press a button, and only one a page could have', function (): void {
    ($this->press)($this->author, 'scan')->assertForbidden();
    ($this->press)($this->editor, 'Not An Action')->assertRedirect();
    ($this->press)($this->editor, 'scan', str_repeat('a', 192))->assertRedirect();
    ($this->press)($this->editor, 'scan', page: 'nowhere')->assertRedirect();

    expect(MapperArea::$pressed)->toBe([]);

    ($this->press)($this->editor, 'unknown', '7')->assertRedirect();
    expect(MapperArea::$pressed)->toBe([['map', 'unknown', '7']]);
});

it('says so when the plugin can’t say what the page shows, and draws the frame around it', function (): void {
    MapperArea::$parts = fn (string $page): array => throw new RuntimeException('The map is gone.');

    ($this->open)()->assertInertia(fn (Assert $page) => $page
        ->where('parts.failed', 'This part of Mapper couldn’t be shown this time.')
        ->where('plugin.name', 'Mapper'));
});

it('leaves out what it can’t draw, and draws the rest', function (): void {
    $drawn = ($this->drawn)([
        'words',
        Part::heading(''),
        Part::block('nothing'),
        Part::block('totals'),
        Part::block('totals'),
        Part::picture('images/other.svg', 'Not named in the manifest'),
        // Nothing that holds others stands in another that does.
        Part::fold('Outer', Part::small('Kept'), Part::fold('Inner', Part::small('Gone'))),
        // A button that leads nowhere goes; its words stay.
        Part::text('Words', 'Here', PartButton::open('Go', 'nowhere')),
        Part::bars('Bars', new PartBar('None', 1, 0), new PartBar('Too much', 30, 20)),
    ]);

    expect(array_column($drawn, 'kind'))->toBe(['block', 'fold', 'text', 'bars'])
        ->and(array_column($drawn[1]['inside'][0]['parts'], 'text'))->toBe(['Kept'])
        ->and($drawn[2]['button'])->toBeNull()
        ->and($drawn[3]['bars'])->toBe([['label' => 'Too much', 'value' => 20.0, 'outOf' => 20.0, 'shown' => '100%']]);
});

it('shortens long words, reads no markup, and stops at forty parts', function (): void {
    $drawn = ($this->drawn)([Part::heading(str_repeat('a', 200), "One\u{202E}two\n<b>three</b>"), ...array_fill(0, 45, Part::small('More'))]);

    expect($drawn)->toHaveCount(40)
        ->and(mb_strlen($drawn[0]['title']))->toBe(120)
        ->and($drawn[0]['text'])->toBe('One two <b>three</b>');
});

it('refuses parts Teme couldn’t arrange, as the plugin makes them', function (Closure $make): void {
    expect($make)->toThrow(InvalidArgumentException::class);
})->with([
    'one column' => [fn (): Part => Part::sideBySide([Part::small('One')])],
    'four columns' => [fn (): Part => Part::sideBySide([], [], [], [])],
    'one tab' => [fn (): Part => Part::tabs('One', ['One' => []])],
    'no bars' => [fn (): Part => Part::bars('None')],
    'no values' => [fn (): Part => Part::values('None', [])],
    'an empty fold' => [fn (): Part => Part::fold('None')],
]);

it('takes a page of parts with no blocks, and refuses parts and pictures it can’t use', function (array $page, string $why): void {
    $contributes = PluginFixtures::manifest('mapper')['contributes'];
    $contributes['area']['pages'][1] = ['id' => 'explore', 'label' => 'Explore', ...$page];
    $errors = implode(' ', app(ContributionsValidator::class)->errors($contributes, '1.0.0'));

    $why === '' ? expect($errors)->toBe('') : expect($errors)->toContain($why);
})->with([
    'parts alone' => [['parts' => 'plugin'], ''],
    'with a picture' => [['parts' => 'plugin', 'pictures' => ['images/map.svg']], ''],
    'other words' => [['parts' => 'mine'], 'can only be "plugin"'],
    'a picture outside the plugin' => [['parts' => 'plugin', 'pictures' => ['../map.svg']], 'up to 10 pictures'],
    'pictures without parts' => [['blocks' => [['type' => 'notice', 'id' => 'hello', 'text' => 'Hello']], 'pictures' => ['a.png']], 'up to 10 pictures'],
    'nothing' => [[], '1 to 8 blocks'],
]);
