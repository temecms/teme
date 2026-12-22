<?php

declare(strict_types=1);

use App\Domain\Contents\Models\Content;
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
            const label = fields.querySelector('label');

            return JSON.stringify({
                saveBottom: Math.round(save.getBoundingClientRect().bottom),
                height: window.innerHeight,
                scrolls: fields.scrollHeight > fields.clientHeight,
                titleLeft: Math.round(title.getBoundingClientRect().left),
                labelLeft: Math.round(label.getBoundingClientRect().left),
            });
        })()
        JS;

    // Warm the screens before the browser's first visit (I-638).
    $this->actingAs($this->editor)->get(route('content.index', ['type' => 'posts']))->assertOk();
    $this->actingAs($this->editor)->get(route('terms.index', ['taxonomy' => 'categories']))->assertOk();
});

it('keeps Quick edit’s Save in view in a short window, scrolls its fields to the featured image, shows the whole title and saves with Save', function (): void {
    $page = cmNavigate(cmSignIn($this->editor)->resize(1280, 600), '/admin/posts')
        ->click("[aria-label=\"Actions for {$this->title}\"] [data-action=\"quick-edit\"]");

    shellSettled($page, '[data-slot="sheet-content"], [data-slot="sheet-overlay"]');
    $before = json_decode((string) $page->script(($this->measure)('quick-edit-fields', 'quick-edit-actions')), true);

    // The title box shows the whole headline: nothing of it is hidden.
    $page->assertScript("(() => { const box = document.querySelector('[data-slot=\"sheet-content\"] textarea[name=\"title\"]'); return box.scrollHeight <= box.clientHeight + 1 && box.value.length > 60; })()", true);

    // The featured image is the last field: scrolled to the end, it is in view, above Save.
    $page->script("document.querySelector('[data-test=\"quick-edit-fields\"]').scrollTop = 1e6");
    $page->assertScript(<<<'JS'
        (() => {
            const fields = document.querySelector('[data-test="quick-edit-fields"]');
            const image = [...fields.querySelectorAll('span')].find((label) => label.textContent.trim() === 'Featured image');
            const box = image.getBoundingClientRect();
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
    PluginFixtures::forget();

    expect($reached)->toBeTrue();
});

it('reaches the end of a file’s details in a short, narrow window (issue 1226)', function (): void {
    Storage::fake('media');
    Storage::fake('media-originals');
    mediaUpload($this->editor, mediaJpeg(1200, 800), 'harbour.jpg');
    $page = cmNavigate(cmSignIn($this->editor)->resize(800, 420), '/admin/media');
    shellSettled($page->click('[role="option"]:has-text("harbour")'), '[data-slot="sheet-content"]');
    cmWaitUntil($page, "document.querySelector('[data-slot=\"sheet-content\"] [data-test=\"media-trash\"]')?.disabled === false");

    $page->assertScript(<<<'JS'
        (() => {
            const area = document.querySelector('[data-slot="sheet-content"] [data-slot="scroll-area"]');
            area.scrollTop = area.scrollHeight;
            const box = document.querySelector('[data-slot="sheet-content"] [data-test="media-trash"]').getBoundingClientRect();

            return area.scrollHeight > area.clientHeight && box.top >= 0 && box.bottom <= window.innerHeight;
        })()
        JS, true);
});
