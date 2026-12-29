<?php

declare(strict_types=1);

use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    // TestCase turns Vite off for PHP tests; a real browser needs core's built styles.
    $this->withVite();
    $this->seed(RoleSeeder::class);
    config(['teme.theme_paths' => [base_path('tests/Fixtures/themes/blocks')]]);
    $editor = User::factory()->create()->assignRole('editor');

    foreach (['Heron one', 'Heron two', 'Heron three', 'Heron four', 'Heron five'] as $title) {
        addrPublished($editor, $title);
    }

    themeActivate('blocks');
});

/** Sends a key to the focused element, as a keyboard would. */
function blocksKey(mixed $page, string $key): void
{
    $page->script("document.activeElement.dispatchEvent(new KeyboardEvent('keydown', { key: '{$key}', bubbles: true, cancelable: true }))");
}

it('opens and folds a menu from its toggle, moving the focus in and back, and passes axe', function (): void {
    $page = visit('/')
        ->assertScript("document.querySelector('#site-menu').hidden === true")
        ->assertScript("document.querySelector('[data-teme-menu-toggle]').getAttribute('aria-expanded') === 'false'");
    cmNoAccessibilityIssues($page, 3)
        ->click('[data-teme-menu-toggle]')
        ->assertScript("document.querySelector('#site-menu').hidden === false && document.querySelector('#site-menu').contains(document.activeElement)");

    blocksKey($page, 'Escape');

    $page->assertScript("document.querySelector('#site-menu').hidden === true && document.activeElement === document.querySelector('[data-teme-menu-toggle]')");
});

it('lists suggestions in a listbox the arrow keys walk, and closes it on Escape', function (): void {
    $page = visit('/')->type('#teme-search', 'Heron');
    cmWaitUntil($page, "document.querySelectorAll('#teme-search-list [role=option]').length > 0");

    $page->assertScript("document.querySelector('#teme-search').getAttribute('aria-expanded') === 'true'");
    cmNoAccessibilityIssues($page, 3);

    $page->script("document.querySelector('#teme-search').focus()");
    blocksKey($page, 'ArrowDown');
    $page->assertScript("document.querySelector('#teme-search').getAttribute('aria-activedescendant') === 'teme-search-list-0' && document.querySelector('#teme-search-list-0').getAttribute('aria-selected') === 'true'");
    blocksKey($page, 'ArrowDown');
    $page->assertScript("document.querySelector('#teme-search').getAttribute('aria-activedescendant') === 'teme-search-list-1'");
    blocksKey($page, 'Escape');
    $page->assertScript("document.querySelector('#teme-search-list').hidden === true && document.querySelector('#teme-search').getAttribute('aria-expanded') === 'false'");
});

it('remembers the reader’s scheme and applies it again before the page paints', function (): void {
    $page = visit('/')
        ->assertScript("document.querySelector('[data-teme-scheme-switch]').hidden === false")
        ->click('[data-teme-scheme="dark"]')
        ->assertScript("document.documentElement.dataset.scheme === 'dark' && document.querySelector('[data-teme-scheme=\"dark\"]').getAttribute('aria-pressed') === 'true'")
        ->assertScript("localStorage.getItem('teme-scheme') === 'dark'")
        ->navigate('/page/2/')
        ->assertScript("document.documentElement.dataset.scheme === 'dark'")
        ->click('[data-teme-scheme="auto"]')
        ->assertScript("document.documentElement.dataset.scheme === 'auto' && localStorage.getItem('teme-scheme') === null");
});

it('adds the next page in place, with the focus on the first new item and the count announced', function (): void {
    $page = visit('/')->assertScript("document.querySelectorAll('#posts li').length === 2");

    $page->click('[data-teme-load-more] a');
    cmWaitUntil($page, "document.querySelectorAll('#posts li').length > 2");

    $page->assertScript("document.activeElement === document.querySelectorAll('#posts li')[2]")
        // It was the last page: its count is announced too, and only the link goes (issue 1743).
        ->assertScript("document.querySelector('[data-teme-load-more] a') === null && document.querySelector('[data-teme-load-more] [role=status]').textContent === '2 more loaded'");
    cmNoAccessibilityIssues($page, 3);
});

it('adds the next page once, however often its link is clicked while it is on its way (issue 1742)', function (): void {
    $page = visit('/')->assertScript("document.querySelectorAll('#posts li').length === 2");

    $page->script("(() => { const link = document.querySelector('[data-teme-load-more] a'); link.click(); link.click(); link.click(); })()");
    cmWaitUntil($page, "document.querySelectorAll('#posts li').length > 2 && document.querySelector('[data-teme-load-more] [role=status]').textContent !== ''");
    $page->wait(0.5)->assertScript("[...document.querySelectorAll('#posts li a')].map((link) => link.href).filter((href, index, all) => all.indexOf(href) !== index).length", 0)
        ->assertScript("document.querySelectorAll('#posts li').length", 4)
        ->assertPathIs('/');
});

it('closes the suggestions when the reader leaves the search, and draws no late answer (issue 1744)', function (string $way): void {
    $page = visit('/')->type('#teme-search', 'Heron');
    cmWaitUntil($page, "document.querySelectorAll('#teme-search-list [role=option]').length > 0");

    // The next answer is held back until the reader has left.
    $page->script(<<<'JS'
        (() => {
            const real = window.fetch;
            window.__asked = 0;
            window.fetch = async (...args) => {
                window.__asked++;
                await new Promise((resolve) => { window.__answer = resolve; });
                return real(...args);
            };
            const field = document.querySelector('#teme-search');
            field.focus();
            field.value = 'Heron t';
            field.dispatchEvent(new Event('input', { bubbles: true }));
        })()
        JS);
    cmWaitUntil($page, 'window.__asked === 1');

    if ($way === 'Escape') {
        blocksKey($page, 'Escape');
    } else {
        $page->script("document.querySelector('[data-teme-menu-toggle]').focus()");
    }

    $page->assertScript("document.querySelector('#teme-search-list').hidden", true);
    $page->script('window.__answer()');
    $page->wait(0.5)->assertScript("document.querySelector('#teme-search-list').hidden && document.querySelector('#teme-search').getAttribute('aria-expanded') === 'false'", true);
})->with(['Escape', 'Tab']);

it('swaps the share link for a button', function (): void {
    visit('/')
        ->assertScript("document.querySelector('[data-teme-share] a').hidden === true && document.querySelector('[data-teme-share] button').hidden === false");
});
