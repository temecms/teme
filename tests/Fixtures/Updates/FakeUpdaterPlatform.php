<?php

declare(strict_types=1);

namespace Tests\Fixtures\Updates;

use DateTimeImmutable;
use RuntimeException;
use Teme\Contracts\Settings\Setting;
use Teme\Contracts\Updates\Deployment;
use Teme\Contracts\Updates\DeploymentState;
use Teme\Contracts\Updates\PlatformRefused;
use Teme\Contracts\Updates\PlatformUnreadable;
use Teme\Contracts\Updates\Start;
use Teme\Contracts\Updates\UpdaterPlatform;

/**
 * A host driver in memory for the updater's tests: it knows nothing of images or Compose files, only the interface.
 * Every start is kept in order, and the deployments are as the test says. It reads no part's health, guards
 * nothing and has no updater of its own; the three small classes beside it add one each.
 */
class FakeUpdaterPlatform implements UpdaterPlatform
{
    /** @var list<string> "start 0.1.0", "start 0.1.0 again, undo X", in order */
    public array $calls = [];

    /** @var list<Deployment> oldest first */
    public array $deployments = [];

    /** What the next start ends as; null lists nothing, as a queued or lost job would. */
    public ?DeploymentState $outcome = DeploymentState::Succeeded;

    /** What the driver tells the updater to keep before its first change on a first ask. */
    public ?string $keep = 'the file the deploy replaces';

    /** Refuses a first ask before it says it began, as a driver's own guard does. */
    public ?PlatformRefused $refuseBeforeBegan = null;

    /** Refuses a first ask after it said it began, having put its changes back, as a refused setting does. */
    public ?PlatformRefused $refuseAfterBegan = null;

    /** Refuses a first ask after the host was asked to deploy. */
    public bool $refuseDeploy = false;

    /** Whether a first ask says it began; false for a driver with nothing to keep that never calls it. */
    public bool $saysItBegan = true;

    /** The updater dies right after the driver says it began, before it changes anything. */
    public bool $dieAfterBegan = false;

    /** The updater dies right after the host was asked to deploy, before core records anything more. */
    public bool $dieAfterDeploy = false;

    /** @var array<int, PlatformUnreadable> a start, counting from 1, that fails as an unreadable host */
    public array $unreadableStarts = [];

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

    public function start(Start $start): void
    {
        $number = count($this->calls) + 1;

        if (isset($this->unreadableStarts[$number])) {
            $unreadable = $this->unreadableStarts[$number];
            unset($this->unreadableStarts[$number]);

            throw $unreadable;
        }

        if (! $start->again && $this->refuseBeforeBegan !== null) {
            throw $this->refuseBeforeBegan;
        }

        $this->calls[] = "start {$start->version}".($start->again ? ' again' : '').($start->undo === null ? '' : ", undo {$start->undo}");

        if (! $start->again && $this->saysItBegan) {
            $start->began($this->keep);

            if ($this->dieAfterBegan) {
                throw new RuntimeException('The updater died.');
            }

            if ($this->refuseAfterBegan !== null) {
                throw $this->refuseAfterBegan;
            }
        }

        if ($this->refuseDeploy && ! $start->again) {
            throw PlatformRefused::afterAsking('The host refused the deploy.');
        }

        if ($this->outcome !== null) {
            $id = 'h'.(count($this->deployments) + 1);
            $this->deployments[] = new Deployment($id, $this->outcome, null, new DateTimeImmutable, $this->outcome === DeploymentState::Running ? null : new DateTimeImmutable);
        }

        if ($this->dieAfterDeploy && ! $start->again) {
            throw new RuntimeException('The updater died.');
        }
    }

    public function deployment(): ?Deployment
    {
        if ($this->unreadable) {
            throw new PlatformUnreadable('The host can’t be read.');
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
