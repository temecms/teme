<?php

declare(strict_types=1);

use App\Domain\Plugins\CodeScan;
use App\Domain\Plugins\Manifest;
use App\Domain\Plugins\Workers\WorkerFinding;
use Tests\TestCase;

uses(TestCase::class);

/**
 * Each finding as "file:line rule N: sentence", for a readable failure.
 *
 * @param  list<WorkerFinding>  $findings
 *
 * @return list<string>
 */
function workerFindingLines(string $folder, array $findings): array
{
    return array_map(fn (WorkerFinding $finding): string => "{$folder}/{$finding->file}:{$finding->line} rule {$finding->rule}: {$finding->sentence}", $findings);
}

/**
 * Teme's own plugins and the handbook's example plugins, by folder.
 *
 * @return list<string>
 */
function workerSafetyPlugins(): array
{
    $root = dirname(__DIR__, 2);

    return [...(glob($root.'/plugins/*', GLOB_ONLYDIR) ?: []), ...(glob($root.'/docs/guides/developers/examples/plugins/*', GLOB_ONLYDIR) ?: [])];
}

/*
 * Issue 946 (docs/guides/developers/plugins/worker-safety.md): Teme's own
 * plugins and themes, and the examples the handbook teaches from, break no
 * worker-safety rule the scan can see.
 */
it('finds nothing in Teme’s own plugins and the handbook’s example plugins', function (): void {
    $scan = app(CodeScan::class);
    $lines = [];

    expect(workerSafetyPlugins())->not->toBeEmpty();

    foreach (workerSafetyPlugins() as $folder) {
        $composer = is_file($folder.'/composer.json') ? json_decode((string) file_get_contents($folder.'/composer.json'), true, flags: JSON_THROW_ON_ERROR) : null;
        $manifest = new Manifest(json_decode((string) file_get_contents($folder.'/teme-plugin.json'), true, flags: JSON_THROW_ON_ERROR));
        $read = $scan->read($folder, is_array($composer) ? $composer : null, $manifest->pluginClass() === '' ? null : $manifest->pluginClass());

        array_push($lines, ...workerFindingLines(basename($folder), $read['worker']->findings));
    }

    expect($lines)->toBe([]);
});

it('finds nothing in Teme’s own themes', function (): void {
    $themes = glob(dirname(__DIR__, 2).'/themes/*', GLOB_ONLYDIR) ?: [];
    $lines = [];

    expect($themes)->not->toBeEmpty();

    foreach ($themes as $folder) {
        array_push($lines, ...workerFindingLines(basename($folder), app(CodeScan::class)->theme($folder)->findings));
    }

    expect($lines)->toBe([]);
});

it('declares Teme’s own SEO plugin safe for workers', function (): void {
    $manifest = new Manifest(json_decode((string) file_get_contents(dirname(__DIR__, 2).'/plugins/seo/teme-plugin.json'), true, flags: JSON_THROW_ON_ERROR));

    expect($manifest->workerSafe())->toBeTrue();
});
