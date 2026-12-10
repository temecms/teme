<?php

/**
 * Whether a tool the assistant may call only reads the site, or proposes a
 * change for a person to approve. No tool changes anything itself.
 *
 * @package Teme
 * @since   1.24.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Ai\Agent;

enum ToolKind: string
{
    case Reads = 'reads';
    case Proposes = 'proposes';
}
