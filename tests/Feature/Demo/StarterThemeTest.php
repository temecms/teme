<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Teme\Testing\InteractsWithTeme;

uses(RefreshDatabase::class, InteractsWithTeme::class);

/**
 * A new empty folder to make a theme in.
 */
function themeParent(): string
{
    $parent = sys_get_temp_dir().'/teme-new-'.bin2hex(random_bytes(4));
    File::ensureDirectoryExists($parent);

    return $parent;
}

/**
 * What teme:theme:check says of this theme, as the report it prints.
 *
 * @return array{errors: list<string>, warnings: list<string>}
 */
function themeReport(string $code): array
{
    Artisan::call('teme:theme:check', ['code' => $code, '--json' => true]);

    return json_decode(Artisan::output(), true);
}

it('passes teme:theme:check with no error and no warning, the blank starter', function (): void {
    $this->theme(base_path('docs/examples/themes/blank'));
    $this->publish('A first post');

    $report = themeReport('blank');

    expect($report['errors'])->toBe([])
        ->and($report['warnings'])->toBe([])
        ->and($report['headingsRan'])->toBeTrue();
});

it('draws the home page, a post, an archive, a search and a missing page with the blank starter', function (): void {
    $this->theme(base_path('docs/examples/themes/blank'))->activate();
    $this->publish('A first post', options: ['category' => 'News', 'image' => true, 'body' => ['Some words.']]);

    $this->fetch('/')->assertOk()->assertSee('A first post');
    $this->fetch('/a-first-post/')->assertOk()->assertSee('Some words.');
    $this->fetch('/category/news/')->assertOk()->assertSee('A first post');
    $this->fetch('/?s=first')->assertOk();
    $this->fetch('/nowhere-at-all/')->assertNotFound()->assertSee('We couldn’t find that page');
});

it('makes a new theme that passes the check, with the code, name and author given', function (): void {
    $parent = themeParent();

    $this->artisan('teme:theme:new', ['code' => 'my-theme', '--name' => 'My theme', '--author' => 'Ada Example', '--path' => $parent])->assertSuccessful();

    $manifest = json_decode((string) file_get_contents($parent.'/my-theme/teme-theme.json'), true);
    expect($manifest['code'])->toBe('my-theme')->and($manifest['name'])->toBe('My theme')->and($manifest['author'])->toBe('Ada Example')
        ->and(file_exists($parent.'/my-theme/composer.json'))->toBeFalse();

    $this->theme($parent.'/my-theme');
    $this->publish('A first post');
    $report = themeReport('my-theme');

    expect($report['errors'])->toBe([])->and($report['warnings'])->toBe([]);
});

it('makes a Composer package when asked', function (): void {
    $parent = themeParent();

    $this->artisan('teme:theme:new', ['code' => 'pkg-theme', '--package' => true, '--name' => 'Pkg', '--author' => 'Ada Example', '--path' => $parent])->assertSuccessful();

    $composer = json_decode((string) file_get_contents($parent.'/pkg-theme/composer.json'), true);
    expect($composer['type'])->toBe('teme-theme')->and($composer['name'])->toBe('ada-example/theme-pkg-theme');
});

it('asks for the name and author when they are not given', function (): void {
    $parent = themeParent();

    $this->artisan('teme:theme:new', ['code' => 'asked-theme', '--path' => $parent])
        ->expectsQuestion('The theme’s name', 'Asked')
        ->expectsQuestion('Its author', 'Someone')
        ->assertSuccessful();

    expect(json_decode((string) file_get_contents($parent.'/asked-theme/teme-theme.json'), true)['name'])->toBe('Asked');
});

it('refuses a code a theme already has, and makes no folder', function (): void {
    $parent = themeParent();

    $this->artisan('teme:theme:new', ['code' => 'default', '--name' => 'X', '--author' => 'Y', '--path' => $parent])->assertFailed();

    expect(File::exists($parent.'/default'))->toBeFalse();
});

it('refuses a code the theme’s own check would refuse (issue 1627)', function (string $code): void {
    $parent = themeParent();

    $this->artisan('teme:theme:new', ['code' => $code, '--name' => 'X', '--author' => 'Y', '--path' => $parent])->assertFailed();

    expect(File::exists($parent.'/'.$code))->toBeFalse();
})->with(['two hyphens' => 'my--theme', 'a hyphen last' => 'my-theme-']);

it('refuses a folder that already exists, and leaves it alone', function (): void {
    $parent = themeParent();
    File::ensureDirectoryExists($parent.'/taken-folder');
    file_put_contents($parent.'/taken-folder/keep.txt', 'mine');

    $this->artisan('teme:theme:new', ['code' => 'taken-folder', '--name' => 'X', '--author' => 'Y', '--path' => $parent])->assertFailed();

    expect(file_get_contents($parent.'/taken-folder/keep.txt'))->toBe('mine')->and(File::exists($parent.'/taken-folder/teme-theme.json'))->toBeFalse();
});

it('refuses a code a theme may not have', function (): void {
    $parent = themeParent();

    $this->artisan('teme:theme:new', ['code' => 'Bad Code', '--name' => 'X', '--author' => 'Y', '--path' => $parent])->assertFailed();

    expect(File::files($parent))->toBe([])->and(File::directories($parent))->toBe([]);
});
