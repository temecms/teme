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

final class MediaSourceFailed extends RuntimeException {}
