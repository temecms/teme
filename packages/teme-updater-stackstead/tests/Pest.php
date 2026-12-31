<?php

/**
 * The Stackstead driver's own test setup: the core test case, Stackstead's deploy API in memory, and the helpers its
 * tests share.
 *
 * @package Teme
 * @since   1.13.0
 * @license MIT
 */

declare(strict_types=1);

use App\Domain\Settings\SettingsWrite;
use App\Domain\Settings\SettingsWriter;
use Teme\Contracts\Updates\UpdaterPlatform;
use Teme\UpdaterStackstead\StacksteadDriver;
use Teme\UpdaterStackstead\StacksteadSettings;
use Teme\UpdaterStackstead\Tests\Support\FakeStacksteadService;
use Tests\TestCase;

require_once __DIR__.'/Support/FakeStacksteadService.php';

pest()->extend(TestCase::class)->in(__DIR__);

/**
 * The driver chosen by `TEME_UPDATER_PLATFORM=stackstead`, with the deploy token set on the server and Stackstead's
 * deploy API answered in memory at its address.
 */
function ssStackstead(): FakeStacksteadService
{
    config(['teme.updater.platform' => 'stackstead', 'teme.updater.stackstead.url' => FakeStacksteadService::URL]);
    ssServerToken(FakeStacksteadService::TOKEN);

    return new FakeStacksteadService;
}

/**
 * The driver the updater would build now.
 */
function ssDriver(): StacksteadDriver
{
    $driver = app(UpdaterPlatform::class);
    expect($driver)->toBeInstanceOf(StacksteadDriver::class);
    assert($driver instanceof StacksteadDriver);

    return $driver;
}

/**
 * The deploy token as the server sets it, in TEME_STACKSTEAD_TOKEN; null unsets it.
 */
function ssServerToken(?string $token): void
{
    putenv(StacksteadSettings::ENV.'='.($token ?? ''));
    $_ENV[StacksteadSettings::ENV] = $token ?? '';
    $_SERVER[StacksteadSettings::ENV] = $token ?? '';
}

/**
 * The deploy token as Settings › Updates keeps it, encrypted in the updates group; null removes it.
 */
function ssStoredToken(?string $token): void
{
    app(SettingsWriter::class)->write(new SettingsWrite(
        group: StacksteadSettings::GROUP,
        values: [],
        secrets: [StacksteadSettings::TOKEN => $token],
    ));
}

/**
 * Fails the test if a sentence the driver gives repeats the token or anything Stackstead or the transport wrote.
 */
function ssAssertClean(?string $sentence): void
{
    foreach ([FakeStacksteadService::TOKEN, 'refused for', 'build log', 'bad token', 'no route', 'no deployment', 'cURL'] as $planted) {
        expect((string) $sentence)->not->toContain($planted);
    }
}
