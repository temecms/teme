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

use Closure;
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

    /**
     * Whether the name is set and no installed driver has it.
     */
    public function unknown(): bool
    {
        $chosen = $this->chosen();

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
