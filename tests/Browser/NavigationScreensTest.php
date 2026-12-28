<?php

declare(strict_types=1);

use App\Domain\Menus\Models\Navigation;
use App\Domain\Menus\Models\NavigationItem;
use App\Domain\Menus\Operations\CreateNavigation;
use App\Domain\Menus\Operations\Input\CreateNavigationInput;
use App\Domain\Settings\Models\SettingsGroupRecord;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Teme\Contracts\Settings\SettingsReader;
use Tests\Fixtures\Languages\Languages;

uses(RefreshDatabase::class);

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

    config(['teme.theme_paths' => [base_path('tests/Fixtures/themes/good')]]);
    themeActivate('good');
    $this->editor = User::factory()->create(['name' => 'Eze Editor'])->assignRole('editor');
    $about = addrPublished($this->editor, 'About', 'page');
    $this->menu = navCreate($this->editor, 'Main');
    navSave($this->editor, $this->menu, [
        ['kind' => 'home'],
        ['kind' => 'content', 'target_id' => $about->id, 'children' => [['kind' => 'url', 'url' => 'https://example.org/', 'label' => 'Partners']]],
        ['kind' => 'heading', 'label' => 'Visit', 'children' => [['kind' => 'url', 'url' => 'https://harbour.example/', 'label' => 'Harbour']]],
    ]);

    // Warm the screens before the browser's first visit.
    $this->actingAs($this->editor)->get('/admin/navigation')->assertOk();
    $this->actingAs($this->editor)->get("/admin/navigation/{$this->menu->id}")->assertOk();
});

it('passes axe on Navigation and on a menu\'s editor, every target 24 pixels or more, in both schemes', function (string $scheme): void {
    lscrPrefer($this->editor, ['appearance.mode' => $scheme]);

    $page = cmSignIn($this->editor)
        ->navigate('/admin/navigation')
        ->assertPresent('[aria-label="Actions for Main"]');
    cmNoAccessibilityIssues($page, 3);

    $list = cmSmallTargets($page);

    $page->navigate("/admin/navigation/{$this->menu->id}")
        ->assertSee('https://example.org/')
        ->assertSeeIn('[data-test="crumbs"] a', 'Navigation');
    cmNoAccessibilityIssues($page, 3);

    $editor = cmSmallTargets($page);

    expect($list['small'])->toBe([])
        ->and($list['checked'])->toBeGreaterThan(0)
        ->and($editor['small'])->toBe([])
        ->and($editor['checked'])->toBeGreaterThan(0);
})->with(['light', 'dark']);

it('creates a menu from New menu\'s dialog, and opens its editor under the Navigation trail', function (): void {
    cmSignIn($this->editor)
        ->navigate('/admin/navigation')
        ->press('New menu')
        ->type('#new-menu', 'Footer links')
        ->press('Create menu')
        ->assertSee('Menu created. Add its items, then choose where it shows.')
        ->assertPathBeginsWith('/admin/navigation/')
        ->assertScript("document.querySelector('h1')?.textContent", 'Footer links')
        ->assertSeeIn('[data-test="crumbs"] a', 'Navigation')
        ->assertDontSee('← Navigation');

    expect(Navigation::query()->where('name', 'Footer links')->exists())->toBeTrue();
});

it('saves a changed label with Save menu, and names the menu in the toast', function (): void {
    cmSignIn($this->editor)
        ->navigate("/admin/navigation/{$this->menu->id}")
        ->type('[aria-label="Label for Home"]', 'Start here')
        ->assertSee('You have unsaved changes')
        ->press('Save menu')
        ->assertSee('Saved “Main”.')
        ->assertDontSee('You have unsaved changes');

    expect(NavigationItem::query()->where('label', 'Start here')->exists())->toBeTrue();
});

it('adds the home page from the Add an item panel, labelled Home until renamed', function (): void {
    $empty = navCreate($this->editor, 'Footer');

    $page = cmSignIn($this->editor)
        ->navigate("/admin/navigation/{$empty->id}")
        ->press('Add an item')
        ->assertScript("(() => { const sheet = document.querySelector('[data-slot=\"sheet-content\"]'); return sheet === null ? -1 : sheet.getAnimations().filter((animation) => animation.playState === 'running').length; })()", 0)
        ->click('#add-item-tab-home')
        ->click('text="Add the home page"');

    cmWaitUntil($page, 'document.querySelector(\'[aria-label="Label for Home"]\') !== null');

    $page->click('[data-slot="sheet-content"] >> text="Close"');

    cmWaitUntil($page, 'document.querySelector(\'[data-slot="sheet-content"]\') === null');

    $page->press('Save menu')->assertSee('Saved “Footer”.');

    expect(NavigationItem::query()->where('navigation_id', $empty->id)->sole()->kind)->toBe('home');
});

it('shows the menu in a place ticked under Show in, naming the theme, and says what the place now shows', function (): void {
    cmSignIn($this->editor)
        ->navigate("/admin/navigation/{$this->menu->id}")
        ->assertSee('Places come from the active theme, Fixture Good. A place shows one menu; choosing it here replaces the menu it shows now.')
        ->click('#slot-primary')
        ->press('Save menu')
        ->assertSee('Saved. Header shows “Main”.');
});

it('sends nothing when a place is ticked, writes the items and the place together on Save, and asks before leaving with a tick unsaved', function (): void {
    $requests = "() => performance.getEntriesByType('resource').filter((entry) => entry.name.includes('/admin/navigation/')).length";

    $page = cmSignIn($this->editor)->navigate("/admin/navigation/{$this->menu->id}");
    cmWaitUntil($page, "document.getElementById('slot-primary') !== null");
    $before = $page->script($requests);

    $page->click('#slot-primary');
    cmWaitUntil($page, 'document.querySelector(\'[data-test="save-bar"]\').hidden === false');

    expect($page->script($requests))->toBe($before)
        ->and(app(SettingsReader::class)->string('theme.good', 'nav_primary'))->not->toBe($this->menu->id);

    // A tick alone is a change the page asks about before it is left.
    $page->click('[data-test="crumbs"] a[href$="/admin/navigation"]:has-text("Navigation")');
    cmWaitUntil($page, 'document.querySelector(\'[data-test="leave-guard"]\') !== null');
    shellSettled($page, '[data-test="leave-guard"]');
    $page->click('[data-test="leave-guard-stay"]');
    cmWaitUntil($page, 'document.querySelector(\'[data-test="leave-guard"]\') === null && document.getElementById(\'slot-primary\').getAttribute(\'aria-checked\') === \'true\'');

    $page->type('[aria-label="Label for Home"]', 'Start')->press('Save menu');
    cmWaitUntil($page, "document.body.innerText.includes('Saved. Header shows “Main”.')");

    expect(app(SettingsReader::class)->string('theme.good', 'nav_primary'))->toBe($this->menu->id)
        ->and(NavigationItem::query()->where('navigation_id', $this->menu->id)->where('kind', 'home')->sole()->label)->toBe('Start')
        ->and($page->script('() => document.querySelector(\'[data-test="save-bar"]\').hidden'))->toBeTrue()
        ->and($page->script('() => document.body.innerText.includes("Saved “Main”.")'))->toBeFalse();
});

it('lists the most used categories and tags as the tab opens, before anything is typed', function (): void {
    $used = taxonomyTerm('category', 'Harbour news');
    $used->forceFill(['published_count' => 4])->save();
    taxonomyTerm('category', 'Aardvarks');

    $page = cmSignIn($this->editor)->navigate("/admin/navigation/{$this->menu->id}")->press('Add an item');
    shellSettled($page, '[data-slot="sheet-content"]');
    $page->click('#add-item-tab-terms');

    cmWaitUntil($page, "document.querySelector('#add-item-panel-terms')?.innerText.includes('Harbour news') === true");

    $page->assertScript("document.querySelector('#add-item-panel-terms').innerText.indexOf('Harbour news') < document.querySelector('#add-item-panel-terms').innerText.indexOf('Aardvarks')");
});

it('deletes a menu from its row\'s "…" menu, after a confirmation that names it', function (): void {
    cmSignIn($this->editor)
        ->navigate('/admin/navigation')
        ->click('[aria-label="More actions for Main"]')
        ->click('[role="menuitem"] >> text="Delete menu…"')
        ->assertSee('Delete the menu “Main”?')
        // The menu stays open behind the confirmation; click inside the dialog once its own parts have settled.
        ->assertScript("(() => { const parts = [...document.querySelectorAll('[data-slot=\"dialog-content\"], [data-slot=\"dialog-overlay\"]')]; return parts.length === 0 ? -1 : parts.flatMap((element) => element.getAnimations()).filter((animation) => animation.playState === 'running').length; })()", 0)
        ->click('[role="dialog"] >> text="Delete menu"')
        ->assertSee('Deleted “Main”.')
        ->assertSee('No menus yet');

    expect(Navigation::query()->count())->toBe(0);
});

it('adds a heading from the Add an item panel, puts an item under it, and saves it', function (): void {
    $empty = navCreate($this->editor, 'Footer');

    $page = cmSignIn($this->editor)
        ->navigate("/admin/navigation/{$empty->id}")
        ->press('Add an item');

    cmWaitUntil($page, "(() => { const sheet = document.querySelector('[data-slot=\"sheet-content\"]'); return sheet !== null && sheet.getAnimations().every((animation) => animation.playState !== 'running'); })()");

    $page->click('#add-item-tab-heading')
        ->type('#add-item-heading', 'Visit')
        ->press('Add heading');

    cmWaitUntil($page, "document.body.textContent.includes('Needs an item under it')");

    $page->click('#add-item-tab-home')
        ->click('text="Add the home page"');

    cmWaitUntil($page, 'document.querySelector(\'[aria-label="Label for Home"]\') !== null');

    $page->click('[data-slot="sheet-content"] >> text="Close"');

    cmWaitUntil($page, 'document.querySelector(\'[data-slot="sheet-content"]\') === null');

    $page->click('[aria-label="Move under the item above: Home"]');

    cmWaitUntil($page, "!document.body.textContent.includes('Needs an item under it')");

    $page->press('Save menu');

    cmWaitUntil($page, "document.body.textContent.includes('Saved “Footer”.')");

    $heading = NavigationItem::query()->where('navigation_id', $empty->id)->where('kind', 'heading')->sole();

    expect($heading->label)->toBe('Visit')
        ->and(NavigationItem::query()->where('parent_id', $heading->id)->sole()->kind)->toBe('home');
});

it('refuses to indent a heading to the third level, saying why', function (): void {
    $page = cmSignIn($this->editor)
        ->navigate("/admin/navigation/{$this->menu->id}")
        ->press('Add an item');

    cmWaitUntil($page, "(() => { const sheet = document.querySelector('[data-slot=\"sheet-content\"]'); return sheet !== null && sheet.getAnimations().every((animation) => animation.playState !== 'running'); })()");

    $page->click('#add-item-tab-heading')
        ->type('#add-item-heading', 'Club')
        ->press('Add heading');

    cmWaitUntil($page, 'document.querySelector(\'[aria-label="Move under the item above: Club"]\') !== null');

    $page->click('[data-slot="sheet-content"] >> text="Close"');

    cmWaitUntil($page, 'document.querySelector(\'[data-slot="sheet-content"]\') === null');

    // Under Visit, after Harbour: one more Indent would put it at the third level.
    $page->click('[aria-label="Move under the item above: Club"]');

    cmWaitUntil($page, <<<'JS'
        document.querySelector('[aria-label="Move under the item above: Club"]')?.disabled === true
            && document.querySelector('[aria-label="Move under the item above: Club"]').title === 'A heading can’t go to the third level, where nothing can go under it.'
        JS);
});

it('keeps each item on one line at 375 pixels, its moves in the item\'s menu', function (): void {
    $page = cmNavigate(cmSignIn($this->editor)->resize(375, 812), "/admin/navigation/{$this->menu->id}");

    cmWaitUntil($page, "document.querySelectorAll('[data-item-key]').length > 0");

    $sizes = $page->script(<<<'JS'
        () => {
            const rows = [...document.querySelectorAll('[data-item-key]')];
            const visible = (element) => element !== null && element.getBoundingClientRect().width > 0;

            return {
                page: Math.max(0, document.documentElement.scrollWidth - document.documentElement.clientWidth),
                rows: rows.length,
                apart: rows.filter((row) => {
                    const label = row.querySelector('input[data-control="label"]');
                    const more = row.querySelector('[data-control="more"]');

                    return label === null || more === null
                        || Math.abs(label.getBoundingClientRect().top - more.getBoundingClientRect().top) >= 2;
                }).length,
                moves: [...document.querySelectorAll('[aria-label^="Move up:"]')].filter(visible).length,
            };
        }
        JS);

    $targets = cmSmallTargets($page);

    expect($sizes['page'])->toBe(0)
        ->and($sizes['rows'])->toBeGreaterThan(0)
        ->and($sizes['apart'])->toBe(0)
        ->and($sizes['moves'])->toBe(0)
        ->and($targets['small'])->toBe([])
        ->and($targets['checked'])->toBeGreaterThan(0);
});

it('moves an item down from its menu on a phone, focus back on its menu button', function (): void {
    $page = cmNavigate(cmSignIn($this->editor)->resize(375, 812), "/admin/navigation/{$this->menu->id}");

    cmWaitUntil($page, 'document.querySelector(\'[aria-label="More actions for Home"]\') !== null');

    $labels = "[...document.querySelectorAll('input[data-control=\"label\"]')].map((input) => input.value || input.placeholder).join('|')";
    $before = $page->script("() => {$labels}");

    $page->click('[aria-label="More actions for Home"]');

    shellSettled($page, '[data-slot="dropdown-menu-content"]');

    $page->click('[data-slot="dropdown-menu-content"] >> text="Move down"');

    cmWaitUntil($page, "document.querySelector('[data-slot=\"dropdown-menu-content\"]') === null");
    cmWaitUntil($page, "({$labels}) !== ".json_encode($before, JSON_THROW_ON_ERROR));
    cmWaitUntil($page, 'document.activeElement?.getAttribute("aria-label") === "More actions for Home" && document.activeElement.dataset.control === "more"');

    $page->assertVisible('[data-test="save-bar"]');
});

it('says in the menu why a move can\'t be made', function (): void {
    $page = cmNavigate(cmSignIn($this->editor)->resize(375, 812), "/admin/navigation/{$this->menu->id}");

    $page->press('Add an item');

    cmWaitUntil($page, "(() => { const sheet = document.querySelector('[data-slot=\"sheet-content\"]'); return sheet !== null && sheet.getAnimations().every((animation) => animation.playState !== 'running'); })()");

    $page->click('#add-item-tab-heading')
        ->type('#add-item-heading', 'Club')
        ->press('Add heading');

    cmWaitUntil($page, 'document.querySelector(\'[aria-label="More actions for Club"]\') !== null');

    $page->click('[data-slot="sheet-content"] >> text="Close"');

    cmWaitUntil($page, 'document.querySelector(\'[data-slot="sheet-content"]\') === null');

    // Under Visit, after Harbour, as the wide screen's case does with its button.
    $page->click('[aria-label="More actions for Club"]');

    shellSettled($page, '[data-slot="dropdown-menu-content"]');

    $page->click('[data-slot="dropdown-menu-content"] >> text="Move under the item above"');

    cmWaitUntil($page, "document.querySelector('[data-slot=\"dropdown-menu-content\"]') === null");

    $page->click('[aria-label="More actions for Club"]');

    shellSettled($page, '[data-slot="dropdown-menu-content"]');

    cmWaitUntil($page, <<<'JS'
        (() => {
            const item = [...document.querySelectorAll('[data-slot="dropdown-menu-content"] [role="menuitem"]')]
                .find((element) => element.textContent.startsWith('Move under the item above'));

            return item !== undefined
                && item.getAttribute('aria-disabled') === 'true'
                && item.textContent.includes('A heading can’t go to the third level, where nothing can go under it.');
        })()
        JS);
});

it('puts focus on the next item\'s menu button after Remove from an item\'s menu on a phone', function (): void {
    $page = cmNavigate(cmSignIn($this->editor)->resize(375, 812), "/admin/navigation/{$this->menu->id}");

    cmWaitUntil($page, 'document.querySelector(\'[aria-label="More actions for Home"]\') !== null');

    $page->click('[aria-label="More actions for Home"]');

    shellSettled($page, '[data-slot="dropdown-menu-content"]');

    $page->click('[data-slot="dropdown-menu-content"] >> text="Remove"');

    cmWaitUntil($page, "document.querySelector('[data-slot=\"dropdown-menu-content\"]') === null && document.querySelector('[aria-label=\"More actions for Home\"]') === null");
    cmWaitUntil($page, 'document.activeElement?.getAttribute("aria-label") === "More actions for About"');
});

it('puts focus on the next item\'s label after Remove, else the one before, else Add an item', function (): void {
    $page = cmNavigate(cmSignIn($this->editor), "/admin/navigation/{$this->menu->id}");

    cmWaitUntil($page, 'document.querySelector(\'[data-control="remove"]\') !== null');

    // Home goes: focus lands on About's label, now first.
    $page->click('[aria-label="Remove Home"]');
    cmWaitUntil($page, '/^Label for .*About$/.test(document.activeElement?.getAttribute("aria-label") ?? "")');

    // Visit is last, with Harbour under it: removing it leaves About before.
    $page->click('[aria-label="Remove Visit"]');
    cmWaitUntil($page, '/^Label for .*About$/.test(document.activeElement?.getAttribute("aria-label") ?? "")');

    // About's child Partners goes: nothing after or before it, so its parent.
    $page->click('[aria-label="Remove Partners"]');
    cmWaitUntil($page, '/^Label for .*About$/.test(document.activeElement?.getAttribute("aria-label") ?? "")');

    // The last item goes: focus lands on Add an item.
    $page->click('[aria-label="Remove About"]');
    cmWaitUntil($page, 'document.activeElement?.textContent?.trim() === "Add an item"');
});

it('shows a French menu in a place for French readers, and adds the language switcher, both kept on reload', function (): void {
    siteSetLanguage(User::factory()->create()->assignRole('administrator'), 'en-GB');
    Languages::set(['fr']);
    $principal = app(CreateNavigation::class)->execute(new CreateNavigationInput('Principal', (string) $this->editor->id, 'fr'));
    $this->actingAs($this->editor)->get("/admin/navigation/{$principal->id}")->assertOk();

    $page = cmNavigate(cmSignIn($this->editor), "/admin/navigation/{$principal->id}");
    cmWaitUntil($page, "document.getElementById('menu-readers-of') !== null");
    $page->assertScript("document.getElementById('menu-readers-of').textContent.includes('French')")
        ->click('#slot-primary')
        ->press('Save menu');
    cmWaitUntil($page, "document.body.innerText.includes('Saved. Header shows “Principal”.')");

    expect(SettingsGroupRecord::query()->find('theme.good')->translations)->toEqual(['fr' => ['nav_primary' => $principal->id]])
        ->and(app(SettingsReader::class)->string('theme.good', 'nav_primary'))->not->toBe($principal->id);

    $page->press('Add an item');
    shellSettled($page, '[data-slot="sheet-content"]');
    $page->click('#add-item-tab-languages')->click('[data-test="add-language-switcher"]');
    $page->click('[data-slot="sheet-content"] >> text="Close"');
    cmWaitUntil($page, 'document.querySelector(\'[data-slot="sheet-content"]\') === null');
    $page->press('Save menu');
    cmWaitUntil($page, "document.body.innerText.includes('Saved “Principal”.')");

    expect(NavigationItem::query()->where('navigation_id', $principal->id)->pluck('kind')->all())->toBe(['languages']);

    cmNavigate($page, "/admin/navigation/{$principal->id}");
    cmWaitUntil($page, "document.getElementById('slot-primary')?.getAttribute('aria-checked') === 'true'");
    $page->assertScript("document.getElementById('menu-readers-of').textContent.includes('French')");
    cmNoJavaScriptErrors($page);
});

it('sets a menu\'s own language from For readers of, kept on reload', function (): void {
    siteSetLanguage(User::factory()->create()->assignRole('administrator'), 'en-GB');
    Languages::set(['fr']);
    $this->actingAs($this->editor)->get("/admin/navigation/{$this->menu->id}")->assertOk();

    $page = cmNavigate(cmSignIn($this->editor), "/admin/navigation/{$this->menu->id}");
    cmWaitUntil($page, "document.getElementById('menu-readers-of')?.textContent.includes('English') === true");
    $page->click('#menu-readers-of')->click('[role="option"] >> text="French"');
    cmWaitUntil($page, "document.querySelector('[role=\"listbox\"]') === null && document.body.innerText.includes('Saved. “Main” is for readers of French.')");

    expect(Navigation::query()->find($this->menu->id)->language)->toBe('fr');

    cmNavigate($page, "/admin/navigation/{$this->menu->id}");
    cmWaitUntil($page, "document.getElementById('menu-readers-of')?.textContent.includes('French') === true");
    cmNoJavaScriptErrors($page);
});

it('passes axe on a menu\'s Show in card with For readers of, at 1280 and 375, in both schemes', function (string $scheme, int $width): void {
    siteSetLanguage(User::factory()->create()->assignRole('administrator'), 'en-GB');
    Languages::set(['fr']);
    lscrPrefer($this->editor, ['appearance.mode' => $scheme]);
    $this->actingAs($this->editor)->get("/admin/navigation/{$this->menu->id}")->assertOk();

    $page = cmNavigate(cmSignIn($this->editor)->resize($width, 900), "/admin/navigation/{$this->menu->id}");
    cmWaitUntil($page, "document.getElementById('menu-readers-of') !== null");

    expect(cmAxeViolations($page))->toBe([])
        ->and($page->script('() => Math.max(0, document.documentElement.scrollWidth - document.documentElement.clientWidth)'))->toBe(0);
    cmNoJavaScriptErrors($page);
})->with(['light', 'dark'])->with([1280, 375]);

it('leaves the cursor where a person types, after a remove and after a move (issue 1346)', function (): void {
    $page = cmNavigate(cmSignIn($this->editor), "/admin/navigation/{$this->menu->id}");
    cmWaitUntil($page, 'document.querySelector(\'[data-control="remove"]\') !== null');
    $label = fn (int $n): string => "document.querySelectorAll('input[data-control=\"label\"]')[{$n}]";
    $type = function (int $n, string $words) use ($page, $label): void {
        $page->script("{$label($n)}.focus(); {$label($n)}.select()");

        foreach (str_split($words) as $letter) {
            $page->keys(':focus', $letter);
        }
    };

    $page->click('[aria-label="Remove Home"]');
    cmWaitUntil($page, "document.activeElement === {$label(0)}");
    $type(1, 'Crew');
    $page->assertScript("{$label(1)}.value", 'Crew')
        ->assertScript("document.activeElement === {$label(1)}", true);

    $page->click('[data-control="down"]:not(:disabled)');
    $type(0, 'Ferry');
    $page->assertScript("{$label(0)}.value", 'Ferry')
        ->assertScript("document.activeElement === {$label(0)}", true);
});

it('keeps every tab, the search box and long titles inside the Add an item panel (issue 1347)', function (int $width): void {
    addrPublished($this->editor, 'How Do Submarines Work Underwater? Diving, Power, Air, Water, and Everything Else Explained for Beginners at Home');
    $page = cmNavigate(cmSignIn($this->editor)->resize($width, 900), "/admin/navigation/{$this->menu->id}");
    cmWaitUntil($page, '[...document.querySelectorAll("button")].some((button) => button.textContent.trim() === "Add an item")');
    $page->script('[...document.querySelectorAll("button")].find((button) => button.textContent.trim() === "Add an item").click()');
    cmWaitUntil($page, 'document.querySelector("#add-item-tab-content") !== null');
    $page->click('#add-item-tab-content');
    cmWaitUntil($page, 'document.querySelector("[role=dialog]").textContent.includes("How Do Submarines")');

    $page->assertScript('(() => { const panel = document.querySelector("[role=dialog]"); const edge = panel.getBoundingClientRect().right; return [...panel.querySelectorAll("button, input")].every((control) => control.getBoundingClientRect().right <= edge && control.scrollWidth <= control.clientWidth + 1); })()', true);
})->with([1280, 375]);

it('keeps a change made while the menu is saving, still to be saved (issue 1635)', function (): void {
    $page = cmSignIn($this->editor)->navigate("/admin/navigation/{$this->menu->id}")->assertSee('https://example.org/');
    // A slow connection: each PUT leaves a second late.
    $page->script("(() => { const send = XMLHttpRequest.prototype.send; const open = XMLHttpRequest.prototype.open; XMLHttpRequest.prototype.open = function (method, ...rest) { this.late = method.toUpperCase() === 'PUT'; return open.call(this, method, ...rest); }; XMLHttpRequest.prototype.send = function (...body) { this.late ? setTimeout(() => send.apply(this, body), 1000) : send.apply(this, body); }; })()");
    $page->type('[aria-label="Label for Home"]', 'Start')->press('Save menu');
    $page->type('[aria-label="Label for Home"]', 'Begin');
    cmWaitUntil($page, "document.body.innerText.includes('Saved “Main”')");

    $page->assertScript("document.querySelector('[aria-label=\"Label for Home\"]')?.value", 'Begin');
    expect(NavigationItem::query()->where('navigation_id', $this->menu->id)->where('kind', 'home')->value('label'))->toBe('Start');

    $page->press('Save menu');

    for ($tries = 0; $tries < 60 && NavigationItem::query()->where('navigation_id', $this->menu->id)->where('kind', 'home')->value('label') !== 'Begin'; $tries++) {
        $page->wait(0.1);
    }

    expect(NavigationItem::query()->where('navigation_id', $this->menu->id)->where('kind', 'home')->value('label'))->toBe('Begin');
});

it('lines the rows up, and cuts a long web address short with the whole of it in Details (issue 1887)', function (int $width): void {
    $address = 'https://example.org/a-long-way-down/to-a-page-with-a-very-long-address-that-no-row-has-room-for/and-then-some-more/index.html';
    navSave($this->editor, $this->menu, [['kind' => 'home'], ['kind' => 'url', 'url' => $address, 'label' => 'Partners'], ['kind' => 'url', 'url' => 'https://example.org/', 'label' => 'Friends']]);
    $page = cmNavigate(cmSignIn($this->editor)->resize($width, 900), "/admin/navigation/{$this->menu->id}");
    cmWaitUntil($page, "document.querySelectorAll('[data-item-key]').length === 3");

    $page->assertScript(<<<'JS'
        (() => {
            const rows = [...document.querySelectorAll('[data-item-key]')];
            const same = (selector, side) => new Set(rows.map((row) => Math.round(row.querySelector(selector).getBoundingClientRect()[side]))).size === 1;
            return same('input[data-control="label"]', 'width') && same('[data-control="details"]', 'left') && same('[data-control="remove"]', 'right')
                && rows.every((row) => row.getBoundingClientRect().right <= document.documentElement.clientWidth);
        })()
        JS, true)
        ->screenshot(false, "menu-rows-{$width}");

    $page->click('[aria-label="Details for Partners"]');
    cmWaitUntil($page, 'document.querySelector(\'[data-test="item-address"]\')?.textContent === '.json_encode($address, JSON_THROW_ON_ERROR));
    $page->assertScript('document.querySelector(\'[data-test="item-address"]\').getBoundingClientRect().right <= document.documentElement.clientWidth', true)
        ->screenshot(false, "menu-details-{$width}");
})->with([1280, 768, 390]);

it('offers pages beside posts before anything is typed, however many posts are newer (issue 1886)', function (): void {
    addrPublished($this->editor, 'Contact the harbour', 'page');
    $this->travel(1)->minutes();

    foreach (range(1, 12) as $n) {
        addrPublished($this->editor, "Ferry news {$n}");
    }

    $page = cmNavigate(cmSignIn($this->editor), "/admin/navigation/{$this->menu->id}");
    $page->press('Add an item');
    cmWaitUntil($page, 'document.querySelector("#add-item-panel-content")?.textContent.includes("Ferry news 12") === true');
    $page->assertSeeIn('#add-item-panel-content', 'Contact the harbour');
});

it('names a web address in full when it has no label (issue 1690)', function (): void {
    navSave($this->editor, $this->menu, [['kind' => 'home'], ['kind' => 'url', 'url' => 'https://example.org/', 'label' => 'Partners']]);
    $page = cmNavigate(cmSignIn($this->editor)->resize(375, 812), "/admin/navigation/{$this->menu->id}");
    cmWaitUntil($page, 'document.querySelector(\'[aria-label="More actions for Partners"]\') !== null');
    $page->clear('input[value="Partners"]');

    cmWaitUntil($page, 'document.querySelector(\'[aria-label="More actions for https://example.org/"]\') !== null');
});
