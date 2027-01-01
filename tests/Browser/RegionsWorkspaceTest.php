<?php

declare(strict_types=1);

use App\Domain\Contents\Models\Content;
use App\Domain\Fields\BuiltInFields;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

/*
 * Structure › Regions on one screen: a region chosen from the list, its cards
 * added, edited in place, moved and published without opening the editor.
 */
beforeEach(function (): void {
    // TestCase turns Vite off for PHP tests; a real browser needs core's built script and styles.
    $this->withVite();
    $this->seed(RoleSeeder::class);
    config(['app.url' => 'http://localhost', 'teme.theme_paths' => []]);
    themeActivate('default');

    // Each request starts afresh, as on a real server.
    Event::listen(RequestHandled::class, function (): void {
        app()->forgetScopedInstances();
        auth()->forgetGuards();
        app('session.store')->flush();
        app('cookie')->flushQueuedCookies();
    });

    $this->editor = User::factory()->create()->assignRole('editor');
    $this->actingAs($this->editor)->get('/admin/regions')->assertOk();
});

it('fills a region, adds a callout and edits it in place, moves it, saves a draft and publishes', function (): void {
    $page = cmNavigate(cmSignIn($this->editor)->resize(1280, 900), '/admin/regions');

    $page->click('[data-test="region-create"]');
    cmWaitUntil($page, "document.querySelector('[data-test=\"region-panel\"]') !== null");

    // Text first, then a callout, each filled in its own dialog.
    $page->click('[data-test="region-add-card"]')
        ->click('[data-test="add-card-dialog"] [data-card="paragraph"]');
    cmWaitUntil($page, "document.querySelector('[data-test=\"region-card-editor\"] .ProseMirror') !== null");
    $page->type('[data-test="region-card-editor"] .ProseMirror', 'Harbour');
    cmWaitUntil($page, "document.querySelector('[data-test=\"region-card-editor\"] .ProseMirror').innerText.includes('Harbour')");
    $page->click('[data-test="edit-card-done"]');
    cmWaitUntil($page, "document.querySelector('[data-test=\"edit-card-dialog\"]') === null");

    cmWaitUntil($page, "document.querySelector('[data-test=\"region-fill\"]').textContent.includes('1 of 5 slot used')");

    $page->click('[data-test="region-add-card"]')
        ->click('[data-test="add-card-dialog"] [data-card="callout"]');
    cmWaitUntil($page, "document.querySelector('[data-test=\"region-card-editor\"] [data-node-view-wrapper]') !== null");
    cmNoJavaScriptErrors($page);
    $page->type('[data-test="region-card-editor"] [aria-label="Callout text"]', 'Ferries run late on Fridays');
    $page->click('[data-test="edit-card-done"]');
    cmWaitUntil($page, "document.querySelectorAll('[data-test=\"region-card-row\"]').length === 2 && document.body.innerText.includes('Ferries run late on Fridays')");

    // The callout to the top.
    $page->click('[data-test="region-card-row"][data-block="callout"] button[aria-label^="Move"][aria-label$="up"]');
    cmWaitUntil($page, "document.querySelector('[data-test=\"region-card-row\"]').dataset.block === 'callout'")
        ->assertPresent('[data-test="region-fill"]')
        ->assertSeeIn('[data-test="region-fill"]', '2 of 5 slots used')
        ->assertScript("document.querySelectorAll('[data-test=\"region-card-row\"]').length", 2)
        ->assertSeeIn('[data-test="region-unpublished"]', 'Changes not published yet');

    $page->click('[data-test="region-save-draft"]');
    cmWaitUntil($page, "document.body.innerText.includes('Draft saved.')");
    $page->click('[data-test="region-publish"]');
    cmWaitUntil($page, "document.body.innerText.includes('Published. Readers see it on their next page.')")
        ->assertNotPresent('[data-test="region-unpublished"]');
    cmNoJavaScriptErrors($page);

    $region = Content::query()->where('type', 'region')->firstOrFail();

    expect($region->status)->toBe('published')
        ->and(array_column($region->publishedRevision?->document['content'] ?? [], 'type'))->toBe(['callout', 'paragraph'])
        ->and(json_encode($region->publishedRevision?->document))->toContain('Harbour');
});

it('opens each card’s own form in place', function (string $card): void {
    $region = regionCreate($this->editor, 'default');
    regionSave($region, $this->editor, [regionCardNode($card)]);

    $page = cmNavigate(cmSignIn($this->editor)->resize(1280, 900), '/admin/regions?region=after-content');
    cmWaitUntil($page, "document.querySelector('[data-test=\"region-card-row\"]') !== null");
    $page->click('[data-test="region-card-row"] button:has-text("Edit")');
    cmWaitUntil($page, "document.querySelector('[data-test=\"region-card-editor\"] [data-node-view-wrapper]') !== null");
    cmNoJavaScriptErrors($page);
    $page->click('[data-test="edit-card-done"]');
    cmWaitUntil($page, "document.querySelector('[data-test=\"edit-card-dialog\"]') === null && document.querySelectorAll('[data-test=\"region-card-row\"]').length === 1");
    cmNoJavaScriptErrors($page);
})->with(['callout', 'button', 'image', 'gallery', 'video', 'audio', 'embed', 'snippet', 'faq', 'steps', 'featured-posts']);

it('edits Featured posts in a window that keeps its words, its place and its changes (issues 1892 to 1897)', function (int $width, string $scheme): void {
    lscrPrefer($this->editor, ['appearance.mode' => $scheme]);
    $region = regionCreate($this->editor, 'default');
    regionSave($region, $this->editor, [['type' => 'featured-posts', 'attrs' => ['id' => (string) Str::ulid(), 'heading' => 'Related', 'source' => 'latest', 'type' => 'post', 'count' => 3]]]);

    $dialog = '[data-test="edit-card-dialog"]';
    $heading = 'document.querySelector(\'[data-test="region-card-editor"] input[type="text"], [data-test="region-card-editor"] input:not([type])\')';
    $page = cmNavigate(cmSignIn($this->editor)->resize($width, 700), '/admin/regions?region=after-content');
    $open = function () use ($page, $dialog, $heading): void {
        cmWaitUntil($page, "document.querySelector('[data-test=\"region-card-row\"]') !== null");
        $page->click('[data-test="region-card-row"] button:has-text("Edit")');
        cmWaitUntil($page, "{$heading} !== null");
        shellSettled($page, $dialog);
    };

    // Unchanged, it closes at once.
    $open();
    $page->keys($dialog, 'Escape');
    cmWaitUntil($page, "document.querySelector('{$dialog}') === null");

    $open();
    // One switch, with its three choices, in the admin's own type.
    $page->assertScript('document.querySelectorAll(\'[data-test="region-card-editor"] [aria-label="Which posts"]\').length', 1)
        ->assertScript('getComputedStyle(document.querySelector(\'[data-test="region-card-editor"] [aria-label="Which posts"]\')).fontFamily === getComputedStyle(document.body).fontFamily', true);
    $page->click('[data-test="region-card-editor"] [role="radio"]:has-text("Random")')
        ->assertSee('A random mix of published items, old and new. It changes every day.')
        ->assertSee('Random: 3 posts, changed every day');

    // The head and the buttons stay above what scrolls under them.
    $page->assertScript(<<<'JS'
        (() => {
            const body = document.querySelector('[data-test="edit-card-dialog"] [data-slot="responsive-dialog-body"]');
            const covered = [];
            for (let top = 0; top <= body.scrollHeight; top += 40) {
                body.scrollTop = top;
                for (const slot of ['dialog-title', 'dialog-footer']) {
                    const part = body.querySelector(`[data-slot="${slot}"]`);
                    const box = part.getBoundingClientRect();
                    const hit = document.elementFromPoint(box.left + 4, box.top + box.height / 2);
                    if (!part.contains(hit)) covered.push(`${slot} at ${top}: ${hit?.outerHTML.slice(0, 80)}`);
                }
            }
            body.scrollTop = 0;
            const close = document.querySelector('[data-test="edit-card-dialog"] > button:last-child');
            const cross = close.getBoundingClientRect();
            if (!close.contains(document.elementFromPoint(cross.left + cross.width / 2, cross.top + cross.height / 2))) covered.push('Close');
            return covered.join('; ');
        })()
        JS, '');
    cmNoAccessibilityIssues($page, 3);
    $page->screenshot(false, "edit-card-{$scheme}-{$width}");

    // Selected words keep a colour that shows on the box, in it and after leaving it. Read in one go: the
    // editor takes its own class off again as the selection changes, a moment later (issue 1926).
    $page->assertScript(<<<JS
        (() => {
            const heading = {$heading};
            heading.closest('.ProseMirror').classList.add('ProseMirror-hideselection');
            heading.focus();
            heading.select();
            const ground = getComputedStyle(heading, '::selection').backgroundColor;
            heading.blur();
            heading.closest('.ProseMirror').classList.add('ProseMirror-hideselection');

            return ground !== 'rgba(0, 0, 0, 0)' && getComputedStyle(heading, '::selection').color === getComputedStyle(heading).color;
        })()
        JS, true);

    // Changed: a click outside keeps it open, and Escape asks.
    if ($width > 860) {
        $page->script("document.querySelector('[data-slot=\"dialog-overlay\"]').dispatchEvent(new PointerEvent('pointerdown', { bubbles: true, pointerType: 'mouse' }))");
        cmSettled($page);
        $page->assertPresent($dialog)->assertMissing('[data-test="edit-card-leave"]');
    }

    $page->keys($dialog, 'Escape');
    cmWaitUntil($page, "document.querySelector('[data-test=\"edit-card-leave\"]') !== null");
    shellSettled($page, '[data-test="edit-card-leave"]');
    $page->assertSee('Your changes to Featured posts are not saved, and leaving discards them.');
    cmNoAccessibilityIssues($page, 3);
    $page->click('[data-test="edit-card-stay"]');
    cmWaitUntil($page, "document.querySelector('[data-test=\"edit-card-leave\"]') === null");
    $page->assertSee('Random: 3 posts, changed every day');

    $page->click('[data-test="edit-card-done"]');
    cmWaitUntil($page, "document.querySelector('{$dialog}') === null");
    $page->click('[data-test="region-save-draft"]');
    cmWaitUntil($page, "document.body.innerText.includes('Draft saved.')");
    expect(json_encode(Content::query()->findOrFail($region->id)->workingRevision?->document))->toContain('"source":"random"');

    // Changed again and let go: the card stays as it was.
    $open();
    $page->click('[data-test="region-card-editor"] [role="radio"]:has-text("Automatic")')
        ->click("{$dialog} button:has-text(\"Cancel\")");
    cmWaitUntil($page, "document.querySelector('[data-test=\"edit-card-leave\"]') !== null");
    shellSettled($page, '[data-test="edit-card-leave"]');
    $page->click('[data-test="edit-card-discard"]');
    cmWaitUntil($page, "document.querySelector('{$dialog}') === null");
    $open();
    $page->assertSee('Random: 3 posts, changed every day');
    cmNoJavaScriptErrors($page);
})->with([[1280, 'light'], [1280, 'dark'], [390, 'light']]);

it('chooses the order of a card that fills itself, and leaves out what the page shows (issues 1413 and 2003)', function (int $width): void {
    $region = regionCreate($this->editor, 'default');
    regionSave($region, $this->editor, [['type' => 'featured-posts', 'attrs' => ['id' => (string) Str::ulid(), 'source' => 'latest', 'type' => 'post', 'count' => 3]]]);
    $editor = '[data-test="region-card-editor"]';
    $page = cmNavigate(cmSignIn($this->editor)->resize($width, 900), '/admin/regions?region=after-content');
    cmWaitUntil($page, "document.querySelector('[data-test=\"region-card-row\"]') !== null");
    $page->click('[data-test="region-card-row"] button:has-text("Edit")');
    shellSettled($page, '[data-test="edit-card-dialog"]');

    $page->assertSee('3 posts, newest first')
        ->assertSee('The card fills itself and stays up to date.')
        ->click("{$editor} label:has-text(\"Leave out posts already shown on the page\")")
        ->click("{$editor} [role=\"combobox\"]:has-text(\"Newest first\")")
        ->click('[role="option"]:has-text("Title, A to Z")')
        ->assertSee('3 posts, by title, A to Z');
    cmNoAccessibilityIssues($page, 3);
    $page->screenshot(false, "card-order-{$width}");

    // Neither is asked of posts chosen by hand, and the order isn't of a mix.
    $page->click("{$editor} [role=\"radio\"]:has-text(\"Random\")")
        ->assertDontSee('Title, A to Z')
        ->assertSee('Leave out posts already shown on the page')
        ->click("{$editor} [role=\"radio\"]:has-text(\"Chosen\")")
        ->assertDontSee('Leave out posts already shown on the page')
        ->click("{$editor} [role=\"radio\"]:has-text(\"Automatic\")")
        ->click('[data-test="edit-card-done"]');
    cmWaitUntil($page, "document.querySelector('[data-test=\"edit-card-dialog\"]') === null");
    $page->click('[data-test="region-save-draft"]');
    cmWaitUntil($page, "document.body.innerText.includes('Draft saved.')");

    expect(json_encode(Content::query()->findOrFail($region->id)->workingRevision?->document))->toContain('"order":"a-z"')->toContain('"unique":true');
})->with([1280, 390]);

it('discards a region never published back to empty', function (): void {
    $region = regionCreate($this->editor, 'default');
    regionSave($region, $this->editor, [regionCardNode('callout')]);

    $page = cmNavigate(cmSignIn($this->editor)->resize(1280, 900), '/admin/regions?region=after-content');
    cmWaitUntil($page, "document.querySelector('[data-test=\"region-card-row\"]') !== null");
    $page->click('button:has-text("Discard changes")')
        ->click('[data-test="region-discard-confirm"]');
    cmWaitUntil($page, "document.body.innerText.includes('Changes discarded.') && document.querySelector('[data-test=\"region-card-row\"]') === null");

    expect(Content::query()->findOrFail($region->id)->workingRevision?->document['content'] ?? [])->toBe([]);
});

it('stacks a card row’s buttons under its name in a narrow panel, and passes axe', function (): void {
    $region = regionCreate($this->editor, 'default');
    regionSave($region, $this->editor, [regionCardNode('callout'), docText('Hello')]);

    $page = cmNavigate(cmSignIn($this->editor)->resize(375, 812), '/admin/regions?region=after-content');
    cmWaitUntil($page, "document.querySelector('[data-test=\"region-card-row\"]') !== null");

    $sideways = $page->script(<<<'JS'
        () => Math.max(0, document.documentElement.scrollWidth - document.documentElement.clientWidth)
        JS);

    expect($sideways)->toBe(0)
        ->and(cmAxeViolations($page))->toBe([]);
    cmNoJavaScriptErrors($page);
});

it('hides a card and keeps it, says so in the full editor, and shows it again (issue 1905)', function (): void {
    $callout = regionCardNode('callout');
    $region = regionCreate($this->editor, 'default');
    regionSave($region, $this->editor, [$callout, docText('Hello')]);
    $hidden = fn (): array => $region->fresh()->publishedRevision?->fields[BuiltInFields::HIDDEN_CARDS] ?? [];

    $page = cmNavigate(cmSignIn($this->editor)->resize(1280, 900), '/admin/regions?region=after-content');
    $row = '[data-test="region-card-row"][data-block="callout"]';
    cmWaitUntil($page, "document.querySelector('{$row}') !== null");
    $page->click("{$row} [data-test=\"region-card-hide\"]");
    cmWaitUntil($page, "document.querySelector('{$row} [data-slot=\"badge\"]')?.textContent === 'Hidden' && document.querySelector('{$row} [data-test=\"region-card-hide\"]').textContent === 'Show'")
        ->assertSeeIn('[data-test="region-fill"]', '2 of 5 slots used')
        ->assertSeeIn('[data-test="region-unpublished"]', 'Changes not published yet');
    expect(cmAxeViolations($page))->toBe([]);

    $page->click('[data-test="region-publish"]');
    cmWaitUntil($page, "document.body.innerText.includes('Published. Readers see it on their next page.')");
    expect($hidden())->toBe([$callout['attrs']['id']]);

    cmEditorSettled(cmNavigate($page, "/admin/content/{$region->id}/edit"));
    cmWaitUntil($page, "document.querySelector('[data-test=\"region-hidden\"]')?.textContent.startsWith('1 card isn’t shown on the site.') === true");

    cmNavigate($page, '/admin/regions?region=after-content');
    cmWaitUntil($page, "document.querySelector('{$row} [data-slot=\"badge\"]') !== null");
    $page->click("{$row} [data-test=\"region-card-hide\"]");
    cmWaitUntil($page, "document.querySelector('{$row} [data-slot=\"badge\"]') === null");
    $page->click('[data-test="region-publish"]');
    cmWaitUntil($page, "document.body.innerText.includes('Published. Readers see it on their next page.')");
    expect($hidden())->toBe([]);
    cmNoJavaScriptErrors($page);
});

it('keeps long region names inside the list, wrapped, clear of the chosen region', function (): void {
    // The good theme, with regions named as a real theme names them.
    // A theme's code is its folder's name, so the copy keeps the name good, in a folder of its own.
    $parent = sys_get_temp_dir().'/teme-long-regions-'.bin2hex(random_bytes(4));
    $folder = $parent.'/good';
    File::copyDirectory(base_path('tests/Fixtures/themes/good'), $folder);
    $manifest = json_decode((string) file_get_contents($folder.'/teme-theme.json'), true);
    $manifest['regions'] = [
        'after-content' => ['label' => 'After the article', 'max' => 5],
        'also-today' => ['label' => 'Front page: also today (three stories beside the cover)', 'max' => 1],
        'header-ad' => ['label' => 'Header banner: ad below the top of every page (728 × 90)', 'max' => 1],
        'side-ad' => ['label' => 'Article side column ad (300 × 600)', 'max' => 1],
        'more' => ['label' => 'Recommended stories on search and 404', 'max' => 1],
    ];
    file_put_contents($folder.'/teme-theme.json', json_encode($manifest, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
    config(['teme.theme_paths' => [$folder]]);
    themeActivate('good');

    try {
        $this->actingAs($this->editor)->get('/admin/regions')->assertOk();
        $page = cmNavigate(cmSignIn($this->editor)->resize(1280, 900), '/admin/regions');
        cmWaitUntil($page, "document.querySelectorAll('[data-test=\"region-choice\"]').length === 5");

        $at = cmScriptArray($page, <<<'JS'
            () => {
                const list = document.querySelector('nav[aria-label="Regions"]').getBoundingClientRect();
                const panel = document.querySelector('section[aria-labelledby="chosen-region"]').getBoundingClientRect();
                const choices = [...document.querySelectorAll('[data-test="region-choice"]')];

                return {
                    widest: Math.max(...choices.map((choice) => choice.getBoundingClientRect().right)),
                    listRight: list.right,
                    panelLeft: panel.left,
                    wrapped: choices.some((choice) => choice.getBoundingClientRect().height > 40),
                };
            }
            JS);

        expect($at['widest'])->toBeLessThanOrEqual($at['listRight'] + 0.5)
            ->and($at['listRight'])->toBeLessThanOrEqual($at['panelLeft'])
            ->and($at['wrapped'])->toBeTrue();
    } finally {
        File::deleteDirectory($parent);
    }
});

/**
 * Two regions of the theme `open`, each holding a button, saved and not yet published.
 *
 * @return array{0: Content, 1: Content}
 */
function regionsPair(User $editor): array
{
    config(['teme.theme_paths' => [base_path('tests/Fixtures/themes/open')]]);
    themeActivate('open');

    $sidebar = regionCreate($editor, 'open', 'sidebar');
    regionSave($sidebar, $editor, [regionCardNode('button')]);
    $narrow = regionCreate($editor, 'open', 'narrow');
    regionSave($narrow, $editor, [regionCardNode('button')]);

    return [$sidebar, $narrow];
}

/** The number of requests the page has made for one region's visit since its timings were last cleared. */
function regionRequests(mixed $page, string $key): int
{
    return (int) cmAnswer($page, "performance.getEntriesByType('resource').filter((entry) => entry.name.includes('region={$key}')).length", 'regionRequests');
}

it('fetches a region while the pointer rests on it, so choosing it asks the server for nothing', function (): void {
    regionsPair($this->editor);

    $page = cmNavigate(cmSignIn($this->editor)->resize(1280, 900), '/admin/regions?region=sidebar');
    cmWaitUntil($page, "document.querySelector('[data-test=\"region-card-row\"]') !== null");

    $page->hover('[data-test="region-choice"][data-region="narrow"]');
    cmWaitUntil($page, "performance.getEntriesByType('resource').some((entry) => entry.name.includes('region=narrow'))");
    cmAnswer($page, 'performance.clearResourceTimings()', 'regionRequests');

    $page->click('[data-test="region-choice"][data-region="narrow"]');
    cmWaitUntil($page, "document.querySelector('[data-test=\"region-choice\"][data-region=\"narrow\"]').getAttribute('aria-current') === 'page' && document.querySelector('[data-test=\"region-card-row\"]') !== null");
    cmWaitUntil($page, "document.querySelector('#chosen-region').innerText === 'Narrow'");

    expect(regionRequests($page, 'narrow'))->toBe(0);
    cmNoJavaScriptErrors($page);
});

it('keeps a region already opened, so going back to it asks the server for nothing', function (): void {
    regionsPair($this->editor);

    $page = cmNavigate(cmSignIn($this->editor)->resize(1280, 900), '/admin/regions?region=sidebar');
    cmWaitUntil($page, "document.querySelector('[data-test=\"region-card-row\"]') !== null");

    $page->click('[data-test="region-choice"][data-region="narrow"]');
    cmWaitUntil($page, "document.querySelector('#chosen-region').innerText === 'Narrow'");
    $page->click('[data-test="region-choice"][data-region="sidebar"]');
    cmWaitUntil($page, "document.querySelector('#chosen-region').innerText === 'Sidebar'");
    cmAnswer($page, 'performance.clearResourceTimings()', 'regionRequests');

    $page->click('[data-test="region-choice"][data-region="narrow"]');
    cmWaitUntil($page, "document.querySelector('#chosen-region').innerText === 'Narrow'");

    expect(regionRequests($page, 'narrow'))->toBe(0);
});

it('shows a region as published when it is chosen again after publishing it', function (): void {
    regionsPair($this->editor);

    $page = cmNavigate(cmSignIn($this->editor)->resize(1280, 900), '/admin/regions?region=sidebar');
    cmWaitUntil($page, "document.querySelector('[data-test=\"region-card-row\"]') !== null");

    // Looked at, so its visit is kept with its changes still unpublished.
    $page->hover('[data-test="region-choice"][data-region="narrow"]');
    cmWaitUntil($page, "performance.getEntriesByType('resource').some((entry) => entry.name.includes('region=narrow'))");

    $page->click('[data-test="region-choice"][data-region="narrow"]');
    cmWaitUntil($page, "document.querySelector('#chosen-region').innerText === 'Narrow' && document.querySelector('[data-test=\"region-unpublished\"]') !== null");
    $page->click('[data-test="region-publish"]');
    cmWaitUntil($page, "document.body.innerText.includes('Published. Readers see it on their next page.')");

    $page->click('[data-test="region-choice"][data-region="sidebar"]');
    cmWaitUntil($page, "document.querySelector('#chosen-region').innerText === 'Sidebar'");
    $page->click('[data-test="region-choice"][data-region="narrow"]');
    cmWaitUntil($page, "document.querySelector('#chosen-region').innerText === 'Narrow' && document.querySelector('[data-test=\"region-panel\"]') !== null");

    $page->assertSeeIn('#chosen-region', 'Narrow')
        ->assertNotPresent('[data-test="region-unpublished"]');
    expect(cmAnswer($page, "document.querySelector('section[aria-labelledby=\"chosen-region\"]').innerText.includes('Published')", 'regionRequests'))->toBeTrue();
    cmNoJavaScriptErrors($page);
});

it('forgets a card let go outside the list, so it isn’t left faded or moved by a later drop (issue 1704)', function (): void {
    $region = regionCreate($this->editor, 'default', 'after-content');
    regionSave($region, $this->editor, [docText('Alpha'), docText('Beta')]);
    $rows = "[...document.querySelectorAll('[data-test=\"region-card-row\"]')].map((row) => ['Alpha', 'Beta'].find((word) => row.textContent.includes(word))).join('|')";
    $drag = fn (string $type, int $row): string => "document.querySelectorAll('[data-test=\"region-card-row\"]')[{$row}].dispatchEvent(new DragEvent('{$type}', { bubbles: true, cancelable: true, dataTransfer: new DataTransfer() }))";
    $page = cmNavigate(cmSignIn($this->editor)->resize(1280, 900), '/admin/regions?region=after-content');
    cmWaitUntil($page, "({$rows}) === 'Alpha|Beta'");

    $page->script($drag('dragstart', 0));
    cmWaitUntil($page, "document.querySelector('[data-test=\"region-card-row\"].opacity-50') !== null");
    $page->script($drag('dragend', 0));
    cmWaitUntil($page, "document.querySelector('[data-test=\"region-card-row\"].opacity-50') === null");

    $page->script($drag('drop', 1));
    cmSettled($page);

    expect($page->script("() => {$rows}"))->toBe('Alpha|Beta');
});

it('brings back only the card whose removal is undone (issue 1703)', function (): void {
    $region = regionCreate($this->editor, 'default', 'after-content');
    regionSave($region, $this->editor, [docText('Alpha'), docText('Beta'), docText('Gamma')]);
    $rows = "[...document.querySelectorAll('[data-test=\"region-card-row\"]')].map((row) => ['Alpha', 'Beta', 'Gamma'].find((word) => row.textContent.includes(word))).join('|')";
    $page = cmNavigate(cmSignIn($this->editor)->resize(1280, 900), '/admin/regions?region=after-content');
    cmWaitUntil($page, "({$rows}) === 'Alpha|Beta|Gamma'");

    $page->click('[data-test="region-card-row"] >> nth=0 >> button[aria-label^="Remove"]');
    cmWaitUntil($page, "({$rows}) === 'Beta|Gamma'");
    $page->script("window.firstUndo = [...document.querySelectorAll('[data-sonner-toast] button')].find((button) => button.textContent === 'Undo')");
    $page->click('[data-test="region-card-row"] >> nth=0 >> button[aria-label^="Remove"]');
    cmWaitUntil($page, "({$rows}) === 'Gamma'");
    $page->script('window.firstUndo.click()');
    cmWaitUntil($page, "({$rows}) === 'Alpha|Gamma'");
});
