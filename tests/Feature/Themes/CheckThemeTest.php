<?php

declare(strict_types=1);

use App\Domain\Themes\ActiveTheme;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
    config(['teme.theme_paths' => [
        base_path('tests/Fixtures/themes/good'),
        base_path('tests/Fixtures/themes/broken'),
        base_path('tests/Fixtures/themes/h1-none-single'),
        base_path('tests/Fixtures/themes/h1-two-home'),
        base_path('tests/Fixtures/themes/skinned'),
        base_path('tests/Fixtures/themes/js-mid'),
        base_path('tests/Fixtures/themes/js-heavy'),
    ]]);
    $this->editor = User::factory()->create()->assignRole('editor');
});

it('reads what the theme ships, not a draft kept beside it (issue 1982)', function (): void {
    config(['teme.theme_paths' => [base_path('tests/Fixtures/themes/drafts')]]);

    $this->artisan('teme:theme:check', ['code' => 'drafts'])
        ->doesntExpectOutputToContain('seems to do the work')
        ->assertSuccessful();
});

it('names the file it found each sign of a block’s work in (issue 1982)', function (): void {
    config(['teme.theme_paths' => [base_path('tests/Fixtures/themes/blocks-own')]]);

    Artisan::call('teme:theme:check', ['code' => 'blocks-own', '--json' => true]);
    $warnings = json_decode(Artisan::output(), true)['warnings'];

    expect(implode("\n", $warnings))->toContain('<x-teme::menu-toggle> itself (aria-expanded in assets/own.js, Escape in assets/own.js)');
});

it('names the ids a heading in an article could take too, and no others (issue 1996)', function (): void {
    config(['teme.theme_paths' => [base_path('tests/Fixtures/themes/drafts')]]);

    Artisan::call('teme:theme:check', ['code' => 'drafts', '--json' => true]);

    expect(json_decode(Artisan::output(), true)['warnings'])->toContain('A heading in an article can get one of these ids too, made from its words: menu. Begin each id in your views with the theme’s code, such as drafts-menu.');
});

it('passes a good theme and reports its asset sizes', function (): void {
    $this->artisan('teme:theme:check', ['code' => 'good'])
        ->expectsOutputToContain('CSS')
        ->assertSuccessful();
});

it('fails a broken theme and lists every error', function (): void {
    $this->artisan('teme:theme:check', ['code' => 'broken'])
        ->expectsOutputToContain('single-page-landing')
        ->assertFailed();
});

it('passes the default theme with one H1 on its home page and on an item', function (): void {
    config(['teme.theme_paths' => []]);
    addrPublished($this->editor, 'Hello World');

    $this->artisan('teme:theme:check', ['code' => 'default', '--json' => true])
        ->expectsOutputToContain('"errors": []')
        ->assertSuccessful();
});

it('fails a theme whose single pages have no H1', function (): void {
    addrPublished($this->editor, 'Hello World');

    $this->artisan('teme:theme:check', ['code' => 'h1-none-single'])
        ->expectsOutputToContain('The single item page /hello-world/ has no H1.')
        ->assertFailed();
});

it('fails a theme whose home page has two H1s', function (): void {
    addrPublished($this->editor, 'Hello World');

    $this->artisan('teme:theme:check', ['code' => 'h1-two-home'])
        ->expectsOutputToContain('The home page has more than one H1 (2).')
        ->assertFailed();
});

it('reports the H1 errors in the JSON report beside the other errors', function (): void {
    addrPublished($this->editor, 'Hello World');

    $this->artisan('teme:theme:check', ['code' => 'h1-two-home', '--json' => true])
        ->expectsOutputToContain('The home page has more than one H1 (2).')
        ->assertFailed();
});

it('draws the checked theme and not the active one, and gives the site its own back', function (): void {
    addrPublished($this->editor, 'Hello World');
    themeActivate('good');

    $this->artisan('teme:theme:check', ['code' => 'h1-none-single'])->assertFailed();

    expect(app(ActiveTheme::class)->get()?->code)->toBe('good');
    addrGet('/hello-world/')->assertOk()->assertSee('data-template="single"', false);
});

it('warns that no single page was checked when nothing is published', function (): void {
    $this->artisan('teme:theme:check', ['code' => 'good'])
        ->expectsOutputToContain('no item is published')
        ->assertSuccessful();
});

it('says the heading check did not run when the database cannot be read, and does not say the theme passes', function (): void {
    DB::connection()->beforeExecuting(fn () => throw new RuntimeException('no database'));

    $this->artisan('teme:theme:check', ['code' => 'good'])
        ->expectsOutputToContain('The heading check didn\'t run: the site\'s database could not be read.')
        ->doesntExpectOutputToContain('The theme passes.')
        ->assertSuccessful();
});

it('finds x-teme::between-items in a skin folder the root template only includes', function (): void {
    $this->artisan('teme:theme:check', ['code' => 'skinned'])
        ->doesntExpectOutputToContain('x-teme::between-items')
        ->assertSuccessful();
});

it('passes a theme whose JavaScript sits between 5 KB and 20 KB compressed without a budget warning', function (): void {
    $this->artisan('teme:theme:check', ['code' => 'js-mid'])
        ->doesntExpectOutputToContain('over the')
        ->assertSuccessful();
});

it('counts the scripts an entry imports, each once, and their styles (issue 1628)', function (): void {
    $folder = sys_get_temp_dir().'/teme-theme-'.bin2hex(random_bytes(4)).'/js-heavy';
    File::copyDirectory(base_path('tests/Fixtures/themes/js-heavy'), $folder);
    file_put_contents($folder.'/public/build/assets/entry.js', 'import "./theme-heavy.js";');
    file_put_contents($folder.'/public/build/assets/shared.css', 'p{color:red}');
    file_put_contents($folder.'/public/build/manifest.json', json_encode([
        'assets/js/theme.js' => ['file' => 'assets/entry.js', 'isEntry' => true, 'imports' => ['_shared.js', '_again.js']],
        '_shared.js' => ['file' => 'assets/theme-heavy.js', 'css' => ['assets/shared.css'], 'imports' => ['_again.js']],
        '_again.js' => ['file' => 'assets/theme-heavy.js', 'imports' => ['_shared.js']],
    ]));
    config(['teme.theme_paths' => [$folder]]);

    Artisan::call('teme:theme:check', ['code' => 'js-heavy', '--json' => true]);
    $report = json_decode(Artisan::output(), true);
    File::deleteDirectory(dirname($folder));

    expect(array_map(basename(...), array_column($report['files'], 'file')))->toBe(['entry.js', 'theme-heavy.js', 'shared.css'])
        ->and(implode("\n", $report['warnings']))->toContain('over the 20 KB budget')
        ->and($report['css'])->toBeGreaterThan(0);
});

it('warns when JavaScript is over 20 KB compressed and still succeeds', function (): void {
    $this->artisan('teme:theme:check', ['code' => 'js-heavy'])
        ->expectsOutputToContain('over the 20 KB budget')
        ->assertSuccessful();
});
