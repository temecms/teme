<?php

/**
 * A media source that could not answer: the sentence says why, in words the
 * person using the picker can read.
 *
 * @package Teme
 * @since   1.20.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Media\Sources;

use RuntimeException;
use Throwable;

final class MediaSourceFailed extends RuntimeException
{
    /**
     * @param  bool  $inSettings  the plugin's settings put it right
     */
    public function __construct(string $message = '', ?Throwable $previous = null, public readonly bool $inSettings = false)
    {
        parent::__construct($message, previous: $previous);
    }
}
