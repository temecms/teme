<?php

/**
 * An area with its pages at the side, records only for reading, and a list
 * column of several counts (issues 1185, 1186 and 1187).
 *
 * @package Teme
 * @since   next
 * @license MIT
 */

declare(strict_types=1);

use App\Domain\Plugins\Columns\PluginColumns;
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
use Teme\Contracts\Lists\Cell;
use Teme\Contracts\Lists\CellPart;
use Teme\Contracts\Lists\ListRow;
use Tests\Fixtures\Plugins\PluginFixtures;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
    $this->editor = User::factory()->create()->assignRole('editor');
    app()->instance(Elevation::class, new OperatorElevation);
    app()->instance(LoadedPlugins::class, new LoadedPlugins);
    PluginFixtures::use('linkbook');
    $manifest = PluginFixtures::manifest('linkbook');
    app(EnablePlugin::class)->execute(new EnablePluginInput('tests/linkbook', $manifest['version'], $manifest['capabilities'], [], [], null));
    app(PluginLoader::class)->load();

    $this->errors = function (Closure $change): array {
        $contributes = PluginFixtures::manifest('linkbook')['contributes'];
        $contributes['area'] = $change($contributes['area']);

        return app(ContributionsValidator::class)->errors($contributes, '1.0.0', ['content.read']);
    };
});

afterEach(fn () => PluginFixtures::forget());

it('sends the area’s pages with their headings, and the menu section it is in', function (): void {
    $this->actingAs($this->editor)->get('/admin/plugin/linkbook/report')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('area.navigation', 'sidebar')
        ->where('area.section', 'content')
        ->where('tabs.0.group', null)
        ->where('tabs.4.group', 'More')
        ->where('blocks.0.add', false)
        ->where('blocks.0.readOnly', true));
});

it('opens a report to read, with the area’s pages beside it', function (): void {
    $this->actingAs($this->editor)->get('/admin/plugin/linkbook/records/post/p1')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('readOnly', true)
        ->where('deletable', false)
        ->where('title', 'Feeding roses in spring')
        ->where('tabs.1.current', true)
        ->loadDeferredProps('counts', fn (Assert $reload) => $reload->where('counts.broken', 2)));
});

it('never lets a report be added to, saved or acted on, whatever is posted', function (): void {
    $this->actingAs($this->editor);

    $this->get('/admin/plugin/linkbook/records/post')->assertNotFound();
    $this->post(route('plugins.area.save', ['code' => 'linkbook', 'record' => 'post', 'id' => 'p1']), ['values' => ['title' => 'Changed']])->assertForbidden();
    $this->post(route('plugins.area.act', ['code' => 'linkbook', 'record' => 'post']), ['action' => 'delete', 'ids' => ['p1'], 'confirmed' => true])->assertForbidden();
});

it('refuses a report whose tables write, or that keeps a secret or travels in a settings file', function (): void {
    expect(($this->errors)(fn (array $area): array => $area))->toBe([]);

    foreach ([['rowActions', ['edit', 'delete']], ['bulkActions', ['enable']], ['add', true]] as [$key, $value]) {
        expect(($this->errors)(function (array $area) use ($key, $value): array {
            $area['pages'][1]['blocks'][0][$key] = $value;

            return $area;
        }))->toContain('A table of a record that is only for reading can’t offer Add, Duplicate, Enable, Disable or Delete.');
    }

    expect(($this->errors)(function (array $area): array {
        $area['records'][0]['sections'][0]['fields'][] = ['key' => 'token', 'type' => 'secret', 'label' => 'Token'];

        return $area;
    }))->toContain('A record that is only for reading can’t have transfer or a secret field.');
});

it('groups pages, and takes more than eight, only at the side', function (): void {
    $more = function (array $area): array {
        $area['pages'] = array_map(fn (int $n): array => [...$area['pages'][0], 'id' => "page-{$n}", 'group' => 'All'], range(1, 16));
        unset($area['records']);

        return $area;
    };

    expect(($this->errors)($more))->toBe([])
        ->and(($this->errors)(fn (array $area): array => [...$more($area), 'navigation' => 'tabs']))->toContain('An area needs 1 to 8 pages.')
        ->and(($this->errors)(fn (array $area): array => [...$area, 'navigation' => 'tabs']))->toContain('Only an area whose navigation is sidebar groups its pages.')
        ->and(($this->errors)(fn (array $area): array => [...$area, 'navigation' => 'wheel']))->toContain('An area’s navigation must be tabs, sidebar or menu.');
});

it('answers a grouped cell’s parts, each opening a record only for someone who may open the area', function (): void {
    $rows = [new ListRow('01arz3ndektsv4rrffq69g5fav', 'published', null, '2026-12-01T08:12:00+00:00')];
    $cell = fn (): array => app(PluginColumns::class)->cells('post', ['plugin:linkbook:links'], $rows)->values['plugin:linkbook:links']['01arz3ndektsv4rrffq69g5fav'];

    $this->actingAs($this->editor);

    expect($cell())->toBe(['kind' => 'group', 'parts' => [
        ['count' => 12, 'icon' => 'arrow-down-left', 'label' => '12 links in from other posts', 'tone' => 'ok', 'href' => '/admin/plugin/linkbook/records/post/01arz3ndektsv4rrffq69g5fav'],
        // The area has no such record, so it opens nothing.
        ['count' => 0, 'icon' => 'arrow-up-right', 'label' => '0 links out to other posts', 'tone' => 'danger', 'href' => null],
        ['count' => null, 'icon' => 'triangle-alert', 'label' => 'No link leads out of this post', 'tone' => 'warn', 'href' => null],
    ]]);

    $this->actingAs(User::factory()->create()->assignRole('author'));

    expect($cell()['parts'][0]['href'])->toBeNull();
});

it('refuses a grouped cell or a part that can’t be drawn', function (Closure $make): void {
    expect($make)->toThrow(InvalidArgumentException::class);
})->with([
    'no part' => [fn () => Cell::group()],
    'six parts' => [fn () => Cell::group(...array_fill(0, 6, CellPart::icon('link', 'A link')))],
    'an icon core doesn’t have' => [fn () => CellPart::icon('dragon', 'A dragon')],
    'a tone core doesn’t have' => [fn () => CellPart::count(1, 'link', 'One link', 'loud')],
    'no label' => [fn () => CellPart::icon('link', ' ')],
    'a count below nothing' => [fn () => CellPart::count(-1, 'link', 'Fewer')],
    'no record ID' => [fn () => CellPart::icon('link', 'A link')->opens('post', '')],
]);

it('lists the area’s pages under its entry in the menu, when it asks for that', function (): void {
    $manifest = PluginFixtures::manifest('linkbook');
    $children = fn (): array => collect($this->actingAs($this->editor)->get('/admin/plugin/linkbook')->viewData('page')['props']['nav'])
        ->firstWhere('key', 'plugin.linkbook')['children'];

    expect($children())->toBe([]);

    $manifest['contributes']['area']['navigation'] = 'menu';
    $manifest['contributes']['area']['pages'] = array_map(fn (array $page): array => array_diff_key($page, ['group' => true]), array_slice($manifest['contributes']['area']['pages'], 0, 3));
    PluginFixtures::use(PluginFixtures::copy('linkbook', $manifest));

    expect(array_column($children(), 'label'))->toBe(array_column($manifest['contributes']['area']['pages'], 'label'))
        ->and($children()[1]['href'])->toBe('/admin/plugin/linkbook/'.$manifest['contributes']['area']['pages'][1]['id']);
});
