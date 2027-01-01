<?php

declare(strict_types=1);

use App\Domain\Extensions\CorePins;
use App\Domain\Updates\TemeVersion;
use Composer\Semver\VersionParser;

// A plugin's or theme's requires.teme is met by Teme's own version or by the
// plugin kit's (issue 1183): from Teme 2.0.0 the first number names a theme
// of work, so a plugin written for kit 1 kept working on Teme 2, 3 and 4. On
// Teme 5, whose kit is 2, it still does (issue 820).

it('runs a plugin written for kit 1 on the Teme whose kit is 2, and one for kit 2', function (string $constraint, bool $kitOne): void {
    config(['teme.version' => '5.0.0']);

    expect((string) TemeVersion::kit())->toStartWith('2.')
        ->and(TemeVersion::meets($constraint))->toBeTrue()
        ->and(TemeVersion::namesKitOne($constraint))->toBe($kitOne);
})->with([
    'kit 1' => ['^1.0', true],
    'a late kit 1' => ['^1.42', true],
    'kit 1, as a range' => ['>=1.23.0 <2.0', true],
    'the Teme 2 of its time' => ['^2.4', true],
    'kit 2' => ['^2.0', false],
    'either kit' => ['^1.30 || ^2.0', false],
    'Teme’s own version' => ['^5.0', false],
]);

it('refuses a plugin that needs a kit or a Teme this isn’t', function (): void {
    config(['teme.version' => '5.0.0']);

    expect(TemeVersion::meets('^3.0'))->toBeFalse()
        ->and(TemeVersion::meets('^1.99'))->toBeFalse()
        ->and(TemeVersion::namesKitOne('^3.0'))->toBeFalse()
        ->and(TemeVersion::namesKitOne('soon'))->toBeFalse();
});

it('lets Composer install a plugin written for either kit beside the other, and none for a kit it isn’t', function (): void {
    $pin = app(CorePins::class)->build(['packages' => [['name' => 'teme/contracts', 'version' => '2.3.0'], ['name' => 'acme/tool', 'version' => '2.3.0']]], 'temecms/teme')['replace'];
    $takes = fn (string $constraint): bool => new VersionParser()->parseConstraints($constraint)->matches(new VersionParser()->parseConstraints($pin['teme/contracts']));

    expect($takes('^1.30'))->toBeTrue()
        ->and($takes('^2.0'))->toBeTrue()
        ->and($takes('^2.4'))->toBeFalse()
        ->and($takes('^3.0'))->toBeFalse()
        // Every other package keeps its one version.
        ->and($pin['acme/tool'])->toBe('2.3.0');
});

it('keeps what the last Teme 2 accepted working on Teme 3 and later (issue 1410)', function (string $running): void {
    config(['teme.version' => $running]);

    expect(TemeVersion::meets('^2.4'))->toBeTrue()
        ->and(TemeVersion::meets('^2.14'))->toBeTrue()
        ->and(TemeVersion::meets('>=2.0 <3.0'))->toBeTrue()
        // Never one that names a Teme that was not made yet.
        ->and(TemeVersion::meets('^2.15'))->toBeFalse()
        ->and(TemeVersion::meets('^9.0'))->toBeFalse();
})->with(['3.0.0', '3.4.1', '4.0.0', '5.0.0']);

it('doesn’t let an older Teme 2 pass for a newer one', function (): void {
    config(['teme.version' => '2.3.0']);

    expect(TemeVersion::meets('^2.4'))->toBeFalse();
});

it('says a constraint that isn’t one is not, as before', function (): void {
    expect(fn () => TemeVersion::meets('soon'))->toThrow(UnexpectedValueException::class);
});
