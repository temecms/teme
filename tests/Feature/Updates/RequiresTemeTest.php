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

it('says a constraint that isn’t one is not, as before', function (): void {
    expect(fn () => TemeVersion::meets('soon'))->toThrow(UnexpectedValueException::class);
});
