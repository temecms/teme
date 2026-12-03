<?php

/**
 * The host drivers installed in this image, by name, and the one this site's updater uses.
 *
 * @package Teme
 * @since   next
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Updates\Updater;

use App\Domain\Deployment\Health\Heartbeats;
use Closure;
use Teme\Contracts\Settings\Setting;
use Teme\Contracts\Updates\UpdaterPlatform;
use Teme\Contracts\Updates\UpdaterPlatformRegistrar;

/**
 * Keeps the drivers a package registered, each built only when its name is chosen. The name is
 * `TEME_UPDATER_PLATFORM`'s; when it names nothing, a driver that registered an automatic rule is chosen if its
 * rule says so. Drivers are packages in the image, never extensions: the updater runs in safe mode, with no
 * plugin loaded.
 */
final class UpdaterPlatforms implements UpdaterPlatformRegistrar
{
    /** @var array<string, Closure(): UpdaterPlatform> */
    private array $drivers = [];

    /** @var array<string, Closure(): bool> */
    private array $automatic = [];

    /** The updater's reported driver name, read once; false until read. */
    private string|false|null $reported = false;

    public function register(string $name, Closure $make, ?Closure $automatic = null): void
    {
        $this->drivers[$name] = $make;

        if ($automatic !== null) {
            $this->automatic[$name] = $automatic;
        }
    }

    /**
     * The names of the drivers installed.
     *
     * @return list<string>
     */
    public function names(): array
    {
        $names = array_keys($this->drivers);
        sort($names);

        return $names;
    }

    /**
     * The name `TEME_UPDATER_PLATFORM` gives, or else the one a driver's automatic rule picks; null when neither.
     * A name no installed driver has is returned as it is set.
     */
    public function chosen(): ?string
    {
        $named = config('teme.updater.platform');

        if (is_string($named) && $named !== '') {
            return $named;
        }

        foreach ($this->automatic as $name => $applies) {
            if ($applies()) {
                return $name;
            }
        }

        return null;
    }

    private function reported(): ?string
    {
        if ($this->reported === false) {
            $this->reported = app(Heartbeats::class)->reportedPlatform();
        }

        return $this->reported;
    }

    /**
     * The name Settings › Updates goes by: this container's own choice, else the driver the updater reported. The web
     * container of a Compose site chooses nothing, since only the `updater` service has TEME_UPDATER_PLATFORM.
     */
    public function shown(): ?string
    {
        return $this->chosen() ?? $this->reported();
    }

    /**
     * Records the driver this container runs beside the updater's heartbeat, for the containers that choose nothing.
     */
    public function report(): void
    {
        app(Heartbeats::class)->reportPlatform($this->chosen());
        $this->reported = false;
    }

    /**
     * Forgets the name read from the updater's report, so the next read asks again.
     */
    public function forgetReported(): void
    {
        $this->reported = false;
    }

    /**
     * The settings Settings › Updates declares: the shown driver's, and none for a name no driver has. When no
     * container has chosen one and no updater has reported, the settings of every installed driver, so nothing a
     * site had goes missing.
     *
     * @return list<Setting>
     */
    public function declared(): array
    {
        $shown = $this->shown();

        if ($shown !== null) {
            return isset($this->drivers[$shown]) ? ($this->drivers[$shown])()->settings() : [];
        }

        $settings = [];

        foreach ($this->names() as $name) {
            foreach (($this->drivers[$name])()->settings() as $setting) {
                $settings[$setting->key] ??= $setting;
            }
        }

        return array_values($settings);
    }

    /**
     * What the shown choice and the installed names add up to, so the settings group is built again when either changes.
     */
    public function stamp(): string
    {
        return ($this->shown() ?? '').'|'.implode(',', $this->names());
    }

    /**
     * Whether the name is set and no installed driver has it.
     */
    public function unknown(): bool
    {
        $chosen = $this->shown();

        return $chosen !== null && ! array_key_exists($chosen, $this->drivers);
    }

    /**
     * The driver the chosen name picks, or NoPlatform when none is chosen or none has that name.
     */
    public function platform(): UpdaterPlatform
    {
        $chosen = $this->chosen();

        return $chosen !== null && isset($this->drivers[$chosen]) ? ($this->drivers[$chosen])() : new NoPlatform;
    }
}
