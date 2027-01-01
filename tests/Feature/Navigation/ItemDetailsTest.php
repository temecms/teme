<?php

declare(strict_types=1);

use App\Domain\Hooks\HookDispatcher;
use App\Domain\Menus\Models\NavigationItem;
use App\Domain\Menus\NavigationTree;
use App\Domain\Menus\Operations\BindNavigationSlot;
use App\Domain\Menus\Operations\Input\BindNavigationSlotInput;
use App\Domain\Menus\PluginMenuItems;
use App\Domain\Site\Icons;
use App\Domain\Taxonomy\Models\Term;
use App\Domain\Taxonomy\Operations\CreateTerm;
use App\Domain\Taxonomy\Operations\Input\SaveTermInput;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Blade;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;
use Teme\Contracts\Menus\MenuItem;
use Teme\Contracts\Menus\MenuItems;
use Tests\Fixtures\Tree\PageTree;

uses(RefreshDatabase::class);

/*
 * What a menu item tells a theme besides its link: whether the reader is
 * inside it (issue 1945), how many stories its category has (issue 1949),
 * and the icon someone chose for it (issue 1412).
 */
beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
    config(['teme.theme_paths' => []]);
    themeActivate('default');
    $this->admin = User::factory()->create()->assignRole('administrator');
    $this->term = fn (string $name, ?Term $parent = null): Term => app(CreateTerm::class)->execute(new SaveTermInput('category', $name, null, $parent?->id, null, (string) $this->admin->id));
    $this->food = ($this->term)('Food');
    $this->baking = ($this->term)('Baking', $this->food);
    $this->travel = ($this->term)('Travel');
    $this->menu = navCreate($this->admin);
    $this->show = function (array $tree): void {
        navSave($this->admin, $this->menu, $tree);
        app(BindNavigationSlot::class)->execute(new BindNavigationSlotInput('default', 'primary', $this->menu->id, (string) $this->admin->id));
    };
    /** The words of the header menu's links that match, at an address. */
    $this->words = fn (string $path, string $with): array => array_map(
        fn (DOMNode $node): string => trim($node->textContent),
        iterator_to_array(dtDom((string) addrGet($path)->assertOk()->getContent())->query('//div[contains(@class, "nav-wide")]//*[self::a or self::button]['.$with.']')),
    );
});

it('marks the items an article is inside: its category, the ones above it, and what holds them', function (): void {
    pageArticle($this->admin, 'Sourdough', categories: [$this->baking]);
    ($this->show)([
        ['kind' => 'home'],
        ['kind' => 'heading', 'label' => 'Sections', 'children' => [['kind' => 'term', 'target_id' => $this->food->id], ['kind' => 'term', 'target_id' => $this->travel->id]]],
        ['kind' => 'term', 'target_id' => $this->baking->id],
    ]);

    expect(($this->words)('/sourdough/', '@data-teme-inside'))->toBe(['Sections', 'Food', 'Baking'])
        ->and(($this->words)('/sourdough/', '@aria-current'))->toBe([])
        // A category's page is itself, and inside what is above it.
        ->and(($this->words)('/category/food/baking/', '@data-teme-inside'))->toBe(['Sections', 'Food'])
        ->and(($this->words)('/category/food/baking/', '@aria-current="page"'))->toBe(['Baking'])
        // Everything is under the home page, so nothing says so.
        ->and(($this->words)('/', '@data-teme-inside'))->toBe([]);
});

it('marks the page above a page', function (): void {
    $about = addrPublished($this->admin, 'About', 'page');
    $team = addrPublished($this->admin, 'Team', 'page');
    PageTree::place($team, $about, editor: $this->admin);
    ($this->show)([['kind' => 'content', 'target_id' => $about->id], ['kind' => 'term', 'target_id' => $this->food->id]]);

    expect(($this->words)('/about/team/', '@data-teme-inside'))->toBe(['About'])
        ->and(($this->words)('/about/', '@data-teme-inside'))->toBe([]);
});

it('marks a listing’s own item on its later pages', function (): void {
    foreach (range(1, 13) as $number) {
        pageArticle($this->admin, "Story {$number}", categories: [$this->food]);
    }
    ($this->show)([['kind' => 'term', 'target_id' => $this->food->id]]);

    expect(($this->words)('/category/food/page/2/', '@data-teme-inside'))->toBe(['Food'])
        ->and(($this->words)('/category/food/', '@data-teme-inside'))->toBe([]);
});

it('counts a menu’s categories together when a template asks for one, as their own pages do', function (): void {
    pageArticle($this->admin, 'Both', categories: [$this->food, $this->baking]);
    pageArticle($this->admin, 'Bread', categories: [$this->baking]);
    pageArticle($this->admin, 'Porto', categories: [$this->travel]);
    ($this->show)([['kind' => 'home'], ...array_map(fn (Term $term): array => ['kind' => 'term', 'target_id' => $term->id], [$this->food, $this->baking, $this->travel])]);
    app()->forgetScopedInstances();
    $tree = NavigationTree::for($this->menu->refresh(), '/');
    $counts = [];
    $asked = planStatements(function () use ($tree, &$counts): void {
        $counts = array_map(fn (array $item): ?int => $item['term']?->count(), $tree);
    });

    expect($counts)->toBe([null, 2, 2, 1])
        // What is under each, the stored counts, and those counted.
        ->and($asked)->toHaveCount(3)
        ->and($tree[1]['term']->name)->toBe('Food');
});

it('keeps an item’s icon and draws it where the theme says it draws icons', function (): void {
    ($this->show)([
        ['kind' => 'term', 'target_id' => $this->food->id, 'icon' => 'utensils'],
        ['kind' => 'heading', 'label' => 'More', 'icon' => 'map', 'children' => [['kind' => 'home']]],
    ]);
    app(BindNavigationSlot::class)->execute(new BindNavigationSlotInput('default', 'footer', $this->menu->id, (string) $this->admin->id));
    $dom = dtDom((string) addrGet('/')->assertOk()->getContent());
    $tree = NavigationTree::for($this->menu->refresh(), '/');

    expect(array_column($tree, 'icon'))->toBe(['utensils', 'map'])
        ->and($dom->query('//div[contains(@class, "nav-wide")]//a[contains(., "Food")]/*[contains(@class, "teme-icon")][@aria-hidden="true"]')->length)->toBe(1)
        ->and($dom->query('//div[contains(@class, "nav-wide")]//button[contains(., "More")]/*[contains(@class, "teme-icon")]')->length)->toBe(1)
        // The default theme draws none in its footer.
        ->and($dom->query('//footer//*[contains(@class, "teme-icon")]')->length)->toBe(0);
});

it('hands a plugin each icon, and keeps what Teme knows of the item that comes back', function (): void {
    navSave($this->admin, $this->menu, [
        ['kind' => 'term', 'target_id' => $this->food->id, 'icon' => 'utensils'],
        ['kind' => 'heading', 'label' => 'Follow', 'children' => [['kind' => 'url', 'url' => 'https://bsky.app/profile/ada', 'label' => 'Bluesky']]],
    ]);
    $given = [];
    app(HookDispatcher::class)->subscriber('core')->on(MenuItems::class, function (array $items) use (&$given): array {
        $given = $items;

        return [...$items, new MenuItem('Tips', '/tips/', icon: 'lightbulb'), new MenuItem('Odd', '/odd/', icon: 'no-such-icon')];
    });
    $tree = app(PluginMenuItems::class)->for('main', NavigationTree::for($this->menu->refresh(), '/'), '/');

    expect($given[0]->icon)->toBe('utensils')
        ->and(array_column($tree, 'icon'))->toBe(['utensils', null, 'lightbulb', null])
        ->and($tree[0]['term']?->name)->toBe('Food')
        // Each was lost before, as soon as any plugin listened (issue 2025).
        ->and($tree[1]['children'][0]['network'])->toBe('bluesky')
        ->and($tree[2]['term'])->toBeNull();
});

it('refuses an icon Teme doesn’t have, and clears one sent empty', function (): void {
    navSave($this->admin, $this->menu, [['kind' => 'home', 'icon' => 'house']]);
    navSave($this->admin, $this->menu, [['kind' => 'home', 'icon' => '']]);

    expect(NavigationItem::query()->where('navigation_id', $this->menu->id)->sole()->icon)->toBeNull()
        ->and(fn () => navSave($this->admin, $this->menu, [['kind' => 'home', 'icon' => '<svg>']]))->toThrow(ValidationException::class, 'Teme has no icon called “<svg>”.')
        ->and(fn () => navSave($this->admin, $this->menu, [['kind' => 'home', 'icon' => '_version']]))->toThrow(ValidationException::class);
});

it('tells the menu’s screen which places draw icons, and each item’s own', function (): void {
    navSave($this->admin, $this->menu, [['kind' => 'home', 'icon' => 'house']]);

    $this->actingAs($this->admin)->get("/admin/navigation/{$this->menu->id}")->assertInertia(fn (Assert $page) => $page
        ->where('items.0.icon', 'house')
        ->where('slots.0.slot', 'primary')
        ->where('slots.0.icons', true)
        ->where('slots.1.icons', false));
});

it('has every icon of the version of Lucide the admin draws, and draws one by its name', function (): void {
    $lock = json_decode((string) file_get_contents(base_path('package-lock.json')), true);
    $data = json_decode((string) file_get_contents(resource_path('data/icons.json')), true);

    // Run `npm run icons` when this fails.
    expect($data['_version'])->toBe($lock['packages']['node_modules/lucide-react']['version'])
        ->and(count($data))->toBeGreaterThan(1500)
        ->and(app(Icons::class)->svg('utensils'))->toStartWith('<svg class="teme-icon"')->toContain('<path d="M7 2v20"/>')
        ->and(app(Icons::class)->has('nothing-like-it'))->toBeFalse()
        ->and(Blade::render('<x-teme::icon name="house" />'))->toContain('<svg class="teme-icon"')
        ->and(trim(Blade::render('<x-teme::icon :name="null" />')))->toBe('')
        ->and(preg_match('/<script|\son[a-z]+=/i', (string) file_get_contents(resource_path('data/icons.json'))))->toBe(0);
});
