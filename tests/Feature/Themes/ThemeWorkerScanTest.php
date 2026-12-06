<?php

declare(strict_types=1);

use App\Domain\Design\Operations\ActivateTheme;
use App\Domain\Design\Operations\Input\ActivateThemeInput;
use App\Domain\Plugins\CodeScan;
use App\Domain\Plugins\Workers\WorkerFinding;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Teme\Contracts\Settings\SettingsReader;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    // Restless: a usable theme whose composer and views break rules 1, 2, 5 and 6, in a folder deleted after each test.
    $this->folder = sys_get_temp_dir().'/teme-restless-'.getmypid().'-'.uniqid().'/restless';
    mkdir($this->folder.'/views/templates', 0777, true);
    mkdir($this->folder.'/composers', 0777, true);
    file_put_contents($this->folder.'/teme-theme.json', (string) json_encode(pageManifest(['code' => 'restless', 'name' => 'Restless'])));
    file_put_contents($this->folder.'/views/templates/index.blade.php', implode("\n", [
        '<x-teme::document><main id="main">',
        '@php',
        '    static $drawn = 0;',
        '    ini_set(\'precision\', \'10\');',
        '@endphp',
        '{{ config([\'app.name\' => \'Restless\']) }}',
        '{{ $site->name }}',
        '</main></x-teme::document>',
    ]));
    file_put_contents($this->folder.'/composers/Counts.php', implode("\n", [
        '<?php',
        'namespace Restless;',
        'final class Counts',
        '{',
        '    private static int $views = 0;',
        '    private int $own = 0;',
        '    public function with(): array { global $restless; $this->own++; return []; }',
        '}',
    ]));
});

afterEach(function (): void {
    File::deleteDirectory(dirname($this->folder));
});

it('scans a theme’s composers and views for rules 1, 2, 5 and 6, reading its views without compiling them', function (): void {
    $findings = array_map(fn (WorkerFinding $finding): array => [$finding->file, $finding->rule], app(CodeScan::class)->theme($this->folder)->findings);

    expect($findings)->toEqualCanonicalizing([
        ['composers/Counts.php', WorkerFinding::STATICS],
        ['composers/Counts.php', WorkerFinding::GLOBALS],
        ['views/templates/index.blade.php', WorkerFinding::STATICS],
        ['views/templates/index.blade.php', WorkerFinding::PROCESS],
        ['views/templates/index.blade.php', WorkerFinding::FRAMEWORK],
    ]);
});

it('finds, in a view, each rule broken on the line it is written', function (): void {
    file_put_contents($this->folder.'/views/templates/index.blade.php', implode("\n", [
        '<x-restless-card :title="$site->name" />',
        '{{-- static $comment = 1; --}}',
        '@if (config([\'app.name\' => \'Restless\']))',
        '    {!! ini_set(\'precision\', \'10\') !!}',
        '@endif',
        '@php static $drawn = 0; @endphp',
        '@{{ config([\'shown\' => \'as written\']) }}',
    ]));

    $findings = array_map(fn (WorkerFinding $finding): array => [$finding->file, $finding->line, $finding->rule], app(CodeScan::class)->theme($this->folder)->findings);
    $inView = array_values(array_filter($findings, fn (array $finding): bool => $finding[0] === 'views/templates/index.blade.php'));

    expect(array_map(fn (array $finding): array => [$finding[1], $finding[2]], $inView))->toBe([[3, WorkerFinding::FRAMEWORK], [4, WorkerFinding::PROCESS], [6, WorkerFinding::STATICS]]);
});

it('finds nothing in a theme that keeps nothing', function (): void {
    expect(app(CodeScan::class)->theme(base_path('tests/Fixtures/themes/good'))->findings)->toBe([]);
});

it('activates a theme whatever its scan finds, in this release', function (): void {
    $this->seed(RoleSeeder::class);
    config(['teme.theme_paths' => [base_path('tests/Fixtures/themes/good'), $this->folder]]);
    themeActivate('good');
    DB::table('settings')->where('group_key', 'design')->update(['version' => 1]);
    $admin = User::factory()->create()->assignRole('administrator');

    app(ActivateTheme::class)->execute(new ActivateThemeInput('restless', (string) $admin->id));

    expect(app(SettingsReader::class)->string('design', 'theme'))->toBe('restless');
});

it('activates a theme whose view uses a component of its own', function (): void {
    $this->seed(RoleSeeder::class);
    file_put_contents($this->folder.'/views/templates/index.blade.php', '<x-teme::document><main id="main"><x-restless-card :title="$site->name" /></main></x-teme::document>');
    config(['teme.theme_paths' => [base_path('tests/Fixtures/themes/good'), $this->folder]]);
    themeActivate('good');
    DB::table('settings')->where('group_key', 'design')->update(['version' => 1]);
    $admin = User::factory()->create()->assignRole('administrator');

    app(ActivateTheme::class)->execute(new ActivateThemeInput('restless', (string) $admin->id));

    expect(app(SettingsReader::class)->string('design', 'theme'))->toBe('restless');
});
