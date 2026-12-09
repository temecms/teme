<?php

/**
 * How often a plugin's own rule set refused or watched one address.
 *
 * @package Teme
 * @since   1.22.0
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\Contracts\Security;

/**
 * How many requests from one address the plugin's own rule set refused, and
 * how many it only watched (GateRuleSet::$watchOnly), since a time.
 *
 * @since 1.22.0
 */
final readonly class GateCount
{
    /**
     * @param  string  $address  the IP address the requests came from
     * @param  int  $refused  requests refused
     * @param  int  $watched  requests a watch-only rule set matched
     *
     * @since 1.22.0
     */
    public function __construct(
        public string $address,
        public int $refused,
        public int $watched,
    ) {}
}
