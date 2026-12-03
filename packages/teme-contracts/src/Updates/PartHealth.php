<?php

/**
 * How a part's container stands on the host.
 *
 * @package Teme
 * @since   1.10.0
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\Contracts\Updates;

/**
 * How a part's container stands on the host: healthy, still starting, unhealthy, or not there.
 *
 * @since 1.10.0
 */
enum PartHealth
{
    /** @since 1.10.0 */
    case Healthy;

    /** @since 1.10.0 */
    case Starting;

    /** @since 1.10.0 */
    case Unhealthy;

    /** @since 1.10.0 */
    case Missing;
}
