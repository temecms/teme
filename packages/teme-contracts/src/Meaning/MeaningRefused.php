<?php

/**
 * Refused before anything was sent or written: a draft's ID, too many
 * candidates, or a text the plugin may not have turned into a vector.
 *
 * @package Teme
 * @since   next
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\Contracts\Meaning;

use RuntimeException;

/**
 * Refused before anything was sent or written: a draft's ID, too many
 * candidates, or a text the plugin may not have turned into a vector. Its
 * message is one plain sentence in core's words, never the AI service's.
 *
 * @since next
 */
final class MeaningRefused extends RuntimeException {}
