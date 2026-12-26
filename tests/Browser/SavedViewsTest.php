<?php

declare(strict_types=1);

use App\Domain\Preferences\Queries\PreferencesFor;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;

uses(RefreshDatabase::class);

// Filters kept, saved under a name, and any number of rows a page (issues 1375 and 1363).

beforeEach(function (): void {
    $this->withVite();
    $this->seed(RoleSeeder::class);

    // Each request starts afresh, as on a real server.
    Event::listen(RequestHandled::class, function (): void {
        app()->forgetScopedInstances();
        auth()->forgetGuards();
        app('session.store')->flush();
        app('cookie')->flushQueuedCookies();
    });

    $this->editor = User::factory()->create(['name' => 'Eve Editor'])->assignRole('editor');
    $world = taxonomyTerm('category', 'World');

    foreach (range(1, 12) as $n) {
        $this->travel(1)->minutes();
        typesDraft($this->editor, 'post', "Post {$n}", $n <= 3 ? [$world->id] : []);
    }

    $this->world = $world->id;
    $this->rows = fn (mixed $page, int $count): mixed => cmWaitUntil($page, "document.querySelectorAll('[data-test=\"row-title\"]').length === {$count}");
    $this->mine = fn (string $key): mixed => PreferencesFor::user($this->editor->refresh())[$key];
});

it('saves the filters under a name, opens them again, and brings a removed view back', function (): void {
    $page = ($this->rows)(cmSignIn($this->editor)->resize(1280, 900)->navigate('/admin/posts'), 10);
    $page->assertNotPresent('[data-test="saved-views"]')
        ->click('[data-test="filter-category"]')
        ->click('[role="option"]:has-text("World")');
    ($this->rows)($page, 3);

    $page->click('[data-test="save-view"]');
    cmWaitUntil($page, "document.querySelector('#view-name')?.value === 'World'");
    $page->clear('#view-name')->click('[role="dialog"] button[type="submit"]')->assertSee('Give it a name.')
        ->type('#view-name', 'World news')
        ->click('[role="dialog"] button[type="submit"]');
    cmWaitUntil($page, "document.querySelector('[data-test=\"saved-views\"] a[aria-current=\"true\"]')?.textContent === 'World news' && document.querySelector('[role=\"dialog\"]') === null");
    $page->assertNotPresent('[data-test="save-view"]');
    cmNoAccessibilityIssues($page, 3);

    // Away and back: as it was left.
    cmWaitUntil($page->navigate('/admin/pages'), "document.title.startsWith('Pages')");
    ($this->rows)($page->navigate('/admin/posts'), 3);

    $page->click('[data-test="clear-filters"]');
    ($this->rows)($page, 10);
    $page->click('[data-test="saved-views"] a:has-text("World news")');
    ($this->rows)($page, 3);

    $page->click('[aria-label="Remove the view World news"]');
    cmWaitUntil($page, "document.querySelector('[data-test=\"saved-views\"] a') === null");
    expect(($this->mine)('lists.post.saved_views'))->toBe([]);

    $page->click('[data-sonner-toast] button:has-text("Undo")');
    cmWaitUntil($page, "document.querySelector('[data-test=\"saved-views\"] a')?.textContent === 'World news'");
    expect(($this->mine)('lists.post.saved_views'))->toEqual([['name' => 'World news', 'filters' => ['category' => $this->world]]]);
});

it('shows as many rows as the person types, from 1 to 100', function (): void {
    $page = ($this->rows)(cmSignIn($this->editor)->resize(1280, 900)->navigate('/admin/posts'), 10);
    $page->fill('[data-test="pager-rows"] input', '7')->keys('[data-test="pager-rows"] input', 'Enter');
    ($this->rows)($page, 7);

    $page->fill('[data-test="pager-rows"] input', '900')->keys('[data-test="pager-rows"] input', 'Enter');
    ($this->rows)($page, 12);
    $page->assertValue('[data-test="pager-rows"] input', '100');
    expect(($this->mine)('lists.per_page'))->toBe(100);
});

it('puts back only the view removed, beside one saved since (issue 1691)', function (): void {
    $key = 'lists.post.saved_views';
    $views = fn (): array => array_column(($this->mine)($key), 'name');
    $save = function (mixed $page, string $name): void {
        $page->click('[data-test="save-view"]');
        cmWaitUntil($page, "document.querySelector('#view-name') !== null");
        $page->clear('#view-name')->type('#view-name', $name)->click('[role="dialog"] button[type="submit"]');
        cmWaitUntil($page, "document.querySelector('[role=\"dialog\"]') === null");
    };
    $page = ($this->rows)(cmSignIn($this->editor)->resize(1280, 900)->navigate('/admin/posts'), 10);
    $page->click('[data-test="filter-category"]')->click('[role="option"]:has-text("World")');
    ($this->rows)($page, 3);
    $save($page, 'World news');

    $page->click('[aria-label="Remove the view World news"]');
    cmWaitUntil($page, "document.querySelector('[data-test=\"saved-views\"] a') === null && document.querySelector('[data-test=\"save-view\"]') !== null");
    // Pointed at, the message with Undo stays while another view is saved from the keyboard.
    $page->hover('[data-sonner-toast]:has(button:has-text("Undo"))');
    $page->script("document.querySelector('[data-test=\"save-view\"]').click()");
    cmWaitUntil($page, "document.querySelector('#view-name') !== null");
    $page->clear('#view-name')->type('#view-name', 'Abroad')->script("document.querySelector('#view-name').form.requestSubmit()");
    cmWaitUntil($page, "document.querySelector('[role=\"dialog\"]') === null && document.querySelectorAll('[data-test=\"saved-views\"] a').length === 1");
    $page->script("[...document.querySelectorAll('[data-sonner-toast] button')].find((button) => button.textContent === 'Undo').click()");
    cmWaitUntil($page, "document.querySelectorAll('[data-test=\"saved-views\"] a').length === 2");

    expect($views())->toBe(['World news', 'Abroad']);
});
