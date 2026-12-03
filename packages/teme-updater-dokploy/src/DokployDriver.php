<?php

/**
 * The updater's driver for Dokploy: moves Teme's service by an image setting, perhaps a Compose file, and one deploy.
 *
 * @package Teme
 * @since   1.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\UpdaterDokploy;

use DateTimeImmutable;
use Teme\Contracts\Settings\Setting;
use Teme\Contracts\Updates\Deployment;
use Teme\Contracts\Updates\DeploymentState;
use Teme\Contracts\Updates\GuardsUpdate;
use Teme\Contracts\Updates\HasPartHealth;
use Teme\Contracts\Updates\HasUpdaterOfItsOwn;
use Teme\Contracts\Updates\PlatformRefused;
use Teme\Contracts\Updates\PlatformUnreadable;
use Teme\Contracts\Updates\Start;
use Teme\Contracts\Updates\UpdaterPlatform;

/**
 * The updater's driver for Dokploy, over one DokployService: a Compose service or one Application. A release is
 * started by setting the image, replacing the Compose file when the template released a newer one, and deploying.
 * Dokploy lists a deployment only later, so core counts the newest one that isn't the one it saw before it asked;
 * the Compose file replaced is handed to core before the first change, for a switch back to put in place again.
 * Dokploy's own text is never read into a sentence.
 *
 * @since 1.0.0
 */
final class DokployDriver implements GuardsUpdate, HasPartHealth, HasUpdaterOfItsOwn, UpdaterPlatform
{
    public function __construct(
        private readonly DokployService $service,
        private readonly ComposeTemplate $template,
    ) {}

    public function name(): string
    {
        return $this->service->name();
    }

    /**
     * @return list<Setting>
     */
    public function settings(): array
    {
        return DokploySettings::declared();
    }

    public function start(Start $start): void
    {
        $keep = null;
        $put = null;

        if (! $start->again) {
            // Decided before anything is changed: a refusal here leaves the service as it was, and records nothing.
            $change = $this->composeChange();
            $keep = $change['old'] ?? null;
            $put = $change['new'] ?? null;
            // The file the deploy replaces is kept before the first change, for a switch back to put in place again.
            $start->began($keep);
        } else {
            // A switch back puts the file the first ask replaced back in place, in the same deploy; asking again
            // for the same release changes only the image.
            $put = $start->undo;
        }

        try {
            $this->service->setImage(ImageSetting::Site, ImageName::for($start->version));

            if ($put !== null) {
                $this->service->setCompose($put);
            }
        } catch (PlatformRefused $refused) {
            if (! $start->again) {
                // Nothing was deployed, so the containers are the old ones: the settings go back.
                $this->putBack($start->running, $keep);
            }

            throw $refused;
        }

        try {
            $this->service->deploy($start->title);
        } catch (PlatformRefused $refused) {
            // The deploy may have been queued: the site is switched back.
            throw PlatformRefused::afterAsking($refused->getMessage());
        }
    }

    public function deployment(): ?Deployment
    {
        $newest = $this->newest();

        if ($newest === null) {
            return null;
        }

        return new Deployment(
            $newest->id,
            match ($newest->state) {
                PlatformDeployment::RUNNING => DeploymentState::Running,
                PlatformDeployment::DONE => DeploymentState::Succeeded,
                PlatformDeployment::ERROR => DeploymentState::Failed,
                default => DeploymentState::Cancelled,
            },
            null,
            DateTimeImmutable::createFromInterface($newest->createdAt),
            $newest->finishedAt === null ? null : DateTimeImmutable::createFromInterface($newest->finishedAt),
        );
    }

    public function check(): ?string
    {
        try {
            $this->service->image(ImageSetting::Site);

            return null;
        } catch (PlatformRefused $refused) {
            // Teme's own words: the services build every refusal themselves, never from Dokploy's answer. Settings ›
            // Updates translates it where it shows it, for each viewer, so a missing key points to the field below.
            return $refused->getMessage();
        }
    }

    public function health(): array
    {
        try {
            return $this->service->health();
        } catch (PlatformRefused $refused) {
            throw PlatformUnreadable::from($refused);
        }
    }

    public function hasUpdaterOfItsOwn(): bool
    {
        return $this->service->hasUpdaterOfItsOwn();
    }

    public function startUpdater(string $version, string $title): void
    {
        $this->service->setImage(ImageSetting::Updater, ImageName::for($version));
        $this->service->deploy($title);
    }

    public function refusal(string $from, string $to): ?string
    {
        // Built from the versions each time they are needed; nothing stores an image.
        $old = ImageName::for($from);
        ImageName::for($to);

        foreach (ImageSetting::cases() as $setting) {
            // Compared, never echoed: Dokploy's answer is not Teme's to repeat.
            if ($this->service->image($setting) !== $old) {
                return "{$setting->value} isn’t set to Teme {$from}’s image on the platform, so nothing was changed. Set it to {$from}’s image first.";
            }
        }

        return null;
    }

    public function staleUpdater(string $from, string $running): ?string
    {
        try {
            if ($this->service->image(ImageSetting::Site) === ImageName::for($from)) {
                return "The updater runs Teme {$running}, but the site runs {$from}. Set TEME_UPDATER_IMAGE to Teme {$from}’s image on the platform and deploy, then request the update again.";
            }
        } catch (PlatformRefused) {
            // Dokploy can't say: the plain sentence is the one to give.
        }

        return null;
    }

    /**
     * The service's newest deployment as Dokploy lists it, or null; a refused read is PlatformUnreadable.
     *
     * @throws PlatformUnreadable
     */
    private function newest(): ?PlatformDeployment
    {
        try {
            return $this->service->latestDeployment();
        } catch (PlatformRefused $refused) {
            throw PlatformUnreadable::from($refused);
        }
    }

    /**
     * The compose file the deploy brings, with the one it replaces, or null when the service keeps its own: Dokploy
     * takes the file from Git, or the file is the template's current one already. The service's file is replaced
     * only when the template's list names it as released, and only by the template's current file.
     *
     * @return array{old: string, new: string}|null
     *
     * @throws PlatformRefused
     */
    private function composeChange(): ?array
    {
        $current = $this->service->compose();

        if ($current->fromGit) {
            return null;
        }

        $hashes = $this->template->hashes();
        $hash = ComposeHash::of($current->text);

        if ($hash === $hashes['current']) {
            return null;
        }

        if (! in_array($hash, $hashes['released'], true)) {
            throw new PlatformRefused("This site’s compose file was edited on the server, so it can’t be updated automatically. Paste the new template from {$this->template->composeAddress()}, then update.");
        }

        return ['old' => $current->text, 'new' => $this->template->current($hashes['current'])];
    }

    /**
     * Sets the old release's image, and the compose file the first ask replaced, back on Dokploy; deploys nothing.
     */
    private function putBack(string $running, ?string $compose): void
    {
        try {
            $this->service->setImage(ImageSetting::Site, ImageName::for($running));

            if ($compose !== null) {
                $this->service->setCompose($compose);
            }
        } catch (PlatformRefused) {
            // Dokploy is what failed: the reason already given is the one to show.
        }
    }
}
