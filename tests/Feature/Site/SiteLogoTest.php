<?php

/**
 * The site logo (issue 22): design.site_logo, a PNG, JPEG, WebP or SVG picture;
 * `$site->logo` for themes, null when unset or trashed; every page purged
 * when it changes; the media library told it is the logo; the
 * Organization node's logo when it has none of its own; and Settings ›
 * Design saying whether the active theme draws it.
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
use App\Domain\Design\Queries\DesignScreen;
use App\Domain\Media\Operations\Input\MediaActionInput;
use App\Domain\Media\Operations\TrashMedia;
use App\Domain\Seo\SearchAndSocial;
use App\Domain\Site\SiteLogo;
use App\Domain\Site\ViewModels\SiteView;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Teme\Contracts\Settings\SettingsReader;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
    Storage::fake('media');
    Storage::fake('media-originals');
    config(['teme.theme_paths' => [base_path('tests/Fixtures/themes/good')]]);
    themeActivate('good');
    // As on a site that chose its theme on the screen (ThemesScreenTest): publishing keeps it.
    DB::table('settings')->where('group_key', 'design')->update(['version' => 1]);
    $this->admin = User::factory()->create()->assignRole('administrator');
});

/** Publishes design.site_logo through the design Operations, as $actor. */
function siteLogoPublish(User $actor, string $mediaId): void
{
    app(SaveDesignDraft::class)->execute(new SaveDesignDraftInput(['design' => ['site_logo' => $mediaId]], (string) $actor->id));
    app(PublishDesign::class)->execute(new PublishDesignInput((string) $actor->id));
}

/** `$site->logo` as a theme reads it now. */
function siteLogoNow(): mixed
{
    return (new SiteView('Harbour', '', 'http://localhost/', 'en', 'en', 2026, null, new SiteLogo(app(SettingsReader::class), 'Harbour')))->logo;
}

/** A GIF of this size, uploaded: an image, but not one a logo may be. */
function siteLogoGif(User $actor): string
{
    $path = sys_get_temp_dir().DIRECTORY_SEPARATOR.'teme-'.Str::random(12).'.gif';
    imagegif(imagecreatetruecolor(200, 200), $path);

    return (string) mediaUpload($actor, $path, 'logo.gif', allowDuplicate: true)->id;
}

it('refuses a logo that isn\'t a live image, or isn\'t a PNG, JPEG, WebP or SVG picture, and drafts nothing', function (): void {
    $pdf = mediaUpload($this->admin, mediaPdf(), 'notes.pdf');

    expect(fn () => siteLogoPublish($this->admin, $pdf->id))->toThrow(ValidationException::class)
        ->and(fn () => siteLogoPublish($this->admin, siteLogoGif($this->admin)))->toThrow(ValidationException::class, 'The logo must be a PNG, JPEG, WebP or SVG picture.')
        ->and(DB::table('settings')->where('group_key', 'design')->value('draft_values'))->toBeNull()
        ->and(app(SettingsReader::class)->string('design', 'site_logo'))->toBe('');
});

it('writes nothing when the person may not change the design', function (): void {
    $logo = pageImage($this->admin, 300, 100);
    $editor = User::factory()->create()->assignRole('editor');

    expect(fn () => siteLogoPublish($editor, $logo->id))->toThrow(AuthorizationException::class)
        ->and(DB::table('settings')->where('group_key', 'design')->value('draft_values'))->toBeNull();
});

it('gives themes the logo with the site name as its alt text, and null when unset or in the trash', function (): void {
    expect(siteLogoNow())->toBeNull();

    $logo = pageImage($this->admin, 300, 100);
    siteLogoPublish($this->admin, $logo->id);

    expect(siteLogoNow()?->id)->toBe($logo->id)
        ->and(siteLogoNow()?->alt)->toBe('Harbour')
        ->and(siteLogoNow()?->decorative)->toBeFalse();

    app(TrashMedia::class)->execute(new MediaActionInput($logo->id, (string) $this->admin->id));

    expect(siteLogoNow())->toBeNull();
});

it('purges every stored page when the logo changes', function (): void {
    $folder = cacheOn();

    try {
        cachePage('/stored/', tags: ['url:/stored/']);
        expect(cacheEntry('/stored/'))->not->toBeNull();

        siteLogoPublish($this->admin, pageImage($this->admin, 300, 100)->id);

        expect(cacheEntry('/stored/'))->toBeNull();
    } finally {
        cacheOff($folder);
    }
});

it('tells the media library the image is the logo, which the trash warns of', function (): void {
    $logo = pageImage($this->admin, 300, 100);
    $other = pageImage($this->admin, 300, 100);
    siteLogoPublish($this->admin, $logo->id);

    expect($this->actingAs($this->admin)->getJson(route('media.show', ['media' => $logo->id]))->assertOk()->json('siteLogo'))->toBeTrue()
        ->and($this->actingAs($this->admin)->getJson(route('media.show', ['media' => $other->id]))->assertOk()->json('siteLogo'))->toBeFalse();
});

it('gives the Organization the site logo when it has none of its own, but not one under 112 pixels', function (): void {
    cmSettings(['publisher_type' => 'Organization'], SearchAndSocial::KEY);
    $logo = pageImage($this->admin, 300, 120);
    siteLogoPublish($this->admin, $logo->id);

    $graph = sdGraph('/');

    expect(sdNode($graph, 'http://localhost/#organization')['logo'] ?? null)->toBe(['@id' => 'http://localhost/#logo'])
        ->and(sdNode($graph, 'http://localhost/#logo')['width'] ?? null)->toBe(300);

    $own = pageImage($this->admin, 200, 200);
    cmSettings(['publisher_logo' => $own->id], SearchAndSocial::KEY);

    expect(sdNode(sdGraph('/'), 'http://localhost/#logo')['width'] ?? null)->toBe(200);

    cmSettings(['publisher_logo' => ''], SearchAndSocial::KEY);
    siteLogoPublish($this->admin, pageImage($this->admin, 300, 100)->id);
    $graph = sdGraph('/');

    expect(sdNode($graph, 'http://localhost/#organization'))->not->toHaveKey('logo')
        ->and(sdNode($graph, 'http://localhost/#logo'))->toBeNull();
});

it('says on Settings › Design whether the active theme draws the logo, and a theme that doesn\'t draws none', function (): void {
    $logo = pageImage($this->admin, 300, 100);
    siteLogoPublish($this->admin, $logo->id);

    expect(app(DesignScreen::class)->data()['themeShowsLogo'])->toBeFalse()
        ->and(app(DesignScreen::class)->data()['media']['site_logo'])->not->toBeNull();

    addrPublished($this->admin, 'Harbour');
    $html = addrGet('/harbour/')->assertOk()->getContent();

    expect($html)->not->toContain($logo->id);

    config(['teme.theme_paths' => []]);
    themeActivate('default');

    expect(app(DesignScreen::class)->data()['themeShowsLogo'])->toBeTrue();
});

it('takes an SVG logo, which the header draws from one file at every size (issue 926)', function (): void {
    $logo = mediaUpload($this->admin, mediaSvg('<circle cx="60" cy="20" r="10"/>'), 'logo.svg');
    config(['teme.theme_paths' => []]);
    themeActivate('default');
    siteLogoPublish($this->admin, $logo->id);
    addrPublished($this->admin, 'Harbour');

    $html = (string) addrGet('/harbour/')->assertOk()->getContent();
    preg_match('~<img[^>]*'.$logo->id.'[^>]*>~', $html, $image);

    expect($image[0] ?? '')->toContain("/{$logo->id}/v1/logo-w120.svg\"")
        ->toContain('width="120" height="40"')
        ->not->toContain('srcset');
});

it('gives the Organization a site logo of exactly 112 pixels, but not one a pixel short either way', function (int $width, int $height, bool $taken): void {
    cmSettings(['publisher_type' => 'Organization'], SearchAndSocial::KEY);
    siteLogoPublish($this->admin, pageImage($this->admin, $width, $height)->id);

    expect(array_key_exists('logo', sdNode(sdGraph('/'), 'http://localhost/#organization') ?? []))->toBe($taken);
})->with([
    '112 × 112' => [112, 112, true],
    '111 × 112' => [111, 112, false],
    '112 × 111' => [112, 111, false],
]);
