<?php

declare(strict_types=1);

use App\Domain\Menus\Models\NavigationItem;
use App\Domain\Menus\Operations\BindNavigationSlot;
use App\Domain\Menus\Operations\Input\BindNavigationSlotInput;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;

uses(RefreshDatabase::class);

/*
 * An icon on a menu item (issue 1412), as drawn: a line in the item's
 * Details, only while the theme draws icons where the menu shows.
 */
beforeEach(function (): void {
    // TestCase turns Vite off for PHP tests; a real browser needs core's built script and styles.
    $this->withVite();
    $this->seed(RoleSeeder::class);

    // Each request starts afresh, as on a real server.
    Event::listen(RequestHandled::class, function (): void {
        app()->forgetScopedInstances();
        auth()->forgetGuards();
        app('session.store')->flush();
        app('cookie')->flushQueuedCookies();
    });

    config(['teme.theme_paths' => []]);
    themeActivate('default');
    $this->editor = User::factory()->create(['name' => 'Eze Editor'])->assignRole('editor');
    $this->menu = navCreate($this->editor, 'Main');
    navSave($this->editor, $this->menu, [['kind' => 'home'], ['kind' => 'url', 'url' => 'https://food.example/', 'label' => 'Food'], ['kind' => 'url', 'url' => 'https://travel.example/', 'label' => 'Travel']]);
    $this->bind = fn (string $slot): mixed => app(BindNavigationSlot::class)->execute(new BindNavigationSlotInput('default', $slot, $this->menu->id, (string) $this->editor->id));
    $this->food = '[data-item-key]:has(input[value="Food"])';
    $this->picker = '[role="dialog"]:has(#icon-search)';

    // Warm the screen before the browser's first visit.
    $this->actingAs($this->editor)->get("/admin/navigation/{$this->menu->id}")->assertOk();
});

it('chooses an icon in an item’s Details, shows it on the site, and takes it away again', function (string $scheme): void {
    ($this->bind)('primary');
    lscrPrefer($this->editor, ['appearance.mode' => $scheme]);
    $page = cmSignIn($this->editor)->navigate("/admin/navigation/{$this->menu->id}");
    $page->click("{$this->food} [data-control=\"details\"]")
        ->assertSee('Shown beside the link. Your theme, Teme Default, draws icons in this menu.')
        ->assertNotPresent('[data-test="item-icon"]')
        ->click("{$this->food} [data-control=\"icon\"]");
    cmWaitUntil($page, 'document.querySelector("#icon-search") !== null');
    shellSettled($page, '[role="dialog"]');
    $page->assertSee('It shows beside “Food” in the menu.')->assertSee('Often used in menus. Type a word to search every icon.');
    cmNoAccessibilityIssues($page, 3);
    $page->type('#icon-search', 'utensils')->click('[role="dialog"] button[aria-label="utensils"]');
    cmWaitUntil($page, 'document.querySelector("#icon-search") === null');

    // Focus is back on the button that opened it, and every row keeps the icon's room.
    cmWaitUntil($page, 'document.activeElement?.dataset.control === "icon"');
    $page->assertSee('Change icon')
        ->assertSeeIn('[data-test="item-icon-chosen"]', 'Utensils')
        ->assertScript('document.querySelectorAll(\'[data-test="item-icon"]\').length', 3);
    cmNoAccessibilityIssues($page, 3);
    expect(cmSmallTargets($page)['small'])->toBe([]);

    $page->press('Save menu')->assertSee('Saved “Main”.');
    expect(NavigationItem::query()->where('label', 'Food')->sole()->icon)->toBe('utensils');

    $page->navigate('/')->assertVisible('.site-header .nav-wide a[href="https://food.example/"] .teme-icon');

    $page->navigate("/admin/navigation/{$this->menu->id}")
        ->click("{$this->food} [data-control=\"details\"]")
        ->click("{$this->food} [data-control=\"icon-remove\"]")
        ->assertNotPresent('[data-test="item-icon"]');
    cmWaitUntil($page, 'document.activeElement?.dataset.control === "icon"');
    $page->press('Save menu');
    cmWaitUntil($page, 'document.querySelector(\'[data-test="save-bar"]\').hidden === true');
    expect(NavigationItem::query()->where('label', 'Food')->sole()->icon)->toBeNull();
})->with(['light', 'dark']);

it('offers no icon while the theme draws none where the menu shows, and offers it as soon as such a place is ticked', function (): void {
    ($this->bind)('footer');
    cmSignIn($this->editor)
        ->navigate("/admin/navigation/{$this->menu->id}")
        ->click("{$this->food} [data-control=\"details\"]")
        ->assertSee('A few words under the link')
        ->assertNotPresent('[data-control="icon"]')
        ->click('#slot-primary')
        ->assertPresent('[data-control="icon"]');
});

it('fits a phone, the icon’s line and the picker alike', function (): void {
    navSave($this->editor, $this->menu, [['kind' => 'home', 'icon' => 'house'], ['kind' => 'url', 'url' => 'https://food.example/', 'label' => 'Food', 'icon' => 'utensils']]);
    ($this->bind)('primary');
    $wide = 'Math.max(0, document.documentElement.scrollWidth - document.documentElement.clientWidth)';
    $page = cmNavigate(cmSignIn($this->editor)->resize(375, 812), "/admin/navigation/{$this->menu->id}");
    $page->click("{$this->food} [data-control=\"details\"]")->assertPresent('[data-test="item-icon-chosen"]')->assertScript($wide, 0);
    $page->click("{$this->food} [data-control=\"icon\"]");
    cmWaitUntil($page, 'document.querySelector("#icon-search") !== null');
    shellSettled($page, '[role="dialog"]');
    $page->assertScript($wide, 0)->assertPresent('[role="dialog"] button[aria-pressed="true"][aria-label="utensils"]');
});
