<?php

/**
 * The small template data a theme was guessing at: the site's feed address, a
 * listing item's tags, a menu link's social network, and the latest items on
 * a not-found page, each read through a theme fixture's own templates.
 *
 * @package Teme
 * @since   next
 * @license MIT
 */

declare(strict_types=1);

use App\Domain\Menus\Operations\BindNavigationSlot;
use App\Domain\Menus\Operations\Input\BindNavigationSlotInput;
use App\Domain\Menus\SocialNetwork;
use App\Domain\Site\ListingViews;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    config(['teme.theme_paths' => [base_path('tests/Fixtures/themes/data')]]);
    themeActivate('data');
    $this->author = ctAdmin();
});

it('gives the site\'s main feed address, made from the current site address', function (): void {
    $this->get('/')->assertOk()->assertSee('data-feed="'.rtrim(url('/'), '/').'/feed/"', false);
});

it('gives every listing item its tags in one query for the whole list', function (): void {
    $herons = taxonomyTerm('tag', 'Herons');
    $tides = taxonomyTerm('tag', 'Tides');
    pageArticle($this->author, 'Tagged twice', tags: [$herons, $tides]);
    pageArticle($this->author, 'Tagged once', tags: [$tides]);
    pageArticle($this->author, 'Not tagged');

    $html = $this->get('/')->assertOk()->getContent();

    expect($html)->toContain('data-title="Tagged twice"><a data-tag="Herons"')
        ->and($html)->toContain('data-tag="Tides"')
        ->and(preg_match('~data-title="Not tagged"></article>~', $html))->toBe(1);

    // The tags are read together, whatever the number of items.
    DB::flushQueryLog();
    DB::enableQueryLog();
    app(ListingViews::class)->items(DB::table('contents')->pluck('id')->map(fn (mixed $id): string => (string) $id)->all());
    $reads = collect(DB::getQueryLog())->filter(fn (array $query): bool => str_contains($query['query'], 'content_terms'))->count();

    expect($reads)->toBeLessThanOrEqual(2);
});

it('names the network of a menu link from its host, and nothing for other links', function (): void {
    $menu = navCreate($this->author, 'Social');
    navSave($this->author, $menu, [
        ['kind' => 'url', 'url' => 'https://mastodon.social/@harbour', 'label' => 'Mastodon'],
        ['kind' => 'url', 'url' => 'https://bsky.app/profile/harbour.example', 'label' => 'Bluesky'],
        ['kind' => 'url', 'url' => 'https://twitter.com/harbour', 'label' => 'X'],
        ['kind' => 'url', 'url' => 'https://www.youtube.com/@harbour', 'label' => 'YouTube'],
        ['kind' => 'url', 'url' => 'https://harbour.example/feed.xml', 'label' => 'Feed'],
        ['kind' => 'url', 'url' => 'https://harbour.example/about/', 'label' => 'About'],
    ]);
    app(BindNavigationSlot::class)->execute(new BindNavigationSlotInput('data', 'primary', $menu->id, (string) $this->author->id));

    $html = $this->get('/')->assertOk()->getContent();

    foreach (['mastodon' => 'Mastodon', 'bluesky' => 'Bluesky', 'x' => 'X', 'youtube' => 'YouTube', 'rss' => 'Feed', 'none' => 'About'] as $network => $label) {
        expect($html)->toContain('data-network="'.$network.'" href="')->and($html)->toContain('>'.$label.'</a>');
    }
});

it('works the network out from the host alone', function (string $url, ?string $network): void {
    expect(SocialNetwork::of($url))->toBe($network);
})->with([
    ['https://mastodon.social/@a', 'mastodon'],
    ['https://fosstodon.org/@a', 'mastodon'],
    ['https://bsky.app/profile/a', 'bluesky'],
    ['https://x.com/a', 'x'],
    ['https://www.facebook.com/a', 'facebook'],
    ['https://instagram.com/a', 'instagram'],
    ['https://uk.linkedin.com/in/a', 'linkedin'],
    ['https://youtu.be/a', 'youtube'],
    ['https://github.com/a', 'github'],
    ['https://www.threads.net/@a', 'threads'],
    ['https://www.tiktok.com/@a', 'tiktok'],
    ['https://example.test/feed/', 'rss'],
    ['/feed/', 'rss'],
    ['https://notgithub.com/a', null],
    ['https://example.test/about/', null],
    ['/about/', null],
]);

it('offers up to six of the newest items on a not-found page', function (): void {
    foreach (range(1, 8) as $n) {
        pageArticle($this->author, "Story {$n}");
    }

    $html = $this->get('/nothing-lives-here/')->assertNotFound()->getContent();

    expect(substr_count($html, 'data-latest='))->toBe(6)
        ->and($html)->toContain('data-latest="Story 8"')
        ->and($html)->not->toContain('data-latest="Story 2"');
});
