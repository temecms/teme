<?php

declare(strict_types=1);

use App\Domain\Updates\TemeVersion;

// A plugin's or theme's requires.teme is met by Teme's own version or by the
// plugin kit's (issue 1183): from Teme 2.0.0 the first number names a theme
// of work, so a plugin written for Teme 1.x keeps working while the kit is 1.x.

it('lets a plugin written for Teme 1 run on Teme 2, by the plugin kit’s version', function (): void {
    config(['teme.version' => '2.0.0']);
    $kit = (string) TemeVersion::kit();

    expect($kit)->toStartWith('1.')
        ->and(TemeVersion::meets('^1.0'))->toBeTrue()
        ->and(TemeVersion::meets('^1.24'))->toBeTrue()
        ->and(TemeVersion::meets('^2.0'))->toBeTrue();
});

it('refuses a plugin that needs a kit or a Teme this isn’t', function (): void {
    config(['teme.version' => '2.0.0']);

    expect(TemeVersion::meets('^3.0'))->toBeFalse()
        ->and(TemeVersion::meets('^1.99'))->toBeFalse();
});

it('keeps what the last Teme 2 accepted working on Teme 3 and later (issue 1410)', function (string $running): void {
    config(['teme.version' => $running]);

    expect(TemeVersion::meets('^2.4'))->toBeTrue()
        ->and(TemeVersion::meets('^2.14'))->toBeTrue()
        ->and(TemeVersion::meets('>=2.0 <3.0'))->toBeTrue()
        // Never one that names a Teme that was not made yet.
        ->and(TemeVersion::meets('^2.15'))->toBeFalse()
        ->and(TemeVersion::meets('^9.0'))->toBeFalse();
})->with(['3.0.0', '3.4.1', '4.0.0']);

it('doesn’t let an older Teme 2 pass for a newer one', function (): void {
    config(['teme.version' => '2.3.0']);

    expect(TemeVersion::meets('^2.4'))->toBeFalse();
});

it('says a constraint that isn’t one is not, as before', function (): void {
    expect(fn () => TemeVersion::meets('soon'))->toThrow(UnexpectedValueException::class);
});
