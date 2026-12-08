<?php

/**
 * The installed version of a plugin, from its manifest.
 *
 * @package Teme
 * @since   1.20.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Plugins\Transfer;

use App\Domain\Plugins\PluginRegistry;

final readonly class PluginVersions
{
    public function __construct(private PluginRegistry $registry) {}

    /**
     * The manifest's version of the plugin with this code, or "0.0.0" when none is found.
     */
    public function of(string $code): string
    {
        foreach ($this->registry->all() as $found) {
            if ($found->code === $code && $found->manifest !== null) {
                return $found->manifest->version();
            }
        }

        return '0.0.0';
    }

    /**
     * The manifest's contributions of the plugin with this code, empty when none is found.
     *
     * @return array<string, mixed>
     */
    public function contributes(string $code): array
    {
        foreach ($this->registry->all() as $found) {
            if ($found->code === $code && $found->manifest !== null) {
                return $found->manifest->contributes();
            }
        }

        return [];
    }
}
