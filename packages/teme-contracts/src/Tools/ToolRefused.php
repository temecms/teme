<?php

/**
 * Thrown by a tool that can't do what it was asked.
 *
 * @package Teme
 * @since   next
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\Contracts\Tools;

use RuntimeException;

/**
 * Thrown by a tool's preview() or run() that can't do what it was asked.
 * Its message is one plain sentence, which reaches the caller as a 422
 * problem; everything the call wrote is undone.
 *
 * @since next
 */
final class ToolRefused extends RuntimeException {}
