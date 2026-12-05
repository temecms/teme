<?php

/**
 * The default theme's header with a logo (issue 22): the logo linked home,
 * the site's name its alt text, inside the h1 on the home page and a p
 * elsewhere; the title with no logo; the name beside the logo only when the
 * theme's setting asks.
 *
 * @package Teme
 * @since   next
 * @license MIT
 */

declare(strict_types=1);

use App\Domain\Design\Operations\Input\PublishDesignInput;
use App\Domain\Design\Operations\Input\SaveDesignDraftInput;
use App\Domain\Design\Operations\PublishDesign;
use App\Domain\Design\Operations\SaveDesignDraft;
use App\Domain\Menus\ThemeSlotSettings;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
    Storage::fake('media');
    Storage::fake('media-originals');
    config(['teme.theme_paths' => []]);
    themeActivate('default');
    // As on a site that chose its theme on the screen (ThemesScreenTest): publishing keeps it.
    DB::table('settings')->where('group_key', 'design')->update(['version' => 1]);
    $this->admin = User::factory()->create(['name' => 'Jane Doe'])->assignRole('administrator');
    dtSite($this->admin);
});

/**
 * Publishes these design values, and these of the default theme's own, through the design Operations.
 *
 * @param  array<string, mixed>  $design
 * @param  array<string, mixed>  $theme
 */
function logoPublish(User $actor, array $design, array $theme = []): void
{
    app(SaveDesignDraft::class)->execute(new SaveDesignDraftInput(array_filter([
        'design' => $design,
        ThemeSlotSettings::groupKey('default') => $theme,
    ]), (string) $actor->id));
    app(PublishDesign::class)->execute(new PublishDesignInput((string) $actor->id));
}

it('draws the site title with no logo, as before', function (): void {
    $dom = dtDom(addrGet('/')->getContent());

    expect($dom->query('//header//h1//img')->length)->toBe(0)
        ->and(trim((string) $dom->query('//header//h1/a/span')->item(0)?->textContent))->toBe(pageSiteName());
});

it('draws the logo linked home with the site name as its alt text, in the h1 on the home page and a p elsewhere', function (): void {
    $logo = pageImage($this->admin, 480, 120);
    logoPublish($this->admin, ['site_logo' => $logo->id]);

    $front = dtDom(addrGet('/')->getContent());
    $about = dtDom(addrGet('/about/')->getContent());
    $image = $front->query('//header//h1/a[@href="http://localhost/"]/img[contains(@class,"site-logo")]')->item(0);

    expect($image)->not->toBeNull()
        ->and($image?->getAttribute('alt'))->toBe(pageSiteName())
        ->and($image?->getAttribute('sizes'))->toBe('(min-width: 40rem) 240px, 160px')
        ->and($image?->getAttribute('srcset'))->not->toBe('')
        ->and($front->query('//header//h1//span[contains(@class,"site-name")]')->length)->toBe(0)
        ->and($front->query('//header//h1')->length)->toBe(1)
        ->and($about->query('//header//h1')->length)->toBe(0)
        ->and($about->query('//header//p[contains(@class,"site-title")]/a/img[@alt="'.pageSiteName().'"]')->length)->toBe(1);
});

it('shows the name and tagline beside the logo when the setting is on, the logo then decorative', function (): void {
    $logo = pageImage($this->admin, 120, 120);
    logoPublish($this->admin, ['site_logo' => $logo->id], ['show_name_with_logo' => true]);

    $dom = dtDom(addrGet('/about/')->getContent());

    expect($dom->query('//header//p[contains(@class,"site-title")]/a/img[@alt=""]')->length)->toBe(1)
        ->and(trim((string) $dom->query('//header//span[contains(@class,"site-name")]/span')->item(0)?->textContent))->toBe(pageSiteName());
});

it('declares the logo image context and the name setting, off by default', function (): void {
    $manifest = json_decode((string) file_get_contents(base_path('themes/default/teme-theme.json')), true, flags: JSON_THROW_ON_ERROR);
    $setting = collect($manifest['settings'])->firstWhere('key', 'show_name_with_logo');

    expect($manifest['images']['logo'])->toBe('(min-width: 40rem) 240px, 160px')
        ->and($setting)->toMatchArray(['type' => 'boolean', 'fieldset' => 'site', 'default' => false, 'label' => "Show the site's name beside the logo"]);
});
