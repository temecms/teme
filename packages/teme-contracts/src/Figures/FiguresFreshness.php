<?php

/**
 * How fresh a figures provider's numbers are: live, minutes old or hours old.
 *
 * @package Teme
 * @since   1.23.0
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\Contracts\Figures;

/**
 * Said with every answer so Home can tell the person how late the figures are.
 *
 * @since 1.23.0
 */
enum FiguresFreshness: string
{
    /** @since 1.23.0 */
    case Live = 'live';

    /** @since 1.23.0 */
    case Minutes = 'minutes';

    /** @since 1.23.0 */
    case Hours = 'hours';
}
