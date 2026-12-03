<?php

/**
 * Teme's own sentences for the Dokploy drivers' refusals.
 *
 * @package Teme
 * @since   1.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\UpdaterDokploy;

use Teme\Contracts\Updates\PlatformRefused;

final class Sentences
{
    /** The sentence when Teme holds no Dokploy API key. */
    public const string NO_KEY = 'Teme has no Dokploy API key. Paste one in Settings › Updates.';

    /** The refusal when Teme holds no Dokploy API key. */
    public static function noKey(): PlatformRefused
    {
        return new PlatformRefused(self::NO_KEY);
    }
}
