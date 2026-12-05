<?php

/**
 * Thrown by a tool that can't do what it was asked.
 *
 * @package Teme
 * @since   1.17.0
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
 * @since 1.17.0
 */
final class ToolRefused extends RuntimeException {}
