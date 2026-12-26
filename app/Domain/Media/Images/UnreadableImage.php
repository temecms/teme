<?php

/**
 * A picture whose file was read whole and can't be decoded: the picture's own
 * fault, unlike a full disk or a store that doesn't answer (issue 1503).
 *
 * @package Teme
 * @since   4.9.8
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Media\Images;

use RuntimeException;

final class UnreadableImage extends RuntimeException {}
