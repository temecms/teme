<?php

declare(strict_types=1);

use App\Domain\Plugins\Models\PluginRecord;
use App\Domain\Plugins\PluginLoader;
use App\Domain\Plugins\PluginRegistry;
use App\Domain\Plugins\Seams\PluginServices;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Teme\Contracts\Plugins\Plugin;
use Tests\Fixtures\Plugins\PluginFixtures;

uses(RefreshDatabase::class);

afterEach(fn () => PluginFixtures::forget());

/**
 * A copy of the keyfile plugin whose class asks for these contracts.
 *
 * @param  list<string>  $asks
 * @param  array<string, mixed>  $manifest
 */
function offeredKeeper(array $asks, array $manifest = []): string
{
    $class = 'Keeper'.bin2hex(random_bytes(4));
    $parameters = implode(', ', array_map(fn (string $type, int $n): string => "private \\{$type} \$door{$n}", $asks, array_keys($asks)));

    return PluginFixtures::copy('keyfile', ['plugin' => 'Tests\\Fixtures\\Plugins\\Keyfile\\'.$class, ...$manifest], files: [
        "src/{$class}.php" => <<<PHP
            <?php

            namespace Tests\\Fixtures\\Plugins\\Keyfile;

            final class {$class} implements \\Teme\\Contracts\\Plugins\\Plugin
            {
                public function __construct({$parameters}) {}

                public function register(\\Teme\\Contracts\\Hooks\\Hooks \$hooks): void {}
            }
            PHP,
    ]);
}

it('lets a plugin ask for every contract its doors can give (issue 1316)', function (): void {
    $source = (string) file_get_contents(app_path('Domain/Plugins/Doors/PluginDoors.php'));
    preg_match_all('/^\s*(?:\$offered\[(\w+)::class\] =|(\w+)::class => )/m', $source, $given);
    preg_match_all('/^use (Teme\\\\Contracts\\\\[\\\\\w]+\\\\(\w+));/m', $source, $uses);
    $imports = array_combine($uses[2], $uses[1]);
    $names = array_values(array_unique(array_filter([...$given[1], ...$given[2]])));

    expect(count($names))->toBeGreaterThan(35)
        ->and(array_values(array_diff(array_map(fn (string $name): string => $imports[$name] ?? $name, $names), PluginServices::OFFERED)))->toBe([]);
});

it('enables and starts a plugin whose constructor asks for its secret store and its downloads', function (): void {
    $this->seed(RoleSeeder::class);
    PluginFixtures::use(offeredKeeper(['Teme\Contracts\Settings\PluginSecretStore', 'Teme\Contracts\Http\OutboundDownloads'], ['capabilities' => ['routes.public', 'http'], 'hosts' => ['api.example.com']]));

    $this->artisan('teme:plugins:enable', ['name' => 'tests/keyfile', '--agree' => true])->assertSuccessful();
    $record = PluginRecord::query()->where('name', 'tests/keyfile')->sole();

    expect($record->state)->toBe(PluginRecord::ENABLED)
        ->and(app(PluginLoader::class)->instance(app(PluginRegistry::class)->find('tests/keyfile'), $record))->toBeInstanceOf(Plugin::class);
});

it('refuses a constructor that asks for one of these doors without what gives it', function (string $type, array $manifest, string $words): void {
    PluginFixtures::use(offeredKeeper([$type], $manifest));

    expect(implode(' ', app(PluginRegistry::class)->find('tests/keyfile')->problems))->toContain($words);
})->with([
    'the secret store with no secret setting' => ['Teme\Contracts\Settings\PluginSecretStore', ['contributes' => ['settings' => []], 'rootFiles' => []], 'declares no secret setting'],
    'downloads without http' => ['Teme\Contracts\Http\OutboundDownloads', [], 'doesn’t ask for http'],
    'AI runs with no task that uses tools' => ['Teme\Contracts\Ai\SiteAiRuns', [], 'declares no AI task that uses tools'],
]);
