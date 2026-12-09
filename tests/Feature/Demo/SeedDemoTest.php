<?php

declare(strict_types=1);

use App\Domain\Comments\Models\Comment;
use App\Domain\Contents\Models\Content;
use App\Domain\Contents\Models\ContentRevision;
use App\Domain\Design\SiteDesign;
use App\Domain\Regions\RegionDeclarations;
use App\Domain\Themes\ThemeRegistry;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Teme\Testing\InteractsWithTeme;

uses(RefreshDatabase::class, InteractsWithTeme::class);

beforeEach(function (): void {
    $this->person('administrator');
    config(['teme.theme_paths' => [base_path('themes/default')]]);
});

it('builds a small site that draws the home page, an article, an archive and a search', function (): void {
    $this->artisan('teme:demo:seed')->assertSuccessful();

    expect(Content::query()->where('type', 'post')->count())->toBe(12)
        ->and(Content::query()->where('type', 'page')->count())->toBe(3)
        ->and(Comment::query()->where('status', 'approved')->count())->toBeGreaterThan(5);

    $post = Content::query()->where('type', 'post')->orderBy('id')->firstOrFail();
    $slug = $post->slug;

    $this->fetch('/')->assertOk();
    $this->fetch('/'.$slug.'/')->assertOk()->assertSee($post->title);
    $this->fetch('/category/travel/')->assertOk();
    $this->fetch('/?s=harbour')->assertOk();
    $this->fetch('/about/')->assertOk();
});

it('refuses a site that already has content', function (): void {
    $this->publish('Already here');

    $this->artisan('teme:demo:seed')->assertFailed();

    expect(Content::query()->where('type', 'post')->count())->toBe(1);
});

it('goes on with a site that has content when told to', function (): void {
    $this->publish('Already here');

    $this->artisan('teme:demo:seed --force')->assertSuccessful();

    expect(Content::query()->where('type', 'post')->count())->toBe(13);
});

it('refuses a production site unless told to go on', function (): void {
    app()->detectEnvironment(fn (): string => 'production');

    $this->artisan('teme:demo:seed')->assertFailed();

    expect(Content::query()->where('type', 'post')->count())->toBe(0);
});

it('refuses a size that is neither small nor large', function (): void {
    $this->artisan('teme:demo:seed --size=huge')->assertFailed();

    expect(Content::query()->count())->toBe(0);
});

it('refuses a theme that is not there', function (): void {
    $this->artisan('teme:demo:seed --theme=no-such-theme')->assertFailed();

    expect(Content::query()->where('type', 'post')->count())->toBe(0);
});

it('writes nothing when the site has no administrator', function (): void {
    $this->artisan('migrate:fresh', ['--force' => true]);

    $this->artisan('teme:demo:seed')->assertFailed();

    expect(Content::query()->count())->toBe(0);
});

it('fills the regions the theme declares', function (): void {
    $this->artisan('teme:demo:seed')->assertSuccessful();

    $declared = array_keys(app(RegionDeclarations::class)->for(app(ThemeRegistry::class)->find('default')));

    expect(Content::query()->where('type', 'region')->whereIn('slug', array_map(fn (string $region): string => 'default--'.$region, $declared))->count())->toBe(count($declared));
});

it('gives the people it makes a picture and a bio, and spreads the posts over time', function (): void {
    $this->artisan('teme:demo:seed')->assertSuccessful();

    $editors = User::role('editor')->get();

    expect($editors)->toHaveCount(3)
        ->and($editors->every(fn (User $editor): bool => $editor->picture_media_id !== null && ($editor->bio ?? '') !== ''))->toBeTrue()
        ->and(Content::query()->where('type', 'post')->distinct()->count(DB::raw('date(published_at)')))->toBeGreaterThan(8);
});

it('builds a large site with more of everything, and a second page of posts', function (): void {
    $this->artisan('teme:demo:seed --size=large')->assertSuccessful();

    expect(Content::query()->where('type', 'post')->count())->toBe(60)
        ->and(Content::query()->where('type', 'page')->count())->toBe(6)
        ->and(User::role('editor')->count())->toBe(8);

    $this->fetch('/page/2/')->assertOk();
});

it('applies the settings and region cards a theme ships in its demo folder', function (): void {
    $folder = sys_get_temp_dir().'/teme-demo-'.bin2hex(random_bytes(4)).'/demo-theme';
    File::copyDirectory(base_path('tests/Fixtures/themes/good'), $folder);
    $manifest = json_decode((string) file_get_contents($folder.'/teme-theme.json'), true, 512, JSON_THROW_ON_ERROR);
    $manifest['code'] = 'demo-theme';
    $manifest['requires'] = ['teme' => '>=0.1.0-dev'];
    file_put_contents($folder.'/teme-theme.json', json_encode($manifest, JSON_THROW_ON_ERROR));
    File::ensureDirectoryExists($folder.'/demo');
    file_put_contents($folder.'/demo/demo.json', json_encode([
        'settings' => ['feed_layout' => 'grid'],
        'regions' => ['after-content' => [['type' => 'callout', 'attrs' => ['tone' => 'tip', 'text' => 'From the theme demo data.']]]],
    ], JSON_THROW_ON_ERROR));
    $this->theme($folder);

    $this->artisan('teme:demo:seed --theme=demo-theme')->assertSuccessful();

    $region = Content::query()->where('type', 'region')->where('slug', 'demo-theme--after-content')->firstOrFail();

    expect(app(SiteDesign::class)->themeSettings()['feed_layout'])->toBe('grid')
        ->and(json_encode(ContentRevision::query()->findOrFail($region->published_revision_id)->document))->toContain('From the theme demo data.');
});
