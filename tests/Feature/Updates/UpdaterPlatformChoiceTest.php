<?php

declare(strict_types=1);

use App\Domain\Updates\Updater\NoPlatform;
use App\Domain\Updates\Updater\UpdaterPlatforms;
use Teme\Contracts\Updates\HasUpdaterOfItsOwn;
use Teme\Contracts\Updates\UpdaterPlatform;
use Teme\UpdaterDokploy\DokployDriver;
use Tests\Fixtures\Updates\FakeUpdaterPlatform;

it('moves Teme through the driver TEME_UPDATER_PLATFORM names', function (string $name, bool $updaterOfItsOwn): void {
    config(['teme.updater.platform' => $name, 'teme.role' => null, 'teme.updater.dokploy.app_name' => null]);

    $platform = app(UpdaterPlatform::class);

    expect($platform)->toBeInstanceOf(DokployDriver::class)
        ->and($platform)->toBeInstanceOf(HasUpdaterOfItsOwn::class)
        ->and($platform->hasUpdaterOfItsOwn())->toBe($updaterOfItsOwn);
})->with([
    'a Compose service on Dokploy' => ['dokploy', true],
    'one Application on Dokploy' => ['dokploy-application', false],
]);

it('has no platform for a name no installed driver has', function (): void {
    config(['teme.updater.platform' => 'elsewhere', 'teme.role' => null, 'teme.updater.dokploy.app_name' => null]);

    expect(app(UpdaterPlatform::class))->toBeInstanceOf(NoPlatform::class)
        ->and(app(UpdaterPlatforms::class)->unknown())->toBeTrue()
        ->and(app(UpdaterPlatforms::class)->names())->toBe(['dokploy', 'dokploy-application', 'stackstead']);
});

it('moves a container that runs every role through Dokploy’s Application once it is given a Dokploy App Name', function (): void {
    config(['teme.updater.platform' => null, 'teme.role' => 'all', 'teme.updater.dokploy.app_name' => 'app-teme-x1y2z3']);

    expect(app(UpdaterPlatforms::class)->chosen())->toBe('dokploy-application')
        ->and(app(UpdaterPlatform::class))->toBeInstanceOf(DokployDriver::class)
        ->and(app(UpdaterPlatform::class)->hasUpdaterOfItsOwn())->toBeFalse();
});

it('has no platform in a container that runs every role until it is given a Dokploy App Name', function (?string $appName): void {
    config(['teme.updater.platform' => null, 'teme.role' => 'all', 'teme.updater.dokploy.app_name' => $appName]);

    expect(app(UpdaterPlatform::class))->toBeInstanceOf(NoPlatform::class)
        ->and(app(UpdaterPlatforms::class)->unknown())->toBeFalse();
})->with([null, '']);

it('has no platform for a container that runs one role, whatever else is set', function (): void {
    config(['teme.updater.platform' => null, 'teme.role' => null, 'teme.updater.dokploy.app_name' => 'app-teme-x1y2z3']);

    expect(app(UpdaterPlatform::class))->toBeInstanceOf(NoPlatform::class);
});

it('lets a driver package register its own name from its provider', function (): void {
    app(UpdaterPlatforms::class)->register('elsewhere', fn () => new FakeUpdaterPlatform);
    config(['teme.updater.platform' => 'elsewhere']);

    expect(app(UpdaterPlatform::class))->toBeInstanceOf(FakeUpdaterPlatform::class)
        ->and(app(UpdaterPlatforms::class)->unknown())->toBeFalse()
        ->and(app(UpdaterPlatforms::class)->names())->toBe(['dokploy', 'dokploy-application', 'elsewhere', 'stackstead']);
});
