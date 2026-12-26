<?php

declare(strict_types=1);

use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Teme\Contracts\Admin\Part;

uses(RefreshDatabase::class);

/*
 * Plugins › Try the parts (issue 1789): what is written shows at once, the
 * code makes the same parts, and the phone's width is a phone's.
 */
beforeEach(function (): void {
    $this->withVite();
    $this->seed(RoleSeeder::class);

    Event::listen(RequestHandled::class, function (): void {
        app()->forgetScopedInstances();
        auth()->forgetGuards();
        app('session.store')->flush();
        app('cookie')->flushQueuedCookies();
    });

    $this->admin = User::factory()->create()->assignRole('administrator');
    $this->actingAs($this->admin)->get('/admin/plugins')->assertOk();

    // The code as a plugin would run it.
    $this->made = fn (mixed $page): array => eval('use Teme\Contracts\Admin\Part; use Teme\Contracts\Admin\PartBar; use Teme\Contracts\Admin\PartButton; '.$page->script('() => document.querySelector(\'[data-test="try-code"]\').textContent'));
    $this->kinds = fn (mixed $page): array => array_map(fn (Part $part): string => $part->kind, ($this->made)($page));
});

it('draws what is written, and gives the PHP that makes the same page', function (string $scheme): void {
    lscrPrefer($this->admin, ['appearance.mode' => $scheme]);
    $page = cmNavigate(cmSignIn($this->admin)->resize(1366, 900), '/admin/plugins');
    cmWaitUntil($page, 'document.querySelector(\'[data-test="plugins-more"]\') !== null');
    $page->click('[data-test="plugins-more"]')->click('[data-test="plugins-try-parts"]');
    cmWaitUntil($page, 'document.querySelector(\'[data-test="try-stage"] [data-part="side-by-side"]\') !== null');
    cmNoAccessibilityIssues($page, 3);

    expect(($this->kinds)($page))->toBe(['text', 'side-by-side', 'copy']);

    foreach (['heading', 'small', 'nothing-yet', 'fold'] as $kind) {
        $page->click("[data-test=\"try-add-{$kind}\"]");
    }

    // Words with what PHP and HTML would trip over.
    $page->fill('[data-test="try-heading"] input[id$="-title"]', 'It\'s "one" \\ <b>two</b>')->uncheck('#try-beside');
    $kinds = ['text', 'bars', 'values', 'copy', 'heading', 'small', 'nothing-yet', 'fold'];
    $drawn = $page->script('() => [...document.querySelectorAll(\'[data-test="try-stage"] [data-part]\')].map((part) => part.dataset.part)');

    expect(($this->kinds)($page))->toBe($kinds)
        // The fold is shut, so what it holds isn't drawn.
        ->and($drawn)->toBe($kinds)
        ->and(($this->made)($page)[4]->data['title'])->toBe('It\'s "one" \\ <b>two</b>');
    $page->assertSeeIn('[data-test="try-stage"] [data-part="heading"]', 'It\'s "one" \\ <b>two</b>');

    // Bars with no line are left out and say so; a button tells of itself, and nothing is sent.
    $page->fill('[data-test="try-bars"] textarea', '')->assertSee('Write at least one line. Until then it is left out.');
    expect(($this->kinds)($page))->not->toContain('bars');
    $page->click('[data-test="try-stage"] [data-part="text"] button')->assertSee('Your plugin would be told: Scan again');

    // Moved and removed.
    $page->click('[aria-label="Move Fold up"]')->click('[aria-label="Remove Small print"]');
    expect(($this->kinds)($page))->toBe(['text', 'values', 'copy', 'heading', 'fold', 'nothing-yet']);
    cmNoAccessibilityIssues($page, 3);
    cmNoJavaScriptErrors($page);
})->with(['light', 'dark']);

it('shows a phone’s width as a phone does, the columns one under another', function (): void {
    $page = cmNavigate(cmSignIn($this->admin)->resize(1366, 900), '/admin/_parts');
    cmWaitUntil($page, 'document.querySelector(\'[data-part="side-by-side"]\') !== null');
    $page->click('[data-test="try-stage"]')->click('[role="radio"]:has-text("Phone"), [data-slot="segmented-item"]:has-text("Phone")');
    cmWaitUntil($page, 'document.querySelector(\'[data-test="phone-frame"]\')?.contentDocument?.querySelector(\'[data-part="side-by-side"]\') != null');
    cmWaitUntil($page, '(() => { const inside = document.querySelector(\'[data-test="phone-frame"]\').contentDocument; const [one, other] = inside.querySelector(\'[data-part="side-by-side"] > div\').children; return other.getBoundingClientRect().top > one.getBoundingClientRect().bottom - 1 && getComputedStyle(inside.querySelector("h2")).fontWeight === "600"; })()');
    cmNoJavaScriptErrors($page);
});

it('is built, seen and copied one at a time on a phone itself', function (): void {
    $page = cmNavigate(cmSignIn($this->admin)->resize(390, 844), '/admin/_parts');
    $fits = 'document.documentElement.scrollWidth <= document.documentElement.clientWidth';
    cmWaitUntil($page, 'document.querySelector(\'[data-test="try-list"]\') !== null');
    $page->assertScript('document.querySelector(\'[data-test="try-stage"]\').checkVisibility()', false)->assertScript($fits, true);
    $page->click('[data-slot="segmented-item"]:has-text("See")')
        ->assertScript('document.querySelector(\'[data-test="try-stage"]\').checkVisibility()', true)->assertScript($fits, true);
    $page->click('[data-slot="segmented-item"]:has-text("Code")')
        ->assertScript('document.querySelector(\'[data-test="try-code"]\').checkVisibility()', true)->assertScript($fits, true);
    cmNoAccessibilityIssues($page, 3);
});
