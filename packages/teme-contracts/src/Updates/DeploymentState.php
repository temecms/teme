<?php

/**
 * How a host's deployment stands.
 *
 * @package Teme
 * @since   next
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\Contracts\Updates;

/**
 * How a host's deployment stands. Waiting is a deployment that needs a person to choose something in the host's
 * own dashboard before it goes on.
 *
 * @since next
 */
enum DeploymentState
{
    /** @since next */
    case Queued;

    /** @since next */
    case Running;

    /** @since next */
    case Waiting;

    /** @since next */
    case Succeeded;

    /** @since next */
    case Failed;

    /** @since next */
    case Cancelled;
}
