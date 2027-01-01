<?php

declare(strict_types=1);

use App\Domain\Contents\Models\Content;
use App\Domain\Types\ContentTypeRegistry;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;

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

    $this->editor = User::factory()->create(['name' => 'Ada Editor'])->assignRole('editor');
    $this->admin = User::factory()->create(['name' => 'Ada Admin'])->assignRole('administrator');
});

/**
 * The editor of this item, settled.
 */
function etsEditor(User $person, Content $item): mixed
{
    $page = cmNavigate(cmSignIn($person)->resize(1280, 900), "/admin/content/{$item->id}/edit");
    cmEditorSettled($page);

    return $page;
}

/** A rail section's summary text. */
function etsSummary(string $key): string
{
    return "document.querySelector('[data-test=\"rail-section-{$key}\"] [data-slot=\"rail-section-summary\"]')?.textContent.trim()";
}

/** Whether a rail section's header says it is open. */
function etsOpen(string $key): string
{
    return "document.querySelector('[data-test=\"rail-section-{$key}\"] button[aria-expanded]')?.getAttribute('aria-expanded')";
}

it('gives a post a Categories section and a Tags section, each starting open with a count of 0', function (): void {
    $item = lifecycleDraft($this->editor, 'Harbour notes');
    $page = etsEditor($this->editor, $item);

    $page->assertPresent('[data-test="rail-section-category"]')
        ->assertPresent('[data-test="rail-section-tag"]')
        ->assertPresent('[data-test="rail-terms-category"]')
        ->assertPresent('[data-test="rail-terms-tag"]')
        ->assertNotPresent('[data-test="rail-terms"]')
        ->assertScript(etsSummary('category')." === '0'")
        ->assertScript(etsSummary('tag')." === '0'")
        ->assertScript(etsOpen('category')." === 'true'")
        ->assertScript(etsOpen('tag')." === 'true'")
        ->assertScript("document.querySelector('[data-test=\"rail-section-category\"] button[aria-expanded]')?.textContent.includes('Categories')")
        ->assertScript("document.querySelector('[data-test=\"rail-section-tag\"] button[aria-expanded]')?.textContent.includes('Tags')")
        ->assertNoJavaScriptErrors();
});

it('updates only the Categories count when a category is ticked', function (): void {
    $news = taxonomyTerm('category', 'News');
    $item = lifecycleDraft($this->editor, 'Harbour notes');
    $page = etsEditor($this->editor, $item);

    $page->click("label[for$=\"-{$news->id}\"]");
    cmWaitUntil($page, etsSummary('category')." === '1'");

    $page->assertScript(etsSummary('tag')." === '0'")
        ->assertNoJavaScriptErrors();
});

it('leaves Tags open when Categories is folded', function (): void {
    $item = lifecycleDraft($this->editor, 'Harbour notes');
    $page = etsEditor($this->editor, $item);

    $page->click('[data-test="rail-section-category"] button[aria-expanded]');
    cmWaitUntil($page, etsOpen('category')." === 'false'");

    $page->assertScript(etsOpen('tag')." === 'true'")
        ->assertPresent('[data-test="rail-terms-tag"] input')
        ->assertNoJavaScriptErrors();
});

it('draws no taxonomy section for a type with none', function (): void {
    $item = lifecycleDraft($this->editor, 'About us', 'page');
    $page = etsEditor($this->editor, $item);

    $page->assertNotPresent('[data-test="rail-section-category"]')
        ->assertNotPresent('[data-test="rail-section-tag"]')
        ->assertNotPresent('[data-test="rail-terms"]')
        ->assertScript("[...document.querySelectorAll('[data-test]')].filter((el) => (el.dataset.test ?? '').startsWith('rail-terms-')).length === 0")
        ->assertNoJavaScriptErrors();
});

it('titles a custom taxonomy section with its plural name', function (): void {
    txCreate($this->admin, [
        'key' => 'topic',
        'singular' => 'Topic',
        'plural' => 'Topics',
        'segment' => 'topics',
        'hierarchical' => false,
    ], ['post']);
    app(ContentTypeRegistry::class)->refreshStored();

    $item = lifecycleDraft($this->editor, 'Harbour notes');
    $page = etsEditor($this->editor, $item);

    $page->assertPresent('[data-test="rail-section-topic"]')
        ->assertScript("document.querySelector('[data-test=\"rail-section-topic\"] button[aria-expanded]')?.textContent.includes('Topics')")
        ->assertScript(etsSummary('topic')." === '0'")
        ->assertPresent('[data-test="rail-terms-topic"]')
        ->assertNoJavaScriptErrors();
});

it('closes the add-category box with ✕ and with Esc', function (): void {
    $item = lifecycleDraft($this->editor, 'Harbour notes');
    $page = etsEditor($this->editor, $item);
    $name = '[data-test="rail-terms-category"] label:text-is("Name") + input';
    $close = '[data-test="rail-terms-category"] button[aria-label="Close"]';

    $page->click('[data-test="rail-terms-category"] button:text-is("+ Add")');
    $page->assertPresent($name)
        ->assertPresent($close)
        ->assertNotPresent('[data-test="rail-terms-category"] button:text-is("Cancel")');

    $page->click($close);
    cmWaitUntil($page, "document.querySelector('[data-test=\"rail-terms-category\"] label[for\$=\"-name\"] + input') === null");
    $page->assertScript("document.activeElement?.textContent.trim() === '+ Add'");

    $page->click('[data-test="rail-terms-category"] button:text-is("+ Add")');
    $page->assertPresent($name);
    $page->page()->locator($name)->press('Escape');
    cmWaitUntil($page, "document.querySelector('[data-test=\"rail-terms-category\"] label[for\$=\"-name\"] + input') === null");
    $page->assertScript("document.activeElement?.textContent.trim() === '+ Add'");

    $page->assertNoJavaScriptErrors();
});

it('still adds a category from Content bulk edit', function (): void {
    $news = taxonomyTerm('category', 'News');
    $item = lifecycleDraft($this->editor, 'Harbour notes');

    $page = cmNavigate(cmSignIn($this->editor)->resize(1280, 900), '/admin/posts');
    $page->click('[aria-label="Select Harbour notes"]')
        ->click('[role="region"][aria-label="Bulk actions"] >> text="Edit…"');

    cmWaitUntil($page, "document.querySelector('[role=\"dialog\"]') !== null");

    $page->click('[data-test="bulk-edit-category"] button')
        ->click("[role=\"dialog\"] label[for$=\"-{$news->id}\"]")
        ->press('Change 1 post')
        ->assertSee('1 post changed.');

    expect(json_decode((string) DB::table('content_revisions')
        ->where('id', Content::query()->whereKey($item->id)->value('working_revision_id'))
        ->value('terms'), true))->toContain($news->id);
});

it('lines the empty Categories list and its Add button up with the Categories label', function (): void {
    $item = lifecycleDraft($this->editor, 'Harbour notes');
    $page = etsEditor($this->editor, $item);

    $left = fn (string $selector, bool $text = false): string => $text
        ? "(() => { const el = document.querySelector('{$selector}'); const range = document.createRange(); range.selectNodeContents(el); return range.getBoundingClientRect().left; })()"
        : "document.querySelector('{$selector}').getBoundingClientRect().left";
    $label = "(() => { const button = document.querySelector('[data-test=\"rail-section-category\"] button[aria-expanded]'); const range = document.createRange(); range.selectNodeContents([...button.querySelectorAll('*')].find((el) => el.children.length === 0 && el.textContent.trim() === 'Categories')); return range.getBoundingClientRect().left; })()";
    $empty = '[data-test="rail-terms-category"] li';
    $add = "[...document.querySelectorAll('[data-test=\"rail-terms-category\"] button')].find((el) => el.textContent.trim() === '+ Add').getBoundingClientRect().left";

    $page->assertScript("Math.abs({$left($empty, true)} - {$label}) <= 1")
        ->assertScript("Math.abs({$add} - {$label}) <= 1")
        ->assertNoJavaScriptErrors();
});
