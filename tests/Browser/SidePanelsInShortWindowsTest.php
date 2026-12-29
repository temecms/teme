<?php

declare(strict_types=1);

use App\Domain\Contents\Models\Content;
use App\Domain\Fields\BuiltInFields;
use App\Domain\Plugins\Contributions\DeclaredSettings;
use App\Domain\Settings\SettingsRegistry;
use App\Domain\Support\Security\Elevation;
use App\Domain\Support\Security\OperatorElevation;
use App\Domain\Taxonomy\Models\Term;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Tests\Fixtures\Plugins\PluginFixtures;
use Tests\Fixtures\Site\Movies;

uses(RefreshDatabase::class);

// The side panels of the lists in a short window (issue 1216): the fields
// scroll under the heading, Save and Cancel stay in view below them, and the
// fields line up with the heading.

beforeEach(function (): void {
    // TestCase turns Vite off for PHP tests; the admin in a real browser needs its script.
    $this->withVite();
    $this->seed(RoleSeeder::class);
    config(['teme.theme_paths' => []]);
    themeActivate('default');

    // Each request starts afresh, as on a real server.
    Event::listen(RequestHandled::class, function (): void {
        app()->forgetScopedInstances();
        auth()->forgetGuards();
        app('session.store')->flush();
        app('cookie')->flushQueuedCookies();
    });

    $this->editor = User::factory()->create(['name' => 'Eve Editor'])->assignRole('editor');
    $world = taxonomyTerm('category', 'World');
    $tags = array_map(fn (string $name): string => taxonomyTerm('tag', $name)->id, ['Elections', 'Harbours', 'Markets', 'Rain', 'Trains']);
    $this->title = 'A headline long enough to need two lines in the Quick edit panel, about the harbour, the market and the trains';
    $this->post = typesDraft($this->editor, 'post', $this->title, [$world->id, ...$tags]);
    $this->rail = taxonomyTerm('category', 'Rail');

    // Where a panel's parts are: Save's bottom edge, the window's height, the fields' scrolling, the heading's and a label's left edges.
    $this->measure = fn (string $fields, string $actions): string => <<<JS
        (() => {
            const fields = document.querySelector('[data-test="{$fields}"]');
            const save = [...document.querySelectorAll('[data-test="{$actions}"] button')].find((button) => button.textContent.trim() === 'Save');
            const title = document.querySelector('[data-slot="sheet-title"]');
            // The leftmost: Quick edit's first label sits beside the picture (issue 1234).
            const labelLeft = Math.min(...[...fields.querySelectorAll('label')].map((label) => label.getBoundingClientRect().left));

            return JSON.stringify({
                saveBottom: Math.round(save.getBoundingClientRect().bottom),
                height: window.innerHeight,
                scrolls: fields.scrollHeight > fields.clientHeight,
                titleLeft: Math.round(title.getBoundingClientRect().left),
                labelLeft: Math.round(labelLeft),
            });
        })()
        JS;

    // Warm the screens before the browser's first visit (I-638).
    $this->actingAs($this->editor)->get(route('content.index', ['type' => 'posts']))->assertOk();
    $this->actingAs($this->editor)->get(route('terms.index', ['taxonomy' => 'categories']))->assertOk();
});

it('keeps Quick edit’s Save in view in a short window, scrolls its fields to the last one, shows the whole title and saves with Save', function (): void {
    $page = cmNavigate(cmSignIn($this->editor)->resize(1280, 600), '/admin/posts')
        ->click("[aria-label=\"Actions for {$this->title}\"] [data-action=\"quick-edit\"]");

    shellSettled($page, '[data-slot="sheet-content"], [data-slot="sheet-overlay"]');
    $before = json_decode((string) $page->script(($this->measure)('quick-edit-fields', 'quick-edit-actions')), true);

    // The title box shows the whole headline: nothing of it is hidden.
    $page->assertScript("(() => { const box = document.querySelector('[data-slot=\"sheet-content\"] textarea[name=\"title\"]'); return box.scrollHeight <= box.clientHeight + 1 && box.value.length > 60; })()", true);

    // Tags are the last field: scrolled to the end, their chips are in view, above Save.
    $page->script("document.querySelector('[data-test=\"quick-edit-fields\"]').scrollTop = 1e6");
    $page->assertScript(<<<'JS'
        (() => {
            const fields = document.querySelector('[data-test="quick-edit-fields"]');
            const last = [...fields.querySelectorAll('button')].filter((button) => button.getBoundingClientRect().height > 0).at(-1);
            const box = last.getBoundingClientRect();
            const area = fields.getBoundingClientRect();

            return box.top >= area.top && box.bottom <= area.bottom;
        })()
        JS, true);

    $page->click('[data-test="quick-edit-actions"] >> text="Save"');
    cmWaitUntil($page, "document.querySelector('[data-slot=\"sheet-content\"]') === null");

    expect($before)->toMatchArray(['scrolls' => true])
        ->and($before['saveBottom'])->toBeLessThanOrEqual($before['height'])
        ->and($before['labelLeft'])->toBe($before['titleLeft'])
        ->and(Content::query()->find($this->post->id)?->workingRevision?->title)->toBe($this->title);
});

it('saves Quick edit’s title with Enter, with no line break in it', function (): void {
    $page = cmNavigate(cmSignIn($this->editor)->resize(1280, 600), '/admin/posts')
        ->click("[aria-label=\"Actions for {$this->title}\"] [data-action=\"quick-edit\"]");

    shellSettled($page, '[data-slot="sheet-content"], [data-slot="sheet-overlay"]')
        ->type('[data-slot="sheet-content"] textarea[name="title"]', 'Trains return to the harbour')
        ->keys('[data-slot="sheet-content"] textarea[name="title"]', 'Enter');

    cmWaitUntil($page, "document.querySelector('[data-slot=\"sheet-content\"]') === null");

    expect(Content::query()->find($this->post->id)?->workingRevision?->title)->toBe('Trains return to the harbour');
});

it('changes the picture and a field in each of Quick edit’s groups, on a phone and a computer, light and dark (issue 1234)', function (int $width, int $height, string $save, string $scheme): void {
    Storage::fake('media');
    Storage::fake('media-originals');
    $picture = mediaUpload($this->editor, mediaJpeg(400, 300), 'harbour.jpg');
    lscrPrefer($this->editor, ['appearance.mode' => $scheme]);
    $page = cmNavigate(cmSignIn($this->editor)->resize($width, $height), '/admin/posts')
        ->click("[aria-label=\"Actions for {$this->title}\"] [data-action=\"quick-edit\"]");
    shellSettled($page, '[data-slot="sheet-content"], [data-slot="sheet-overlay"]');

    $page->assertSeeIn('[data-slot="sheet-description"]', 'Draft · last changed today');
    $laidOut = json_decode((string) $page->script(<<<'JS'
        (() => {
            const box = (selector) => document.querySelector(selector).getBoundingClientRect();
            const sheet = box('[data-slot="sheet-content"]');
            const image = box('[data-test="quick-edit-image"]');
            const title = box('[data-slot="sheet-content"] textarea[name="title"]');
            const actions = [...document.querySelectorAll('[data-test="quick-edit-actions"] :is(button, a)')];

            return JSON.stringify({
                // Against the overlay, which leaves the page's scrollbar its strip.
                wide: Math.round(sheet.width) === Math.min(480, Math.round(box('[data-slot="sheet-overlay"]').width)),
                beside: image.right <= title.left && image.top < title.bottom,
                groups: [...document.querySelectorAll('[data-test="quick-edit-fields"] h3')].map((heading) => heading.textContent),
                actions: actions.map((action) => action.textContent.trim()),
                within: actions.every((action) => action.getBoundingClientRect().right <= sheet.right && action.getBoundingClientRect().bottom <= window.innerHeight),
                sideways: document.querySelector('[data-test="quick-edit-fields"]').scrollWidth > document.querySelector('[data-test="quick-edit-fields"]').clientWidth,
            });
        })()
        JS), true);

    expect($laidOut)->toBe([
        'wide' => true,
        'beside' => true,
        'groups' => ['The post', 'Sorting'],
        'actions' => ['Open in the editor', 'Cancel', 'Save'],
        'within' => true,
        'sideways' => false,
    ])
        ->and($page->script('() => document.querySelector(\'[data-test="quick-edit-actions"] a\').getAttribute("href")'))->toEndWith(route('content.edit', $this->post->id, false))
        ->and($page->script('() => document.querySelector(\'[name="featured_image_alt"]\')'))->toBeNull();

    // The picture: chosen from the library, then its alt text shows.
    $page->click('[data-test="quick-edit-image"]');
    shellSettled($page, '[data-slot="dialog-content"]');
    cmWaitUntil($page, "document.querySelector('[role=\"option\"][data-media-id=\"{$picture->id}\"]') !== null")
        ->click("[role=\"option\"][data-media-id=\"{$picture->id}\"]");
    cmWaitUntil($page, "document.querySelector('[data-test=\"media-modal-status\"]').textContent === '1 file selected'")
        ->click('[data-test="media-modal-use"]');
    cmWaitUntil($page, 'document.querySelector(\'[data-test="quick-edit-image"] img\') !== null && document.querySelector(\'[name="featured_image_alt"]\') !== null && document.querySelector(\'[data-slot="dialog-content"]\') === null');

    expect(cmAxeViolations($page))->toBe([]);

    // A field in each group: the address, and a tag taken off with its × (issue 1282).
    $page->type('[name="featured_image_alt"]', 'Boats at the quay')
        ->type('[data-slot="sheet-content"] [name="slug"]', 'trains-return')
        ->click('[data-slot="sheet-content"] [aria-label="Remove Rain"]');

    if ($save === 'Enter') {
        $page->keys('[data-slot="sheet-content"] textarea[name="title"]', 'Enter');
    } else {
        $page->click('[data-test="quick-edit-actions"] >> text="Save"');
    }

    cmWaitUntil($page, "document.querySelector('[data-slot=\"sheet-content\"]') === null");
    $post = Content::query()->findOrFail($this->post->id);

    expect($post->slug)->toBe('trains-return')
        ->and($post->workingRevision?->fields[BuiltInFields::FEATURED_IMAGE])->toBe(['id' => $picture->id, 'alt' => 'Boats at the quay', 'decorative' => false])
        ->and(array_column($this->actingAs($this->editor)->get(route('content.index', ['type' => 'posts']))->inertiaProps('rows')[0]['terms']['tag'], 'name'))->toBe(['Elections', 'Harbours', 'Markets', 'Trains']);
})->with([
    'a phone, saved with Enter' => [390, 844, 'Enter', 'light'],
    'a computer, saved with Save' => [1280, 800, 'Save', 'dark'],
]);

it('takes a tag off the moment its × is clicked, so a save right after it can’t send it (issue 1282)', function (): void {
    $page = cmNavigate(cmSignIn($this->editor)->resize(1280, 800), '/admin/posts')
        ->click("[aria-label=\"Actions for {$this->title}\"] [data-action=\"quick-edit\"]");
    shellSettled($page, '[data-slot="sheet-content"], [data-slot="sheet-overlay"]');

    // What the form would send once the click is handled, before the browser takes its next event.
    $sent = $page->script(<<<'JS'
        async () => {
            const terms = () => document.querySelectorAll('[data-slot="sheet-content"] [name="terms[]"]').length;
            const before = terms();
            document.querySelector('[data-slot="sheet-content"] [aria-label="Remove Rain"]').click();

            for (let turn = 0; turn < 50; turn++) {
                await Promise.resolve();
            }

            return [before, terms()];
        }
        JS);

    expect($sent)->toBe([6, 5]);
});

it('gives the title the full width and shows no Sorting for a type with neither pictures nor terms (issue 1234)', function (): void {
    Movies::type();
    typesDraft($this->editor, 'movie', 'The Third Man');
    $page = cmNavigate(cmSignIn($this->editor)->resize(1280, 800), '/admin/movies')
        ->click('[aria-label="Actions for The Third Man"] [data-action="quick-edit"]');
    shellSettled($page, '[data-slot="sheet-content"], [data-slot="sheet-overlay"]');

    expect(json_decode((string) $page->script(<<<'JS'
        (() => {
            const left = (selector) => Math.round(document.querySelector(selector).getBoundingClientRect().left);

            return JSON.stringify({
                image: document.querySelector('[data-test="quick-edit-image"]') !== null,
                full: left('[data-slot="sheet-content"] textarea[name="title"]') === left('[data-slot="sheet-content"] [name="slug"]'),
                groups: [...document.querySelectorAll('[data-test="quick-edit-fields"] h3')].map((heading) => heading.textContent),
            });
        })()
        JS), true))->toBe(['image' => false, 'full' => true, 'groups' => ['The movie']]);
});

it('keeps the category panel’s Save in view in a short window, its fields scrolling under the heading', function (): void {
    $page = cmSignIn($this->editor)->resize(1280, 420)
        ->navigate('/admin/categories')
        ->click('[aria-label="Actions for Rail"] >> text="Edit"');

    shellSettled($page, '[data-slot="sheet-content"], [data-slot="sheet-overlay"]');
    $measured = json_decode((string) $page->script(($this->measure)('term-edit-fields', 'term-edit-actions')), true);

    $page->type('#term-edit-name', 'Railways')
        ->click('[data-test="term-edit-actions"] >> text="Save"');
    cmWaitUntil($page, "document.querySelector('[data-slot=\"sheet-content\"]') === null");

    expect($measured)->toMatchArray(['scrolls' => true])
        ->and($measured['saveBottom'])->toBeLessThanOrEqual($measured['height'])
        ->and($measured['labelLeft'])->toBe($measured['titleLeft'])
        ->and(Term::query()->find($this->rail->id)?->name)->toBe('Railways');
});

/** Whether a panel's last field, scrolled to, and its main button both sit inside the window, the button reached without scrolling. */
function panelReached(mixed $page, string $fields, string $last, string $button): bool
{
    return (bool) $page->script(<<<JS
        () => {
            const inside = (element) => {
                const box = element.getBoundingClientRect();

                return box.height > 0 && box.top >= 0 && box.bottom <= window.innerHeight;
            };
            const button = document.querySelector('{$button}');
            const before = inside(button);
            const fields = document.querySelector('{$fields}');
            fields.scrollTop = fields.scrollHeight;

            return before && inside(button) && inside(document.querySelector('{$last}'));
        }
        JS);
}

it('reaches the language panel’s last field and its button in a short window (issue 1226)', function (): void {
    $admin = User::factory()->create()->assignRole('administrator');
    $page = cmNavigate(cmSignIn($admin)->resize(1280, 340), '/admin/settings/languages');
    $page->click('[data-test="language-add"]');
    shellSettled($page, '[data-test="language-sheet"]');

    expect(panelReached($page, '[data-test="language-fields"]', '#language-shown', '[data-test="language-save"]'))->toBeTrue()
        ->and($page->script('() => { const fields = document.querySelector("[data-test=language-fields]"); return fields.scrollHeight > fields.clientHeight; }'))->toBeTrue();
});

it('reaches the menu’s name and Rename in a short window (issue 1226)', function (): void {
    $admin = User::factory()->create()->assignRole('administrator');
    $menu = navCreate($admin, 'Main menu');
    $page = cmNavigate(cmSignIn($admin)->resize(1280, 420), "/admin/navigation/{$menu->id}");
    $page->click('text="Rename…"');
    shellSettled($page, '[data-slot="sheet-content"]');

    expect(panelReached($page, '[data-test="menu-rename-fields"]', '#menu-name', '[data-slot="sheet-footer"] button[type="submit"], [data-slot="sheet-footer"] button:last-child'))->toBeTrue();
});

it('reaches the end of a settings import’s preview and Apply in a short window (issue 1226)', function (): void {
    app()->instance(Elevation::class, new OperatorElevation);
    PluginFixtures::use('librarian');
    PluginFixtures::installed(['tests/librarian' => 'librarian']);
    $keys = array_map(fn (int $n): string => "word_{$n}", range(1, 20));
    app(SettingsRegistry::class)->group(DeclaredSettings::group('librarian', 'Librarian', 'Reads.', '1.0.0', array_map(
        fn (string $key): array => ['key' => $key, 'type' => 'text', 'label' => $key, 'description' => 'A word.'],
        $keys,
    )), 'tests/librarian');
    $admin = User::factory()->create()->assignRole('administrator');
    $file = json_encode(['teme' => '1.20.0', 'plugin' => 'librarian', 'version' => '1.0.0', 'settings' => array_fill_keys($keys, 'new'), 'leftOut' => []], JSON_THROW_ON_ERROR);

    $page = cmNavigate(cmSignIn($admin)->resize(1280, 420), '/admin/settings/plugin.librarian');
    $page->click('text="Import settings"');
    shellSettled($page, '[data-test="settings-import-sheet"]');
    $page->script('() => { const box = new DataTransfer(); box.items.add(new File(['.json_encode($file).'], "librarian-settings.json", { type: "application/json" })); const input = document.querySelector("[data-test=settings-import-file]"); input.files = box.files; input.dispatchEvent(new Event("change", { bubbles: true })); }');
    cmWaitUntil($page, "document.querySelector('[data-test=\"settings-import-preview\"]') !== null");
    $reached = panelReached($page, '[data-test="settings-import-fields"]', '[data-test="settings-import-preview"] section:last-of-type', '[data-test="settings-import-apply"]');

    // Cancel lets the file go: opened again, there is nothing to apply (issue 1700).
    $page->click('[data-test="settings-import-sheet"] button:text-is("Cancel")');
    cmWaitUntil($page, "document.querySelector('[data-test=\"settings-import-sheet\"]') === null");
    $page->click('text="Import settings"');
    shellSettled($page, '[data-test="settings-import-sheet"]');
    $page->assertScript("document.querySelector('[data-test=\"settings-import-preview\"]') === null && document.querySelector('[data-test=\"settings-import-apply\"]').disabled", true);
    PluginFixtures::forget();

    expect($reached)->toBeTrue();
});

it('reaches the end of an open file’s details in a short window, narrow or wide (issue 1226)', function (int $width): void {
    Storage::fake('media');
    Storage::fake('media-originals');
    mediaUpload($this->editor, mediaJpeg(1200, 800), 'harbour.jpg');
    $page = cmNavigate(cmSignIn($this->editor)->resize($width, 420), '/admin/media');
    shellSettled($page->click('[role="option"]:has-text("harbour")'), '[data-test="media-detail"]');
    cmWaitUntil($page, "document.querySelector('[data-test=\"media-detail\"] [data-test=\"media-trash\"]')?.disabled === false");

    // Narrow, the whole scrolls, picture and details; wide, the details scroll beside the picture.
    $page->assertScript(<<<'JS'
        (() => {
            const file = document.querySelector('[data-test="media-detail"]');
            const area = [...file.querySelectorAll('[data-slot="scroll-area"]')].find((element) => element.scrollHeight > element.clientHeight + 1);

            if (area === undefined) {
                return 'nothing scrolls';
            }

            const bottom = Math.min(window.innerHeight, file.getBoundingClientRect().bottom);
            const inView = (element) => {
                const box = element.getBoundingClientRect();

                return box.top >= area.getBoundingClientRect().top && box.bottom <= bottom;
            };

            file.querySelector('[data-test="media-trash"]').scrollIntoView({ block: 'nearest' });
            const trash = inView(file.querySelector('[data-test="media-trash"]'));
            area.scrollTop = area.scrollHeight;

            // Replace is the last control.
            return trash && inView(file.querySelector('label:has(input[type="file"])')) ? 'reached' : 'cut off';
        })()
        JS, 'reached');
})->with(['narrow' => 800, 'wide' => 1280]);
