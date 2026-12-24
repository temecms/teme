<?php

/**
 * What a request or job has read of the plugins' manifest words, so a
 * language file is read once however many places ask for it (issue 421).
 * Scoped: a worker forgets it between requests and jobs.
 *
 * @package Teme
 * @since   3.3.3
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Plugins;

final class ManifestTexts
{
    /** @var array<string, ManifestText> by the plugin's folder */
    public array $kept = [];
}
