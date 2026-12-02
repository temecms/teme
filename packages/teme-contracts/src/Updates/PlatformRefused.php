<?php

/**
 * The host, or the driver's own guard in front of it, refused a step of an update.
 *
 * @package Teme
 * @since   next
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\Contracts\Updates;

use RuntimeException;

/**
 * The host, or the driver's own guard in front of it, refused a step of an update. The message is a sentence
 * people read, in Teme's own words, never the host's text and never a token.
 *
 * @since next
 */
final class PlatformRefused extends RuntimeException {}
