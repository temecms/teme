<?php

/**
 * How fresh a figures provider's numbers are: live, minutes old or hours old.
 *
 * @package Teme
 * @since   next
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\Contracts\Figures;

/**
 * Said with every answer so Home can tell the person how late the figures are.
 *
 * @since next
 */
enum FiguresFreshness: string
{
    /** @since next */
    case Live = 'live';

    /** @since next */
    case Minutes = 'minutes';

    /** @since next */
    case Hours = 'hours';
}
