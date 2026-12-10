<?php

declare(strict_types=1);

use App\Domain\Updates\TemeVersion;
use Composer\Semver\Semver;

it('takes a release’s version from the environment, and the untagged version for anything else', function (mixed $value, string $version, bool $tagged): void {
    expect(TemeVersion::fromEnvironment($value))->toBe($version)
        ->and(TemeVersion::isRelease((string) $value))->toBe($tagged);
})->with([
    'a release' => ['0.1.0', '0.1.0', true],
    'a pre-release' => ['0.1.0-rc.14', '0.1.0-rc.14', true],
    'an alpha' => ['0.2.0-alpha.1', '0.2.0-alpha.1', true],
    'unset' => [null, TemeVersion::UNTAGGED, false],
    'empty' => ['', TemeVersion::UNTAGGED, false],
    'a leading v' => ['v0.1.0', TemeVersion::UNTAGGED, false],
    'a commit tag' => ['sha-1a2b3c4d5e6f', TemeVersion::UNTAGGED, false],
    'an unknown label' => ['0.1.0-preview.1', TemeVersion::UNTAGGED, false],
    'a leading zero' => ['0.01.0', TemeVersion::UNTAGGED, false],
    'a word' => ['latest', TemeVersion::UNTAGGED, false],
]);

it('orders versions as the roadmap’s scheme does: alpha, beta, rc, then the release', function (): void {
    $versions = ['0.2.0-alpha.1', '0.1.0', '0.1.0-rc.13', '0.1.1', '0.1.0-rc.2', '0.1.0-beta.10', '0.1.0-alpha.5', '1.0.0'];

    usort($versions, TemeVersion::compare(...));

    expect($versions)->toBe(['0.1.0-alpha.5', '0.1.0-beta.10', '0.1.0-rc.2', '0.1.0-rc.13', '0.1.0', '0.1.1', '0.2.0-alpha.1', '1.0.0'])
        ->and(TemeVersion::compare('0.1.0-rc.14', '0.1.0-rc.14'))->toBe(0)
        ->and(TemeVersion::isPrerelease('0.1.0-rc.14'))->toBeTrue()
        ->and(TemeVersion::isPrerelease('0.1.0'))->toBeFalse();
});

it('keeps a revision only when it is a whole commit', function (mixed $value, ?string $revision): void {
    expect(TemeVersion::revision($value))->toBe($revision);
})->with([
    'a commit' => ['102fb4f937d05d3bce9744d0f3bb00c590c45a7f', '102fb4f937d05d3bce9744d0f3bb00c590c45a7f'],
    'upper case' => ['102FB4F937D05D3BCE9744D0F3BB00C590C45A7F', null],
    'short' => ['102fb4f9', null],
    'unset' => [null, null],
]);

it('reads the running version and whether it is a release from the configuration', function (): void {
    config(['teme.version' => '0.1.0-rc.14', 'teme.tagged' => true]);

    expect(TemeVersion::current())->toBe('0.1.0-rc.14')
        ->and(TemeVersion::tagged())->toBeTrue();
});

it('checks themes against the untagged version, which every theme’s ^0.1 accepts', function (): void {
    expect(TemeVersion::UNTAGGED)->toBe('0.1.0')
        ->and(Semver::satisfies(TemeVersion::UNTAGGED, '^0.1'))->toBeTrue()
        ->and(Semver::satisfies('0.1.0-rc.14', '^0.1'))->toBeTrue();
});

/** A fake `.git` folder in a temporary folder: HEAD, loose tags and packed refs. */
function fakeGit(string $head, array $loose = [], string $packed = ''): string
{
    $dir = sys_get_temp_dir().'/teme-git-'.bin2hex(random_bytes(4));
    mkdir($dir.'/refs/tags', 0777, true);
    mkdir($dir.'/refs/heads', 0777, true);
    file_put_contents($dir.'/HEAD', $head."\n");

    foreach ($loose as $path => $content) {
        file_put_contents($dir.'/'.$path, $content."\n");
    }

    if ($packed !== '') {
        file_put_contents($dir.'/packed-refs', $packed);
    }

    return $dir;
}

it('reads the release tag a detached HEAD sits on, from a lightweight tag', function (): void {
    $commit = str_repeat('a', 40);
    $dir = fakeGit($commit, ['refs/tags/v1.2.3' => $commit, 'refs/tags/v1.0.0' => str_repeat('b', 40)]);

    expect(TemeVersion::fromEnvironment(null, $dir))->toBe('1.2.3')
        ->and(TemeVersion::release(null, $dir))->toBe('1.2.3');
});

it('reads an annotated tag in packed-refs by its peeled line', function (): void {
    $commit = str_repeat('c', 40);
    $packed = "# pack-refs with: peeled fully-peeled sorted\n".str_repeat('d', 40)." refs/tags/v1.3.0-rc.1\n^{$commit}\n".str_repeat('e', 40)." refs/tags/v0.9.0\n^".str_repeat('f', 40)."\n";
    $dir = fakeGit($commit, packed: $packed);

    expect(TemeVersion::fromEnvironment(null, $dir))->toBe('1.3.0-rc.1');
});

it('follows a branch ref to its commit, and stays untagged when no tag is there', function (): void {
    $commit = str_repeat('1', 40);
    $dir = fakeGit('ref: refs/heads/main', ['refs/heads/main' => $commit, 'refs/tags/v1.0.0' => str_repeat('2', 40)]);

    expect(TemeVersion::fromEnvironment(null, $dir))->toBe(TemeVersion::UNTAGGED);

    file_put_contents($dir.'/refs/tags/v1.1.0', $commit);

    expect(TemeVersion::fromEnvironment(null, $dir))->toBe('1.1.0');
});

it('finds a branch tip in packed-refs, and ignores tags that are not releases', function (): void {
    $commit = str_repeat('3', 40);
    $dir = fakeGit('ref: refs/heads/main', ['refs/tags/nightly' => $commit, 'refs/tags/1.0.0' => $commit, 'refs/tags/v1.0' => $commit], "{$commit} refs/heads/main\n");

    expect(TemeVersion::fromEnvironment(null, $dir))->toBe(TemeVersion::UNTAGGED);
});

it('stays untagged with no .git folder', function (): void {
    expect(TemeVersion::fromEnvironment(null, sys_get_temp_dir().'/teme-no-git-'.bin2hex(random_bytes(4))))->toBe(TemeVersion::UNTAGGED);
});

it('lets a set TEME_VERSION win over the checkout', function (): void {
    $commit = str_repeat('a', 40);
    $dir = fakeGit($commit, ['refs/tags/v1.2.3' => $commit]);

    expect(TemeVersion::fromEnvironment('0.5.0', $dir))->toBe('0.5.0')
        ->and(TemeVersion::fromEnvironment('nonsense', $dir))->toBe('1.2.3');
});
