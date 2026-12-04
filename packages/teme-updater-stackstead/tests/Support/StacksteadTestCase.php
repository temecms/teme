<?php

/**
 * What every Stackstead driver test starts from.
 *
 * @package Teme
 * @since   next
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\UpdaterStackstead\Tests\Support;

use App\Domain\Settings\SettingsWrite;
use App\Domain\Settings\SettingsWriter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Teme\Contracts\Updates\UpdaterPlatform;
use Teme\UpdaterStackstead\StacksteadDriver;
use Teme\UpdaterStackstead\StacksteadSettings;
use Tests\TestCase;

require_once __DIR__.'/FakeStacksteadService.php';

/**
 * The driver chosen by `TEME_UPDATER_PLATFORM=stackstead`, Stackstead's deploy API answered in memory at its address,
 * and the deploy token set on the server.
 */
abstract class StacksteadTestCase extends TestCase
{
    use RefreshDatabase;

    protected FakeStacksteadService $stackstead;

    protected function setUp(): void
    {
        parent::setUp();

        config(['teme.updater.platform' => 'stackstead', 'teme.updater.stackstead.url' => FakeStacksteadService::URL]);
        $this->serverToken(FakeStacksteadService::TOKEN);
        $this->stackstead = new FakeStacksteadService;
    }

    protected function tearDown(): void
    {
        $this->serverToken(null);

        parent::tearDown();
    }

    /**
     * The driver the updater would build now.
     */
    protected function driver(): StacksteadDriver
    {
        $driver = app(UpdaterPlatform::class);
        $this->assertInstanceOf(StacksteadDriver::class, $driver);

        return $driver;
    }

    /**
     * The deploy token as the server sets it, in TEME_STACKSTEAD_TOKEN; null unsets it.
     */
    public function serverToken(?string $token): void
    {
        putenv(StacksteadSettings::ENV.'='.($token ?? ''));
        $_ENV[StacksteadSettings::ENV] = $token ?? '';
        $_SERVER[StacksteadSettings::ENV] = $token ?? '';
    }

    /**
     * The deploy token as Settings › Updates keeps it, encrypted in the updates group; null removes it.
     */
    protected function storedToken(?string $token): void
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
    protected function assertClean(?string $sentence): void
    {
        foreach ([FakeStacksteadService::TOKEN, 'refused for', 'build log', 'cURL', 'bad token'] as $planted) {
            $this->assertStringNotContainsString($planted, (string) $sentence);
        }
    }
}
