<?php

/**
 * How a part's container stands on the host.
 *
 * @package Teme
 * @since   next
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\Contracts\Updates;

/**
 * How a part's container stands on the host: healthy, still starting, unhealthy, or not there.
 *
 * @since next
 */
enum PartHealth
{
    /** @since next */
    case Healthy;

    /** @since next */
    case Starting;

    /** @since next */
    case Unhealthy;

    /** @since next */
    case Missing;
}
