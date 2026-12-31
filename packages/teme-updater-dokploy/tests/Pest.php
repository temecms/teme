<?php

/**
 * The Dokploy drivers' own test setup: the core test case, the fake Dokploy service, and the helpers their tests share.
 *
 * @package Teme
 * @since   1.13.0
 * @license MIT
 */

declare(strict_types=1);

use App\Domain\Settings\SettingsWrite;
use App\Domain\Settings\SettingsWriter;
use Teme\UpdaterDokploy\ComposeTemplate;
use Teme\UpdaterDokploy\DokployDriver;
use Teme\UpdaterDokploy\DokployService;
use Teme\UpdaterDokploy\DokploySettings;
use Tests\TestCase;

require_once __DIR__.'/Support/FakeDokployService.php';

pest()->extend(TestCase::class)->in(__DIR__);

/**
 * The Dokploy API key as Settings › Updates keeps it, encrypted in the updates group; null removes it.
 */
function dpKey(?string $key): void
{
    app(SettingsWriter::class)->write(new SettingsWrite(
        group: DokploySettings::GROUP,
        values: [],
        secrets: [DokploySettings::API_KEY => $key],
    ));
}

/**
 * The Dokploy driver over a service, as the updater's own tests build it.
 */
function dokployDriver(DokployService $service): DokployDriver
{
    return new DokployDriver($service, new ComposeTemplate);
}
