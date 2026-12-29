<?php

declare(strict_types=1);

use App\Domain\Contents\Models\Content;
use App\Domain\Contents\Operations\Input\PublishRevisionInput;
use App\Domain\Contents\Operations\PublishRevision;
use App\Domain\Design\Operations\Input\SaveDesignDraftInput;
use App\Domain\Design\Operations\SaveDesignDraft;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Teme\Contracts\Settings\SettingsReader;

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

    // Fixture Good, in use, declares a region, settings and two places;
    // Fixture Quiet declares none; Fixture Broken asks for another Teme. Teme
    // Default, a Composer package, is installed too, listed after the theme in use.
    config(['teme.theme_paths' => [base_path('tests/Fixtures/themes/good'), base_path('tests/Fixtures/themes/quiet'), base_path('tests/Fixtures/themes/broken')]]);
    themeActivate('good');
    // As on a site that chose its theme on the screen: the writer's version,
    // not themeActivate()'s 0, which a cleared draft would take for a row
    // made only for the draft, and delete.
    DB::table('settings')->where('group_key', 'design')->update(['version' => 1]);
    $this->admin = User::factory()->create(['name' => 'Ada Admin'])->assignRole('administrator');
    regionCreate($this->admin);

    // Waits for words on the page: the plugin's assertSee() looks once.
    $this->textShown = fn (mixed $page, string $text): mixed => cmWaitUntil($page, 'document.body.innerText.includes('.json_encode($text, JSON_THROW_ON_ERROR).')');

    // Warm the screen before the browser's first visit.
    $this->actingAs($this->admin)->get('/admin/themes')->assertOk();
});

it('sets a theme’s maker apart from its website with a dot that never starts a line (issue 1932)', function (int $width): void {
    // A theme's code is its folder's name, so each copy keeps its own, in a folder of this test's.
    $parent = sys_get_temp_dir().'/teme-makers-'.bin2hex(random_bytes(4));

    foreach (['good', 'quiet'] as $code) {
        File::copyDirectory(base_path("tests/Fixtures/themes/{$code}"), "{$parent}/{$code}");
        $manifest = json_decode((string) file_get_contents("{$parent}/{$code}/teme-theme.json"), true);
        file_put_contents("{$parent}/{$code}/teme-theme.json", json_encode([...$manifest, 'requires' => ['teme' => '>=0.1'], 'author' => 'Harbour Lane Publishing Partners, LLC', 'author_url' => 'https://example.com/', 'homepage' => 'https://example.com/theme/'], JSON_UNESCAPED_SLASHES));
    }

    config(['teme.theme_paths' => ["{$parent}/good", "{$parent}/quiet"]]);
    themeActivate('good');

    try {
        $page = cmNavigate(cmSignIn($this->admin)->resize($width, 900), '/admin/themes');
        cmWaitUntil($page, 'document.querySelectorAll(\'[data-test="theme-maker-dot"]\').length === 2');
        $page->assertSee('Theme’s website')->assertDontSee('Homepage')
            ->assertScript(<<<'JS'
                [...document.querySelectorAll('[data-test="theme-maker-dot"]')].every((dot) =>
                    dot.getBoundingClientRect().left > dot.closest('[data-test="theme-maker"]').getBoundingClientRect().left + 20)
                JS, true);
        cmNoAccessibilityIssues($page, 3);
        $page->screenshot(false, "theme-maker-{$width}");
    } finally {
        File::deleteDirectory($parent);
    }
})->with([1280, 390, 300]);

it('opens Themes from the main menu, current there, and Settings no longer lists Design', function (): void {
    $page = cmSignIn($this->admin)->click('[data-slot="sidebar-menu-button"][href="/admin/themes"]');

    cmWaitUntil($page, "location.pathname === '/admin/themes' && document.querySelector('main h1')?.textContent === 'Themes'");

    $page->assertAttribute('[data-slot="sidebar-menu-button"][href="/admin/themes"]', 'data-active', 'true')
        ->navigate('/admin/settings');

    cmWaitUntil($page, "document.querySelector('[data-test=\"settings-card-general\"]') !== null");

    $page->assertScript("[...document.querySelectorAll('[data-test^=\"settings-card-\"]')].every((link) => !link.textContent.includes('Design'))");
});

it('previews a theme beside its own settings, keeps what is changed there, and stops only after asking', function (): void {
    $page = cmSignIn($this->admin)->resize(1440, 900)->navigate('/admin/themes');

    cmWaitUntil($page, "document.querySelector('[data-test=\"theme-default\"] [data-test=\"theme-preview\"]') !== null");
    $page->click('[data-test="theme-default"] [data-test="theme-preview"]');
    cmWaitUntil($page, "location.pathname === '/admin/themes/default/settings' && document.querySelector('[data-group=\"theme-settings-content\"]') !== null");

    $page->assertSeeIn('[data-test="live-preview-only"]', 'Preview. Visitors still see Fixture Good')
        ->assertSeeIn('[data-test="live-preview-kept"]', 'Kept as you go. Visitors see nothing until you activate Teme Default.')
        ->assertScript("document.querySelector('[data-test=\"design-publish\"]') === null")
        ->click('[data-group="theme-settings-content"]')
        ->click('#design-show_author_box');
    cmWaitUntil($page, "document.querySelector('[data-setting=\"show_author_box\"][data-changed=\"true\"]') !== null");
    $page->wait(1.5)->click('[data-test="theme-settings-back"]');

    // Closing leaves it previewed: its card says so, and what was changed is kept.
    cmWaitUntil($page, "location.pathname === '/admin/themes' && document.querySelector('[data-test=\"theme-default\"] [data-test=\"theme-state\"]')?.textContent === 'Previewing'");
    expect(json_decode((string) DB::table('settings')->where('group_key', 'theme.default')->value('draft_values'), true))->toBe(['show_author_box' => false]);

    // The draft's bar is for the theme in use; a preview ends on its card.
    $page->assertScript("document.querySelector('[aria-label=\"Unpublished design changes\"]') === null")
        ->click('[data-test="theme-stop"]')
        ->assertSee('Stop previewing Teme Default?')
        ->click('[role="alertdialog"] button:has-text("Stop previewing"), [role="dialog"] button:has-text("Stop previewing")');

    ($this->textShown)($page, 'Stopped previewing Teme Default.');
    cmWaitUntil($page, "document.querySelector('[data-test=\"theme-default\"] [data-test=\"theme-state\"]')?.textContent === 'Available'");

    expect(DB::table('settings')->whereNotNull('draft_values')->exists())->toBeFalse();
});

it('customises the theme in use while another is previewed, ending the preview', function (): void {
    app(SaveDesignDraft::class)->execute(new SaveDesignDraftInput(['design' => ['theme' => 'default']], (string) $this->admin->id));

    $page = cmSignIn($this->admin)->navigate('/admin/themes');
    cmWaitUntil($page, "document.querySelector('[data-test=\"theme-good\"] [data-test=\"theme-settings-link\"]') !== null");
    $page->click('[data-test="theme-good"] [data-test="theme-settings-link"]');
    cmWaitUntil($page, "location.pathname === '/admin/themes/good/settings' && document.querySelector('[data-test=\"live-preview-foot\"]') !== null");

    expect(DB::table('settings')->whereNotNull('draft_values')->exists())->toBeFalse();
});

it('passes axe on Themes in both schemes: the active theme in its own card, the others in the grid', function (string $scheme): void {
    lscrPrefer($this->admin, ['appearance.mode' => $scheme]);

    $page = cmSignIn($this->admin)->resize(1440, 900)->navigate('/admin/themes');

    cmWaitUntil($page, "document.querySelector('[data-test=\"theme-good\"] [data-test=\"theme-state\"]') !== null");

    $page->assertScript("document.querySelector('[data-test=\"theme-good\"] [data-test=\"theme-state\"]')?.textContent === 'In use'")
        ->assertScript("[...document.querySelectorAll('[data-test=\"theme-list\"] [data-test=\"theme-state\"]')].map((chip) => chip.textContent).join(', ') === 'Available, Available, Incompatible'")
        ->assertSeeIn('[data-test="theme-good"]', 'region');
    cmNoAccessibilityIssues($page, 3);

    $targets = cmSmallTargets($page);

    expect($targets['small'])->toBe([])
        ->and($targets['checked'])->toBeGreaterThan(0);
})->with(['light', 'dark']);

it('passes axe while previewing in both schemes: the groups, one group open, and its regions as chips', function (string $scheme): void {
    lscrPrefer($this->admin, ['appearance.mode' => $scheme]);
    app(SaveDesignDraft::class)->execute(new SaveDesignDraftInput(['design' => ['theme' => 'default']], (string) $this->admin->id));

    $page = cmSignIn($this->admin)->navigate('/admin/themes/default/settings');
    cmWaitUntil($page, "document.querySelector('[data-test=\"setting-groups\"]') !== null && document.querySelector('[data-test=\"live-preview-cover\"]') === null");
    cmNoAccessibilityIssues($page, 3);

    $page->click('[data-group="theme-settings-regions"]');
    cmWaitUntil($page, "document.querySelector('[data-test=\"theme-region\"]') !== null");
    $page->assertScript("document.activeElement?.dataset.test === 'setting-groups-back'")
        ->assertScript("document.querySelectorAll('[data-settings-section]').length === 1");
    cmNoAccessibilityIssues($page, 3);

    $targets = cmSmallTargets($page);

    expect($targets['small'])->toBe([])
        ->and($targets['checked'])->toBeGreaterThan(0);
})->with(['light', 'dark']);

it('activates a previewed theme with a change made a moment before, saying it is live, and lists it first as in use', function (): void {
    $page = cmSignIn($this->admin)->navigate('/admin/themes');

    cmWaitUntil($page, "document.querySelector('[data-test=\"theme-default\"] [data-test=\"theme-preview\"]') !== null");
    $page->click('[data-test="theme-default"] [data-test="theme-preview"]');
    cmWaitUntil($page, "location.pathname === '/admin/themes/default/settings' && document.querySelector('[data-group=\"theme-settings-content\"]') !== null");

    // Teme Default shows the author's box by default; the change is still waiting for its save when Activate is pressed.
    $page->click('[data-group="theme-settings-content"]')->click('#design-show_author_box')->click('[data-test="theme-activate"]');
    cmWaitUntil($page, "document.querySelector('[data-test=\"activate-question\"]') !== null");
    // It is being previewed already, so there is nothing to preview first.
    $page->assertScript("document.querySelector('[data-test=\"activate-preview-first\"]') === null")
        ->click('[data-test="activate-confirm"]');

    // Teme Default places three regions (after the article and the two on a static front page), which nobody has filled for it.
    ($this->textShown)($page, 'Teme Default is live. 3 regions stay empty until you fill them in Structure › Regions.');
    cmWaitUntil($page, "location.pathname === '/admin/themes' && document.querySelector('[data-test=\"activate-question\"]') === null");

    $page->assertScript("document.querySelector('[data-test=\"theme-default\"] [data-test=\"theme-state\"]')?.textContent === 'In use'")
        ->assertScript("document.querySelector('[data-test=\"theme-list\"]')?.firstElementChild?.getAttribute('data-test') === 'theme-good'");

    expect(json_decode((string) DB::table('settings')->where('group_key', 'theme.default')->value('overrides'), true))->toMatchArray(['show_author_box' => false])
        ->and(DB::table('settings')->whereNotNull('draft_values')->exists())->toBeFalse();
});

it('activates a theme from its card without a preview, after a question that brings menus and placed content along', function (int $width): void {
    $menu = navCreate($this->admin);
    $region = Content::query()->where('slug', 'good--after-content')->sole();
    regionSave($region, $this->admin, [regionCardNode('callout')]);
    app(PublishRevision::class)->execute(new PublishRevisionInput((string) $region->id, (string) $region->refresh()->working_revision_id, (string) $this->admin->id));

    $page = cmNavigate(cmSignIn($this->admin)->resize($width, 900), '/admin/themes');
    cmWaitUntil($page, "document.querySelector('[data-test=\"theme-default\"] [data-test=\"theme-card-activate\"]') !== null");
    $page->click('[data-test="theme-default"] [data-test="theme-card-activate"]');
    cmWaitUntil($page, "document.querySelector('[data-test=\"activate-question\"]') !== null");
    shellSettled($page, '[data-test="activate-question"]');

    $page->assertSee('Activate Teme Default?')->assertSee('Visitors see it at once. Fixture Good stays installed')
        ->assertSeeIn('[data-test="switch-regions"]', 'After the article')->assertPresent('[data-test="activate-preview-first"]');
    cmNoAccessibilityIssues($page, 3);

    $page->click('#switch-nav_primary')->click('[role="option"]:has-text("Main")')->click('[data-test="activate-confirm"]');
    ($this->textShown)($page, 'Teme Default is live.');

    expect(json_decode((string) DB::table('settings')->where('group_key', 'theme.default')->value('overrides'), true))->toBe(['nav_primary' => $menu->id])
        ->and(Content::query()->where('slug', 'default--after-content')->value('status'))->toBe('published')
        ->and((int) $page->script('() => Math.max(0, document.documentElement.scrollWidth - document.documentElement.clientWidth)'))->toBe(0);
    cmNoJavaScriptErrors($page);
})->with([390, 1366]);

it('takes the active theme\'s card to its settings page, headed by its name, with no Appearance placeholder', function (): void {
    $page = cmSignIn($this->admin)->navigate('/admin/themes');

    cmWaitUntil($page, "document.querySelector('[data-test=\"theme-good\"] [data-test=\"theme-settings-link\"]') !== null");

    // The note to General stands on the list, whatever the chosen theme.
    $page->assertScript("document.body.innerText.includes('The site’s name, tagline and brand colour stay when you change theme.')")
        ->click('[data-test="theme-good"] [data-test="theme-settings-link"]');

    cmWaitUntil($page, "location.pathname === '/admin/themes/good/settings'");

    $page->assertScript("document.querySelector('[data-test=\"live-preview-top\"] h1')?.textContent === 'Fixture Good'")
        ->assertScript("!document.body.innerText.includes('Appearance')")
        ->click('[data-group="theme-settings-menus"]')
        ->assertSeeIn('[data-test="design-menus"]', 'A menu you choose here shows once you save')
        ->click('[data-test="setting-groups-back"]')
        ->click('[data-group="theme-settings-regions"]')
        ->assertSeeIn('[data-test="theme-settings-regions-list"]', 'Open Regions')
        ->assertScript("document.querySelector('[data-test=\"theme-settings-back\"]') !== null");
});

it('draws the active theme card at 1440 with a 24px name, 3:2 pictures, two across, and See the site', function (): void {
    $page = cmSignIn($this->admin)->resize(1440, 900)->navigate('/admin/themes');

    cmWaitUntil($page, "document.querySelector('[data-test=\"theme-good\"] [data-test=\"theme-preview-site\"]') !== null");

    $layout = $page->script(<<<'JS'
        () => {
            const active = document.querySelector('[data-test="theme-good"]');
            const name = active?.querySelector('#active-theme-heading');
            const cards = [...document.querySelectorAll('[data-test="theme-list"] > li')];
            const picture = cards[0]?.querySelector('img, [aria-hidden="true"]');
            const box = picture?.getBoundingClientRect();
            const tracks = getComputedStyle(document.querySelector('[data-test="theme-list"]'))
                .gridTemplateColumns.split(' ')
                .filter(Boolean).length;

            return {
                nameSize: name ? Math.round(parseFloat(getComputedStyle(name).fontSize)) : null,
                aspect: box && box.height > 0 ? Math.round((box.width / box.height) * 100) / 100 : null,
                columns: tracks,
                previewSite: active?.querySelector('[data-test="theme-preview-site"]') !== null,
                pillOverPicture: (() => {
                    const pill = cards[0]?.querySelector('[data-test="theme-state"]');
                    const img = cards[0]?.querySelector('img');
                    if (!pill || !img) return false;
                    const p = pill.getBoundingClientRect();
                    const i = img.getBoundingClientRect();
                    return p.top >= i.top && p.bottom <= i.bottom;
                })(),
            };
        }
        JS);

    expect($layout['nameSize'])->toBe(24)
        ->and($layout['aspect'])->toBeGreaterThan(1.4)
        ->and($layout['aspect'])->toBeLessThan(1.6)
        ->and($layout['columns'])->toBe(2)
        ->and($layout['previewSite'])->toBeTrue()
        ->and($layout['pillOverPicture'])->toBeFalse();
});

it('asks before activating another theme from its settings when the switch would hide cards', function (): void {
    config(['teme.theme_paths' => [base_path('tests/Fixtures/themes/open'), base_path('tests/Fixtures/themes/good')]]);
    themeActivate('open');
    DB::table('settings')->where('group_key', 'design')->update(['version' => 1]);

    $about = [
        'type' => 'theme-card',
        'attrs' => [
            'id' => (string) Str::ulid(),
            'card' => 'open:about-me',
            'values' => ['heading' => 'Hello'],
        ],
    ];
    regionSave(regionCreate($this->admin, 'open', 'own'), $this->admin, [$about]);

    // Settings only open for the chosen theme (previewed, else live).
    app(SaveDesignDraft::class)->execute(new SaveDesignDraftInput(['design' => ['theme' => 'good']], (string) $this->admin->id));

    $this->actingAs($this->admin)->get('/admin/themes/good/settings')->assertOk();

    $page = cmSignIn($this->admin)->navigate('/admin/themes/good/settings');

    cmWaitUntil($page, "document.querySelector('[data-test=\"theme-activate\"]') !== null");
    $page->click('[data-test="theme-activate"]');

    cmWaitUntil($page, "document.querySelector('[data-test=\"activate-question\"]') !== null");
    $page->assertSeeIn('[data-test="switch-hidden-cards"]', 'About me');
});

it('keeps Themes inside the page at 375 pixels: one column of cards, nothing scrolling sideways, every target 24 pixels or more', function (): void {
    $page = cmNavigate(cmSignIn($this->admin)->resize(375, 812), '/admin/themes');

    cmWaitUntil($page, "document.querySelectorAll('[data-test=\"theme-list\"] > li').length === 3");

    $sizes = $page->script(<<<'JS'
        () => {
            const view = document.querySelector('main');
            const lefts = [...document.querySelectorAll('[data-test="theme-list"] > li')].map((card) => Math.round(card.getBoundingClientRect().left));

            return {
                page: Math.max(0, document.documentElement.scrollWidth - document.documentElement.clientWidth),
                view: view.scrollWidth <= view.clientWidth,
                columns: new Set(lefts).size,
            };
        }
        JS);

    expect($sizes)->toBe(['page' => 0, 'view' => true, 'columns' => 1]);

    $targets = cmSmallTargets($page);

    expect($targets['small'])->toBe([])
        ->and($targets['checked'])->toBeGreaterThan(0);
});

it('asks before discarding the unpublished design changes, and discards on Discard changes', function (): void {
    app(SaveDesignDraft::class)->execute(new SaveDesignDraftInput(['theme.good' => ['feed_layout' => 'grid']], (string) $this->admin->id));

    $page = cmSignIn($this->admin)->navigate('/admin/themes');

    cmWaitUntil($page, "document.querySelector('[aria-label=\"Unpublished design changes\"]') !== null");

    $page->click('[aria-label="Unpublished design changes"] [data-test="design-discard"]');

    cmWaitUntil($page, "document.querySelector('[data-test=\"design-discard-dialog\"]') !== null");
    shellSettled($page, '[data-test="design-discard-dialog"]');

    expect(DB::table('settings')->whereNotNull('draft_values')->exists())->toBeTrue();

    $page->click('Keep them');

    cmWaitUntil($page, "document.querySelector('[data-test=\"design-discard-dialog\"]') === null");

    expect(DB::table('settings')->whereNotNull('draft_values')->exists())->toBeTrue();

    $page->click('[aria-label="Unpublished design changes"] [data-test="design-discard"]');

    cmWaitUntil($page, "document.querySelector('[data-test=\"design-discard-dialog\"]') !== null");
    shellSettled($page, '[data-test="design-discard-dialog"]');

    $page->click('[data-test="design-discard-confirm"]');

    ($this->textShown)($page, 'Unpublished design changes discarded.');

    expect(DB::table('settings')->whereNotNull('draft_values')->exists())->toBeFalse();
});

it('shows the site beside the active theme\'s settings, and the frame changes when a setting does', function (): void {
    $page = cmSignIn($this->admin)->resize(1440, 900)->navigate('/admin/themes/good/settings');

    cmWaitUntil($page, "document.querySelector('[data-test=\"live-preview-frame\"]')?.contentDocument?.documentElement?.dataset?.scheme === 'auto'");

    // The signed link's bar is left out of the frame, which has its own bar around it.
    $page->assertScript("!document.querySelector('[data-test=\"live-preview-frame\"]').contentDocument.body.innerText.includes('Previewing unpublished design changes')")
        ->assertSeeIn('[data-test="live-preview-foot"]', 'No changes waiting');

    $page->click('[data-group="theme-settings-site"]')->click('[data-setting="color_scheme"] [data-slot="segmented-item"]:nth-child(3)');

    cmWaitUntil($page, "document.querySelector('[data-test=\"live-preview-frame\"]')?.contentDocument?.documentElement?.dataset?.scheme === 'dark'");

    $page->assertSeeIn('[data-test="live-preview-foot"]', '1 change not saved')
        ->assertSeeIn('[data-test="live-preview-status"]', 'Unsaved changes')
        ->assertPresent('[data-setting="color_scheme"][data-changed="true"]');

    // Nothing reached visitors.
    expect(app(SettingsReader::class)->string('theme.good', 'color_scheme'))->toBe('auto');
});

it('publishes from the foot bar, and discards with an Undo that brings the changes back', function (): void {
    $page = cmSignIn($this->admin)->resize(1440, 900)->navigate('/admin/themes/good/settings');

    cmWaitUntil($page, "document.querySelector('[data-test=\"live-preview-frame\"]')?.contentDocument?.documentElement?.dataset?.scheme === 'auto'");

    $page->click('[data-group="theme-settings-site"]')->click('[data-setting="color_scheme"] [data-slot="segmented-item"]:nth-child(3)');

    cmWaitUntil($page, "document.querySelector('[data-test=\"design-publish\"]') !== null && !document.querySelector('[data-test=\"design-publish\"]').disabled");

    $page->click('[data-test="design-discard"]');

    ($this->textShown)($page, 'Unpublished design changes discarded.');
    cmWaitUntil($page, "document.querySelector('[data-test=\"live-preview-foot\"]').innerText.includes('No changes waiting')");

    expect(DB::table('settings')->whereNotNull('draft_values')->exists())->toBeFalse();

    cmWaitUntil($page, "[...document.querySelectorAll('[data-test=\"flash-toast\"] button')].some((button) => button.textContent === 'Undo')");
    $page->click('[data-test="flash-toast"] button:not([data-test="flash-toast-dismiss"])');

    cmWaitUntil($page, "document.querySelector('[data-test=\"live-preview-foot\"]').innerText.includes('1 change not saved')");

    $page->click('[data-test="design-publish"]');

    cmWaitUntil($page, "document.querySelector('[data-test=\"live-preview-foot\"]').innerText.includes('No changes waiting')");

    expect(app(SettingsReader::class)->string('theme.good', 'color_scheme'))->toBe('dark');
});

it('asks before closing with changes that are not saved', function (): void {
    app(SaveDesignDraft::class)->execute(new SaveDesignDraftInput(['theme.good' => ['feed_layout' => 'grid']], (string) $this->admin->id));

    $page = cmSignIn($this->admin)->resize(1440, 900)->navigate('/admin/themes/good/settings');

    cmWaitUntil($page, "document.querySelector('[data-test=\"theme-settings-back\"]') !== null");

    $page->click('[data-test="theme-settings-back"]');

    cmWaitUntil($page, "document.querySelector('[data-test=\"live-preview-close-dialog\"]') !== null");
    shellSettled($page, '[data-test="live-preview-close-dialog"]');

    $page->assertPathIs('/admin/themes/good/settings')->click('[data-test="live-preview-close-anyway"]');

    cmWaitUntil($page, "location.pathname === '/admin/themes'");
});

it('shows Activate working while the switch is sent, and can\'t be pressed twice', function (): void {
    $page = cmSignIn($this->admin)->navigate('/admin/themes');

    cmWaitUntil($page, "document.querySelector('[data-test=\"theme-default\"] [data-test=\"theme-card-activate\"]') !== null");

    // Going live takes two seconds, as on a slow server.
    DB::listen(function ($query): void {
        if (str_starts_with($query->sql, 'update "settings"')) {
            sleep(2);
        }
    });

    cmClick($page, '[data-test="theme-default"] [data-test="theme-card-activate"]');
    cmWaitUntil($page, "document.querySelector('[data-test=\"activate-confirm\"]') !== null");
    cmClick($page, '[data-test="activate-confirm"]');

    // One look, while the request is still out.
    $page->assertScript(<<<'JS'
        (() => {
            const button = document.querySelector('[data-test="activate-confirm"]');
            const cancel = [...document.querySelectorAll('[data-test="activate-question"] button')].find((one) => one.textContent === 'Cancel');

            return button?.getAttribute('aria-busy') === 'true'
                && button.querySelector('[data-slot=spinner]') !== null
                && cancel?.disabled === true;
        })()
        JS, true);

    cmWaitUntil($page, "document.querySelector('[data-test=\"activate-question\"]') === null");
});

it('publishes a change made a moment before Save, and one whose draft save had failed, with the preview uncovered (issues 1541, 1542 and 1705)', function (): void {
    $page = cmSignIn($this->admin)->resize(1440, 900)->navigate('/admin/themes/good/settings');
    cmWaitUntil($page, "document.querySelector('[data-test=\"live-preview-frame\"]')?.contentDocument?.documentElement?.dataset?.scheme === 'auto'");
    $page->click('[data-group="theme-settings-site"]')->click('[data-setting="color_scheme"] [data-slot="segmented-item"]:nth-child(3)');
    cmWaitUntil($page, "document.querySelector('[data-test=\"design-publish\"]')?.disabled === false");

    // The connection drops while the next change is saved.
    $page->script("(() => { const send = XMLHttpRequest.prototype.send; window.back = () => { XMLHttpRequest.prototype.send = send; }; XMLHttpRequest.prototype.send = function () { setTimeout(() => this.dispatchEvent(new Event('error')), 10); }; })()");
    $page->click('[data-setting="color_scheme"] [data-slot="segmented-item"]:nth-child(2)');
    cmWaitUntil($page, "document.querySelector('[data-test=\"live-preview-status\"]').innerText.includes('Something didn’t go through')");
    cmWaitUntil($page, "!document.body.innerText.includes('Reloading the preview')");

    $page->script('window.back()');
    $page->click('button:has-text("All groups")')->click('[data-group="theme-settings-content"]')->click('#design-show_related')->click('[data-test="design-publish"]');
    cmWaitUntil($page, "document.querySelector('[data-test=\"live-preview-foot\"]').innerText.includes('No changes waiting')");

    expect(app(SettingsReader::class)->string('theme.good', 'color_scheme'))->toBe('light')
        ->and(app(SettingsReader::class)->bool('theme.good', 'show_related'))->toBeFalse();
});

it('doesn’t say the changes are discarded when that failed (issue 1706)', function (): void {
    app(SaveDesignDraft::class)->execute(new SaveDesignDraftInput(['theme.good' => ['feed_layout' => 'grid']], (string) $this->admin->id));
    $page = cmSignIn($this->admin)->resize(1440, 900)->navigate('/admin/themes/good/settings');
    cmWaitUntil($page, "document.querySelector('[data-test=\"design-discard\"]') !== null");
    $page->script("XMLHttpRequest.prototype.send = function () { setTimeout(() => this.dispatchEvent(new Event('error')), 10); }");
    $page->click('[data-test="design-discard"]')->wait(1);

    $page->assertDontSee('Unpublished design changes discarded.')->assertDontSee('Reloading the preview');
    expect(DB::table('settings')->whereNotNull('draft_values')->exists())->toBeTrue();
});
