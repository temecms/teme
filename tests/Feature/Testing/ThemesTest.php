<?php

declare(strict_types=1);

use App\Domain\Contents\Models\Content;
use App\Domain\Contents\Models\ContentRevision;
use App\Domain\Design\SiteDesign;
use App\Domain\Menus\Models\Navigation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use PHPUnit\Framework\AssertionFailedError;
use Teme\Testing\InteractsWithTeme;

uses(RefreshDatabase::class, InteractsWithTeme::class);

it('checks a theme as teme:theme:check does, with no problem for the handbook’s first theme', function (): void {
    expect($this->theme(base_path('docs/guides/developers/examples/themes/first-theme'))->check())->toBe([]);
});

it('activates a theme, which then draws the site', function (): void {
    $this->publish('Drawn post');

    $this->fetch('/')->assertDontSee('data-template="index"', false);

    $this->theme(base_path('docs/guides/developers/examples/themes/first-theme'))->activate();

    $this->fetch('/')->assertOk()->assertSee('data-template="index"', false);
    $this->fetch('/drawn-post/')->assertOk()->assertSee('data-template="single"', false);
});

it('fails the test when no theme has the code', function (): void {
    expect(fn () => $this->theme('no-such-theme'))->toThrow(AssertionFailedError::class, 'No theme has the code "no-such-theme"');
});

/**
 * A copy of the good fixture theme under another code, in a folder of its own, that this Teme can use.
 */
function kitTheme(string $code = 'kit-theme'): string
{
    $folder = sys_get_temp_dir().'/teme-kit-'.bin2hex(random_bytes(4)).'/'.$code;
    File::copyDirectory(base_path('tests/Fixtures/themes/good'), $folder);

    $manifest = json_decode((string) file_get_contents($folder.'/teme-theme.json'), true, 512, JSON_THROW_ON_ERROR);
    $manifest['code'] = $code;
    $manifest['requires'] = ['teme' => '>=0.1.0-dev'];
    file_put_contents($folder.'/teme-theme.json', json_encode($manifest, JSON_THROW_ON_ERROR));

    return $folder;
}

it('changes the theme’s own settings through the design draft and its publish', function (): void {
    $theme = $this->theme(kitTheme())->activate();

    $theme->changeSettings(['feed_layout' => 'grid']);

    expect(app(SiteDesign::class)->themeSettings()['feed_layout'])->toBe('grid');
});

it('refuses to change a setting the theme does not declare', function (): void {
    $theme = $this->theme(kitTheme())->activate();

    expect(fn () => $theme->changeSettings(['no_such_setting' => 'x']))->toThrow(AssertionFailedError::class, 'was refused');
});

it('fills a region with cards, which the theme then draws', function (): void {
    $theme = $this->theme(kitTheme())->activate();

    $theme->fillRegion('after-content', [['type' => 'callout', 'attrs' => ['tone' => 'tip', 'text' => 'Mind the gap.']]]);

    $region = Content::query()->where('type', 'region')->where('slug', 'kit-theme--after-content')->firstOrFail();
    expect($region->published_revision_id)->not->toBeNull()
        ->and(json_encode(ContentRevision::query()->findOrFail($region->published_revision_id)->document))->toContain('Mind the gap.');
});

it('fills a region again, replacing what it held', function (): void {
    $theme = $this->theme(kitTheme())->activate();

    $theme->fillRegion('after-content', [['type' => 'callout', 'attrs' => ['tone' => 'tip', 'text' => 'First.']]]);
    $theme->fillRegion('after-content', [['type' => 'callout', 'attrs' => ['tone' => 'tip', 'text' => 'Second.']]]);

    $region = Content::query()->where('type', 'region')->where('slug', 'kit-theme--after-content')->firstOrFail();
    expect(json_encode(ContentRevision::query()->findOrFail($region->published_revision_id)->document))->toContain('Second.')->not->toContain('First.');
});

it('refuses a region the theme does not declare', function (): void {
    $theme = $this->theme(kitTheme())->activate();

    expect(fn () => $theme->fillRegion('nowhere', []))->toThrow(AssertionFailedError::class, 'was refused');
});

it('makes a menu for a place and binds it, the first and last items as given', function (): void {
    $theme = $this->theme(kitTheme())->activate();
    $about = $this->publish('About us', 'page');

    $theme->menu('primary', ['home', $about, ['kind' => 'url', 'url' => 'https://example.com/', 'label' => 'Elsewhere']]);

    $navigation = Navigation::query()->where('name', 'Header')->firstOrFail();

    expect(DB::table('navigation_items')->where('navigation_id', $navigation->id)->orderBy('position')->pluck('kind')->all())->toBe(['home', 'content', 'url']);
    $this->fetch('/')->assertSee('About us');
});

it('refuses a menu place the theme does not have', function (): void {
    $theme = $this->theme(kitTheme())->activate();

    expect(fn () => $theme->menu('nowhere', ['home']))->toThrow(AssertionFailedError::class, 'was refused');
});
