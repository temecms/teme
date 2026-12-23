<?php

/**
 * The outbound door’s several requests at once.
 *
 * @package Teme
 * @since   next
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\Contracts\Http;

/**
 * Sends a few independent GET requests at the same time, so the wait is
 * about that of the slowest, not of all of them. A plugin granted `http`
 * may ask for it. Every rule of the outbound door holds for each request:
 * its host, its addresses, its size and its time.
 *
 * @since next
 */
interface OutboundTogether
{
    /**
     * Sends each request and gives each its own answer, or what stopped it,
     * under the same key: one that fails never stops another.
     *
     * @param  array<array-key, string>  $urls  one to eight https addresses
     * @param  array<array-key, array<string, string>>  $headers  headers for an address, under its key
     *
     * @return array<array-key, HttpAnswer|HostRefused|AnswerTooLarge|RequestFailed>
     *
     * @since next
     */
    public function getTogether(array $urls, array $headers = [], int $timeoutSeconds = 5): array;
}
