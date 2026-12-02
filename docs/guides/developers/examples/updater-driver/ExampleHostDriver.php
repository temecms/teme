<?php

/**
 * An example driver for a made-up host, "Example Host", that starts a release with one call and lists its deployments.
 *
 * @package TemeExamples
 * @since   1.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace TemeExamples\UpdaterDriver;

use DateTimeImmutable;
use Teme\Contracts\Settings\SecretReader;
use Teme\Contracts\Settings\Setting;
use Teme\Contracts\Updates\Deployment;
use Teme\Contracts\Updates\DeploymentState;
use Teme\Contracts\Updates\PlatformRefused;
use Teme\Contracts\Updates\PlatformUnreadable;
use Teme\Contracts\Updates\UpdaterPlatform;

final class ExampleHostDriver implements UpdaterPlatform
{
    public function __construct(private SecretReader $secrets, private ExampleHostApi $host) {}

    public function name(): string
    {
        return 'Example Host';
    }

    public function start(string $version, string $title, ?string $replacing = null): string
    {
        $token = $this->secrets->secret('updates', 'example_host_token');

        if ($token === null) {
            throw new PlatformRefused('Teme has no Example Host token. Paste one in Settings › Updates.');
        }

        return $this->host->deploy($token, "ghcr.io/temecms/teme:{$version}", $title);
    }

    public function deployment(?string $id = null): ?Deployment
    {
        $row = $this->host->deployment($id);

        if ($row === false) {
            throw new PlatformUnreadable('Example Host can’t be read just now.');
        }

        if ($row === null) {
            return null;
        }

        $state = match ($row['status']) {
            'queued' => DeploymentState::Queued,
            'running' => DeploymentState::Running,
            'needs-approval' => DeploymentState::Waiting,
            'ok' => DeploymentState::Succeeded,
            'cancelled' => DeploymentState::Cancelled,
            default => DeploymentState::Failed,
        };

        // Teme's own words for a failure: never what the host said, which may echo what it was sent.
        $reason = $state === DeploymentState::Failed ? 'Example Host stopped the deployment.' : null;

        return new Deployment($row['id'], $state, $reason, new DateTimeImmutable($row['started']), null);
    }

    public function check(): ?string
    {
        return $this->host->reachable() ? null : 'Teme can’t reach Example Host. Check the address in Settings › Updates.';
    }

    public function settings(): array
    {
        return [Setting::secret('example_host_token', 'Example Host token', 'Lets Teme update this site on Example Host.', '1.0.0')->env('EXAMPLE_HOST_TOKEN')];
    }
}
