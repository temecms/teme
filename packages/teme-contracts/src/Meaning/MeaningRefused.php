<?php

/**
 * Refused before anything was sent or written: a draft's ID, too many
 * candidates, or a text the plugin may not have turned into a vector.
 *
 * @package Teme
 * @since   1.19.0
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
 * @since 1.19.0
 */
final class MeaningRefused extends RuntimeException {}
