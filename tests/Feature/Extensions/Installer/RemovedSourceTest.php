<?php

declare(strict_types=1);

use App\Domain\Extensions\Installer\ProjectFile;

/*
 * What a package's removal leaves of its source in the extensions folder's
 * composer.json (issue 1486), so the saved source can be removed too.
 */

/**
 * The composer.json after $package goes: its repositories' addresses, and the sources left.
 *
 * @param  array<string, string>  $sources
 * @param  list<array{0: string, 1: string}>  $repositories  type and address
 * @param  array<string, array<string, string>>  $locked  each package's source and dist addresses, by name
 *
 * @return array{0: list<string>, 1: array<string, string>}
 */
function rmsLeft(string $package, array $sources, array $repositories, array $locked): array
{
    $project = (new ProjectFile)->without([
        'repositories' => [...array_map(fn (array $one): array => ['type' => $one[0], 'url' => $one[1]], $repositories), ['packagist.org' => false]],
        'extra' => ['teme' => ['core' => 'hash', 'sources' => $sources]],
    ], $package, array_map(fn (string $name): array => [
        'name' => $name,
        'source' => ['type' => 'git', 'url' => $locked[$name]['source'] ?? null],
        'dist' => ['type' => 'zip', 'url' => $locked[$name]['dist'] ?? null],
    ], array_keys($locked)));

    return [array_values(array_filter(array_column($project['repositories'], 'url'))), $project['extra']['teme']['sources']];
}

it('drops the Git repository of a package that goes, and keeps another’s', function (): void {
    expect(rmsLeft('acme/hello', ['acme/hello' => 'git', 'acme/other' => 'git'], [['vcs', 'https://git.example.com/acme/hello.git'], ['vcs', 'https://git.example.com/acme/other']], [
        'acme/hello' => ['source' => 'https://git.example.com/acme/hello.git'],
        'acme/other' => ['source' => 'https://git.example.com/acme/other.git'],
    ]))->toBe([['https://git.example.com/acme/other'], ['acme/other' => 'git']]);
});

it('drops one an earlier removal left behind', function (): void {
    expect(rmsLeft('acme/last', ['acme/last' => 'packagist'], [['vcs', 'https://git.example.com/acme/hello.git']], [
        'acme/last' => ['dist' => 'https://api.github.com/repos/acme/last/zipball/1'],
    ])[0])->toBe([]);
});

it('keeps the repository a package left needs, one brought along included', function (): void {
    expect(rmsLeft('acme/hello', ['acme/hello' => 'git'], [['vcs', 'https://git.example.com/acme/library.git']], [
        'acme/hello' => ['source' => 'https://git.example.com/acme/hello.git'],
        'acme/library' => ['source' => 'https://user@git.example.com/acme/library.git'],
    ])[0])->toBe(['https://git.example.com/acme/library.git']);
});

it('keeps every Git repository when it can’t tell which one a package left needs', function (): void {
    expect(rmsLeft('acme/hello', ['acme/hello' => 'git', 'acme/moved' => 'git'], [['vcs', 'https://git.example.com/acme/hello.git'], ['vcs', 'https://git.example.com/acme/old-name.git']], [
        'acme/hello' => ['source' => 'https://git.example.com/acme/hello.git'],
        'acme/moved' => ['source' => 'https://git.example.com/acme/moved.git'],
    ])[0])->toHaveCount(2);
});

it('drops a vendor’s list once nothing of a vendor’s is left, and never the directory’s or an upload’s', function (): void {
    $repositories = [['composer', 'https://repo.vendor.example'], ['composer', 'file:///srv/extensions/directory'], ['path', '/srv/extensions/packages/*/*/*']];

    expect(rmsLeft('vendor/pro', ['vendor/pro' => 'composer', 'acme/up' => 'upload'], $repositories, ['vendor/pro' => ['dist' => 'https://repo.vendor.example/pro.zip'], 'acme/up' => []])[0])
        ->toBe(['file:///srv/extensions/directory', '/srv/extensions/packages/*/*/*'])
        ->and(rmsLeft('vendor/pro', ['vendor/pro' => 'composer', 'vendor/more' => 'composer'], $repositories, ['vendor/pro' => [], 'vendor/more' => []])[0])
        ->toContain('https://repo.vendor.example');
});
