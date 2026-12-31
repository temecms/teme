<?php

/**
 * Tests a theme's own words in each language in a browser (issue 1940): the language chosen
 * above the boxes, what an empty box says, the preview following the language, and one list
 * in place of buttons from five languages on.
 *
 * @package Teme
 * @since   next
 * @license MIT
 */

declare(strict_types=1);

use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Tests\Fixtures\Languages\Languages;
use Tests\Fixtures\Languages\LanguageSite;

uses(RefreshDatabase::class);

beforeEach(function (): void {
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
    config(['teme.theme_paths' => [base_path('tests/Fixtures/themes/worded')]]);
    themeActivate('worded');

    $this->open = function (int $width = 1440, int $height = 900): mixed {
        $page = cmNavigate(cmSignIn($this->site->admin)->resize($width, $height), '/admin/themes/worded/settings');
        cmWaitUntil($page, "document.querySelector('[data-group=\"theme-settings-site\"]') !== null");
        $page->click('[data-group="theme-settings-site"]');
        cmWaitUntil($page, "document.getElementById('design-button_words') !== null");

        return $page;
    };
    $this->help = fn (string $key): string => "document.getElementById('design-{$key}-help')?.textContent ?? ''";
    // What the frame's page shows: the theme prints its words with a bar between them.
    $this->previews = fn (mixed $page, string $words): mixed => cmWaitUntil($page, "document.querySelector('[data-test=\"live-preview-frame\"]')?.contentDocument?.getElementById('words')?.textContent === ".json_encode($words, JSON_THROW_ON_ERROR));
});

it('writes a theme’s words in each language, says what an empty box uses, and shows the page in it', function (): void {
    $page = ($this->open)();
    ($this->previews)($page, '|Subscribe||Made with care.');

    $page->assertScript("[...document.querySelectorAll('[data-test=\"words-language\"] [data-slot=\"segmented-item\"]')].map((item) => item.textContent).join('|')", 'English (United Kingdom)|Français|Español')
        ->assertScript(($this->help)('button_words'), 'On the button in the header. Leave empty to use the theme’s: “Subscribe”.')
        ->assertScript(($this->help)('header_line'), 'Empty shows nothing here.')
        ->type('#design-header_line', 'News from the quay');
    ($this->previews)($page, 'News from the quay|Subscribe||Made with care.');

    $page->click('[data-test="words-language"] >> text="Français"');
    ($this->previews)($page, 'News from the quay|S’abonner||Made with care.');
    $page->assertScript(($this->help)('header_line'), 'Leave empty to use the English (United Kingdom): “News from the quay”.')
        ->assertScript(($this->help)('button_words'), 'On the button in the header. Leave empty to use the theme’s: “S’abonner”.')
        ->assertScript("document.getElementById('design-header_line').value + document.getElementById('design-header_line').lang", 'fr')
        // Not a box of words: the same in every language, and unmarked.
        ->assertScript("document.querySelector('[data-setting=\"wide\"] label').textContent.trim()", 'Wide pages')
        ->type('#design-header_line', 'Nouvelles du quai')
        ->type('#design-button_words', 'Rejoignez-nous');
    ($this->previews)($page, 'Nouvelles du quai|Rejoignez-nous||Made with care.');

    // Spanish: the theme brings nothing for the button, and says so.
    $page->click('[data-test="words-language"] >> text="Español"');
    cmWaitUntil($page, ($this->help)('button_words')." === 'On the button in the header. The theme brings no words in Español. Leave empty to use its English: “Subscribe”.'");

    $page->click('[data-test="design-publish"]');
    cmWaitUntil($page, "document.querySelector('[data-test=\"live-preview-foot\"]').textContent.includes('No changes waiting')");

    expect(json_decode((string) DB::table('settings')->where('group_key', 'theme.worded')->value('translations'), true))->toEqual(['fr' => ['header_line' => 'Nouvelles du quai', 'button_words' => 'Rejoignez-nous']]);

    // Kept as saved when the language is chosen again.
    $page->click('[data-test="words-language"] >> text="Français"');
    cmWaitUntil($page, "document.getElementById('design-button_words').value === 'Rejoignez-nous'");
});

it('shows five languages or more as one list with how many boxes are filled in, and passes axe', function (int $width, int $height, string $scheme): void {
    Languages::set(['fr', 'es', 'de', 'it', 'ar']);
    lscrPrefer($this->site->admin, ['appearance.mode' => $scheme]);
    $page = ($this->open)($width, $height);

    $page->assertNotPresent('[data-test="words-language"] [data-slot="segmented"]')
        ->click('[data-test="words-language"] [role="combobox"]')
        ->click('[role="option"]:has-text("العربية")');
    cmWaitUntil($page, "document.getElementById('design-header_line').dir === 'rtl'");
    $page->assertScript("document.getElementById('design-button_link').dir", 'ltr')->type('#design-header_line', 'أخبار من الرصيف');
    cmWaitUntil($page, "document.querySelector('[data-test=\"words-language\"] [role=\"combobox\"]').textContent.includes('1 of 4')");

    $page->assertScript('document.documentElement.scrollWidth <= document.documentElement.clientWidth');
    cmNoAccessibilityIssues($page, 3);
})->with([
    'a computer, light' => [1440, 900, 'light'],
    'a phone, dark' => [375, 812, 'dark'],
]);

it('changes nothing on a site in one language, but for what an empty box uses', function (): void {
    Languages::set([]);
    $page = ($this->open)();

    $page->assertNotPresent('[data-test="words-language"]')
        ->assertScript(($this->help)('button_words'), 'On the button in the header. Leave empty to use the theme’s: “Subscribe”.')
        ->assertScript(($this->help)('header_line'), '')
        ->assertScript("document.querySelector('[data-setting=\"header_line\"] label').textContent.trim()", 'Line under the title');
});
