<?php

declare(strict_types=1);

use App\Domain\Seo\HomePageWords;
use App\Domain\Seo\SearchAndSocial;
use App\Domain\Settings\SettingsTranslations;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Teme\Contracts\Settings\SettingsReader;
use Tests\Fixtures\Languages\LanguageSite;

uses(RefreshDatabase::class);

// Settings › Search and social › Home page (issue 2014): written beside its previews, in each language, and saved with the page's one Save.

beforeEach(function (): void {
    // TestCase turns Vite off for PHP tests; the admin in a real browser needs its script.
    $this->withVite();
    $this->seed(RoleSeeder::class);

    // Each request starts afresh, as on a real server.
    Event::listen(RequestHandled::class, function (): void {
        app()->forgetScopedInstances();
        auth()->forgetGuards();
        app('session.store')->flush();
        app('cookie')->flushQueuedCookies();
    });

    $this->site = LanguageSite::build();
    cmSettings(['site_title' => 'Harbour Weekly', 'tagline' => 'News from the quay'], 'general');

    // Warm the screen before the browser's first visit (I-638).
    $this->actingAs($this->site->admin)->get(route('settings.seo'))->assertOk();
});

it('writes the description beside its preview, in two languages, and saves both at once', function (int $width, string $scheme): void {
    lscrPrefer($this->site->admin, ['appearance.mode' => $scheme]);
    $sentence = 'Fares, tides and the people who work on the water, told by those who live beside it.';
    $shows = fn (mixed $page, string $selector, string $words): mixed => cmWaitUntil($page, "(document.querySelector('{$selector}')?.textContent ?? '').includes(".json_encode($words, JSON_THROW_ON_ERROR).')');

    $page = cmNavigate(cmSignIn($this->site->admin)->resize($width, 900), '/admin/settings/seo');
    $shows($page, '#section-home-page', 'Empty uses your tagline: “News from the quay”.');
    $shows($page, '[data-test="home-words-en-GB"] [data-test="serp-description"]', 'News from the quay');
    // Its title is here, and only here.
    $page->assertScript("document.querySelectorAll('[name=\"values[title_home]\"]').length", 1)
        ->assertScript("document.querySelector('#section-titles [name=\"values[title_home]\"]') === null", true);
    cmNoAccessibilityIssues($page, 3);
    expect(cmSmallTargets($page)['small'])->toBe([]);

    $page->type('#field-home_description', $sentence);
    $shows($page, '[data-test="home-words-en-GB"] [data-test="serp-description"]', $sentence);
    $shows($page, '[data-test="home-words-en-GB"] [data-test="home-description-length"]', 'a good length');

    // What a shared link shows, once opened: the same words until it has its own.
    $page->click('[data-test="home-words-en-GB"] [data-test="home-sharing"]');
    $shows($page, '[data-test="home-words-en-GB"] [data-test="home-shared-link"]', $sentence);
    $page->type('#field-home_social_title', 'Read the harbour paper');
    $shows($page, '[data-test="home-words-en-GB"] [data-test="home-shared-link"]', 'Read the harbour paper');
    cmNoAccessibilityIssues($page, 3);

    // French has its own, and its own preview.
    $page->click('[data-test="home-language-fr"]')->type('#field-home_description-fr', 'Tout sur le port.');
    $page->click('[data-test="home-words-fr"] [data-slot="segmented-item"]:text-is("In search results")');
    $shows($page, '[data-test="home-words-fr"] [data-test="serp-description"]', 'Tout sur le port.');
    expect($page->script('() => Math.max(0, document.documentElement.scrollWidth - document.documentElement.clientWidth)'))->toBe(0);

    $page->script("document.querySelector('[data-test=\"save-bar\"]:not([hidden]) button[type=\"submit\"]').click()");
    cmWaitUntil($page, 'document.body.innerText.includes("Search and social settings saved.")');

    expect(app(SettingsReader::class)->string(SearchAndSocial::KEY, HomePageWords::DESCRIPTION))->toBe($sentence)
        ->and(app(SettingsReader::class)->string(SearchAndSocial::KEY, HomePageWords::SOCIAL_TITLE))->toBe('Read the harbour paper')
        ->and(app(SettingsTranslations::class)->of(SearchAndSocial::KEY, 'fr')['values'])->toBe([HomePageWords::DESCRIPTION => 'Tout sur le port.']);
})->with([[1280, 'light'], [375, 'dark']]);

it('leads to the page’s own box while a page is the home page', function (): void {
    $home = addrPublished($this->site->editor, 'Welcome', 'page');
    $news = addrPublished($this->site->editor, 'News', 'page');
    addrChange($this->site->admin, ['frontShows' => 'page', 'frontPageId' => $home->id, 'postsPageId' => $news->id]);

    $page = cmNavigate(cmSignIn($this->site->admin)->resize(1280, 900), '/admin/settings/seo');
    cmWaitUntil($page, "document.querySelector('[data-test=\"home-page-edit\"]')?.textContent.includes('Welcome') === true");
    // The template a page with no SEO title uses is still among the titles.
    $page->assertScript("document.querySelector('#section-titles [name=\"values[title_home]\"]') !== null", true)
        ->assertScript("document.querySelector('[name=\"values[home_description]\"]') === null", true);
    cmNoAccessibilityIssues($page, 3);

    $page->click('[data-test="home-page-edit"]')->assertPathIs("/admin/content/{$home->id}/edit");
});
