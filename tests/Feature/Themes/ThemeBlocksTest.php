<?php

declare(strict_types=1);

use App\Domain\Site\Policy\PagePolicy;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Fixtures\Policy\PolicyHeaders;

uses(RefreshDatabase::class);

/** The compressed budget of each block's script, in bytes. */
const BLOCK_SCRIPT_BUDGETS = [
    'menu-toggle' => 1024,
    'search-overlay' => 1536,
    'scheme-switch' => 1024,
    'load-more' => 1536,
    'share' => 1024,
];

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
    config(['teme.theme_paths' => [
        base_path('tests/Fixtures/themes/blocks'),
        base_path('tests/Fixtures/themes/blocks-own'),
        base_path('tests/Fixtures/themes/blocks-own-override'),
    ]]);
    $this->editor = User::factory()->create()->assignRole('editor');

    foreach (['One', 'Two', 'Three', 'Four'] as $title) {
        addrPublished($this->editor, $title);
    }
});

it('draws each block with its script once, hashed in the page policy', function (string $block): void {
    themeActivate('blocks');

    $response = addrGet('/')->assertOk();
    $html = (string) $response->getContent();
    preg_match('#<script data-teme="'.$block.'">(.+?)</script>#s', $html, $script);
    $hashes = PolicyHeaders::hashes(PolicyHeaders::of($response));

    expect(substr_count($html, '<script data-teme="'.$block.'">'))->toBe(1)
        ->and($hashes)->toContain(PagePolicy::hash($script[1] ?? ''));
})->with(array_keys(BLOCK_SCRIPT_BUDGETS));

it('keeps each block’s script within its compressed budget', function (string $block, int $budget): void {
    themeActivate('blocks');

    $html = (string) addrGet('/')->assertOk()->getContent();
    preg_match('#<script data-teme="'.$block.'">(.+?)</script>#s', $html, $script);

    expect(strlen($script[1] ?? ''))->toBeGreaterThan(200)
        ->and(strlen((string) gzencode($script[1] ?? '', 9)))->toBeLessThanOrEqual($budget);
})->with(array_map(null, array_keys(BLOCK_SCRIPT_BUDGETS), BLOCK_SCRIPT_BUDGETS));

it('draws every block so it still works with no script', function (): void {
    themeActivate('blocks');

    $dom = dtDom((string) addrGet('/')->assertOk()->getContent());

    // A menu stays open as drawn; its toggle is hidden until the script shows it.
    expect($dom->query('//button[@data-teme-menu-toggle][@hidden][@aria-controls="site-menu"]')->length)->toBe(1)
        ->and($dom->query('//nav[@id="site-menu"][not(@hidden)]')->length)->toBe(1)
        // The search is a plain GET search.
        ->and($dom->query('//form[@role="search"][@method="get"]//input[@name="s"]')->length)->toBe(1)
        ->and($dom->query('//form[@role="search"]//ul[@role="listbox"][@hidden]')->length)->toBe(1)
        // Load more is a real link to page 2.
        ->and($dom->query('//div[@data-teme-load-more]/a[@rel="next"][contains(@href, "/page/2/")]')->length)->toBe(1)
        // Share is a plain link to the page, its button hidden.
        ->and($dom->query('//span[@data-teme-share]/a[@href="/"]')->length)->toBe(1)
        ->and($dom->query('//span[@data-teme-share]/button[@hidden]')->length)->toBe(1)
        // The scheme switch is hidden until the script shows it.
        ->and($dom->query('//div[@data-teme-scheme-switch][@hidden]')->length)->toBe(1);
});

it('applies the remembered scheme from the head before the page paints', function (): void {
    themeActivate('blocks');

    $html = (string) addrGet('/')->assertOk()->getContent();
    $head = substr($html, 0, (int) strpos($html, '</head>'));

    expect($head)->toContain('<script data-teme="scheme">')
        ->toContain("localStorage.getItem('teme-scheme')");
});

it('draws no scheme switch and no head script where the theme fixes its scheme', function (): void {
    themeActivate('blocks');
    cmSettings(['color_scheme' => 'dark'], 'theme.blocks');

    $html = (string) addrGet('/')->assertOk()->getContent();

    expect($html)->toContain('data-scheme="dark"')
        ->not->toContain('data-teme-scheme-switch')
        ->not->toContain('data-teme="scheme"')
        ->not->toContain('data-teme="scheme-switch"');
});

it('draws no load-more link on the last page', function (): void {
    themeActivate('blocks');

    $page = 1;

    do {
        $html = (string) addrGet($page === 1 ? '/' : '/page/'.$page.'/')->assertOk()->getContent();
        $more = str_contains($html, '<div data-teme-load-more');
        $page++;
    } while ($more && $page < 10);

    expect($more)->toBeFalse()->and($page)->toBeGreaterThan(2);
});

it('draws a theme’s own markup for a block and still writes core’s script', function (): void {
    themeActivate('blocks-own-override');

    $html = (string) addrGet('/')->assertOk()->getContent();

    expect($html)->toContain('data-override="share"')->toContain('Pass it on')
        ->and(substr_count($html, '<script data-teme="share">'))->toBe(1);
});

it('hints, without refusing, that a theme does a block’s work itself', function (): void {
    $this->artisan('teme:theme:check', ['code' => 'blocks-own'])
        ->expectsOutputToContain('x-teme::menu-toggle')
        ->expectsOutputToContain('x-teme::search-overlay')
        ->expectsOutputToContain('x-teme::scheme-switch')
        ->expectsOutputToContain('x-teme::load-more')
        ->expectsOutputToContain('x-teme::share')
        ->assertSuccessful();
});

it('gives no hint to a theme that draws the blocks', function (): void {
    $this->artisan('teme:theme:check', ['code' => 'blocks'])
        ->doesntExpectOutputToContain('does the work')
        ->assertSuccessful();
});
