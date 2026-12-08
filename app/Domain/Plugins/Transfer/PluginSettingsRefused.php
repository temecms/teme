<?php

/**
 * A settings file Teme won't read for a plugin, with the sentence to show.
 *
 * @package Teme
 * @since   next
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Plugins\Transfer;

use RuntimeException;

final class PluginSettingsRefused extends RuntimeException {}
