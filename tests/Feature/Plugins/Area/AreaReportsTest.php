<?php

declare(strict_types=1);

use App\Domain\Contents\Models\Content;
use App\Domain\Plugins\Area\AreaValidator;
use App\Domain\Plugins\Area\PluginAreas;
use App\Domain\Plugins\LoadedPlugins;
use App\Domain\Plugins\Operations\EnablePlugin;
use App\Domain\Plugins\Operations\Input\EnablePluginInput;
use App\Domain\Plugins\PluginLoader;
use App\Domain\Plugins\PluginRegistry;
use App\Domain\Plugins\Queries\PluginRecordForm;
use App\Domain\Support\Security\Elevation;
use App\Domain\Support\Security\OperatorElevation;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Fixtures\Plugins\Placard\PlacardArea;
use Tests\Fixtures\Plugins\PluginFixtures;

uses(RefreshDatabase::class);

foreach (glob(dirname(__DIR__, 3).'/Fixtures/plugins/placard/src/*.php') ?: [] as $file) {
    require_once $file;
}

// A report's page: no Add (issue 496), a notice that follows a setting
// (issue 497), and a record that is one of the site's items (issue 492).

/**
 * The placard plugin, enabled with this change to its manifest.
 *
 * @param  callable(array<string, mixed>): array<string, mixed>  $change
 */
function reportPlacard(callable $change): void
{
    $manifest = $change(PluginFixtures::manifest('placard'));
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
    $this->manifest = PluginFixtures::manifest('placard');
    $area = $this->manifest['contributes']['area'];

    foreach ($area['pages'] as $p => $page) {
        foreach ($page['blocks'] as $b => $block) {
            if ($block['type'] === 'table' && ! isset($this->at)) {
                [$this->at, $this->page, $this->record] = [[$p, $b], $page['id'], $block['record']];
            }
        }
    }
});

afterEach(fn () => PluginFixtures::forget());

it('offers Add on a table that says nothing of it', function (): void {
    reportPlacard(fn (array $manifest): array => $manifest);

    $this->actingAs($this->editor)->get(route('plugins.area.show', ['code' => 'placard', 'page' => $this->page]))
        ->assertInertia(fn (Assert $page) => $page->where("blocks.{$this->at[1]}.add", true));
    $this->get(route('plugins.area.new', ['code' => 'placard', 'record' => $this->record]))->assertOk();
});

it('offers no Add on a table that says so, and refuses a new record from its address too', function (): void {
    reportPlacard(function (array $manifest): array {
        foreach ($manifest['contributes']['area']['pages'] as &$page) {
            foreach ($page['blocks'] as &$block) {
                if ($block['type'] === 'table' && $block['record'] === $this->record) {
                    $block['add'] = false;
                }
            }
        }

        return $manifest;
    });

    $this->actingAs($this->editor)->get(route('plugins.area.show', ['code' => 'placard', 'page' => $this->page]))
        ->assertInertia(fn (Assert $page) => $page->where("blocks.{$this->at[1]}.add", false));
    $this->get(route('plugins.area.new', ['code' => 'placard', 'record' => $this->record]))->assertNotFound();
    $this->post(route('plugins.area.save', ['code' => 'placard', 'record' => $this->record]), ['values' => []])->assertNotFound();
});

it('shows a notice only while the plugin’s setting holds the value it names', function (): void {
    reportPlacard(function (array $manifest): array {
        $manifest['contributes']['settings'] = [...($manifest['contributes']['settings'] ?? []), ['key' => 'joined', 'type' => 'boolean', 'label' => 'Joined', 'description' => 'Whether it is.', 'default' => false]];
        $manifest['contributes']['area']['pages'][$this->at[0]]['blocks'][] = ['type' => 'notice', 'id' => 'join-us', 'text' => 'Join first.', 'visibleWhen' => ['joined' => false]];

        return $manifest;
    });
    $ids = fn (): array => array_column((array) $this->actingAs($this->editor)->get(route('plugins.area.show', ['code' => 'placard', 'page' => $this->page]))->assertOk()->viewData('page')['props']['blocks'], 'id');

    expect($ids())->toContain('join-us');

    cmSettings(['joined' => true], 'plugin.placard');

    expect($ids())->not->toContain('join-us');
});

it('opens the item a record is in the editor, for a person who may edit it', function (): void {
    reportPlacard(function (array $manifest): array {
        foreach ($manifest['contributes']['area']['records'] as &$record) {
            $record['item'] = true;
        }

        return $manifest;
    });
    $post = lifecycleDraft($this->editor, 'Harbour news');
    $author = User::factory()->create()->assignRole('author');
    $editor = fn (string $id, User $person): ?string => (new ReflectionMethod(PluginRecordForm::class, 'editor'))->invoke(null, $id, (string) $person->id);

    expect($editor($post->id, $this->editor))->toBe("/admin/content/{$post->id}/edit")
        ->and($editor($post->id, $author))->toBeNull()
        ->and($editor('12', $this->editor))->toBeNull()
        ->and(app(PluginAreas::class)->find('placard')?->area->record($this->record)['item'] ?? null)->toBeTrue()
        ->and(Content::query()->count())->toBe(1);
});

it('refuses an add, an item or a visibleWhen it can’t use', function (array $change, string $error): void {
    $contributes = $this->manifest['contributes'];
    $contributes['settings'] = [['key' => 'joined', 'type' => 'boolean'], ['key' => 'token', 'type' => 'secret']];
    [$p, $b] = $this->at;

    if (isset($change['notice'])) {
        $contributes['area']['pages'][$p]['blocks'] = [['type' => 'notice', 'id' => 'join-us', 'text' => 'Join.', 'visibleWhen' => $change['notice']]];
    } elseif (isset($change['record'])) {
        $contributes['area']['records'][0]['item'] = $change['record'];
    } else {
        $contributes['area']['pages'][$p]['blocks'][$b]['add'] = $change['add'];
    }

    expect((new AreaValidator)->areaErrors($contributes['area'], $contributes))->toContain($error);
})->with([
    'add' => [['add' => 'no'], 'A table’s add must be true or false.'],
    'item' => [['record' => 'post'], 'A record’s item must be true or false.'],
    'no conditions' => [['notice' => ['joined']], 'A notice’s visibleWhen must map the plugin’s settings to a value, or a list of values.'],
    'no such setting' => [['notice' => ['other' => true]], 'A notice shows when “other” has a value, and the plugin has no such setting, or it is a secret.'],
    'a secret' => [['notice' => ['token' => 'x']], 'A notice shows when “token” has a value, and the plugin has no such setting, or it is a secret.'],
]);
