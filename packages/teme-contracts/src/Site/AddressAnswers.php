<?php

/**
 * Asks what the site answers at its own addresses, for a plugin granted
 * content.read.
 *
 * @package Teme
 * @since   1.42.0
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\Contracts\Site;

use InvalidArgumentException;

/**
 * Asks what the site answers at its own addresses, for a plugin granted
 * content.read, such as one that looks for broken links. Answered inside
 * Teme as a visitor who isn't signed in would be: nothing is asked over the
 * network, drawn, or counted.
 *
 * @since 1.42.0
 */
interface AddressAnswers
{
    /**
     * What each address answers, by the address as given.
     *
     * @param  list<string>  $addresses  paths on this site, such as `/about/`, or its own addresses in full; at most 200
     *
     * @return array<string, AddressAnswer>
     *
     * @throws InvalidArgumentException for more than 200 addresses, or another site's
     *
     * @since 1.42.0
     */
    public function at(array $addresses): array;
}
