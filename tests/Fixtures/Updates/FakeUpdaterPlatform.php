<?php

declare(strict_types=1);

namespace Tests\Fixtures\Updates;

use DateTimeImmutable;
use Teme\Contracts\Settings\Setting;
use Teme\Contracts\Updates\Deployment;
use Teme\Contracts\Updates\DeploymentState;
use Teme\Contracts\Updates\PlatformRefused;
use Teme\Contracts\Updates\PlatformUnreadable;
use Teme\Contracts\Updates\UpdaterPlatform;

/**
 * A host driver in memory for the updater's tests: it knows nothing of images or Compose files, only the interface.
 * Every start and every question is kept in order, and the deployments are as the test says. It reads no part's
 * health; FakeUpdaterPlatformWithHealth does.
 */
class FakeUpdaterPlatform implements UpdaterPlatform
{
    /** @var list<string> "start 0.1.0 (replacing h1)", in order */
    public array $calls = [];

    /** @var list<Deployment> oldest first */
    public array $deployments = [];

    /** What the next start ends as; null lists nothing, as a queued or lost job would. */
    public ?DeploymentState $outcome = DeploymentState::Succeeded;

    /** Refuses every start. */
    public ?PlatformRefused $refuseStart = null;

    /** Can't be read: every question of a deployment says so. */
    public bool $unreadable = false;

    /** What check() answers. */
    public ?string $checkSentence = null;

    /** @var list<Setting> */
    public array $declared = [];

    public function name(): string
    {
        return 'Fake host';
    }

    public function start(string $version, string $title, ?string $replacing = null): string
    {
        if ($this->refuseStart !== null) {
            throw $this->refuseStart;
        }

        $id = 'h'.(count($this->calls) + 1);
        $this->calls[] = "start {$version}".($replacing === null ? '' : " (replacing {$replacing})");

        if ($this->outcome !== null) {
            $this->deployments[$id] = new Deployment($id, $this->outcome, null, new DateTimeImmutable, $this->outcome === DeploymentState::Running ? null : new DateTimeImmutable);
        }

        return $id;
    }

    public function deployment(?string $id = null): ?Deployment
    {
        if ($this->unreadable) {
            throw new PlatformUnreadable('The host can’t be read.');
        }

        if ($id !== null) {
            return $this->deployments[$id] ?? null;
        }

        return $this->deployments === [] ? null : $this->deployments[array_key_last($this->deployments)];
    }

    public function check(): ?string
    {
        return $this->checkSentence;
    }

    public function settings(): array
    {
        return $this->declared;
    }
}
