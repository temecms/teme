<?php

/**
 * How a host's deployment stands.
 *
 * @package Teme
 * @since   1.10.0
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\Contracts\Updates;

/**
 * How a host's deployment stands. Waiting is a deployment that needs a person to choose something in the host's
 * own dashboard before it goes on.
 *
 * @since 1.10.0
 */
enum DeploymentState
{
    /** @since 1.10.0 */
    case Queued;

    /** @since 1.10.0 */
    case Running;

    /** @since 1.10.0 */
    case Waiting;

    /** @since 1.10.0 */
    case Succeeded;

    /** @since 1.10.0 */
    case Failed;

    /** @since 1.10.0 */
    case Cancelled;
}
