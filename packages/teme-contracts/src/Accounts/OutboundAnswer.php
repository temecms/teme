<?php

/**
 * What an account's service answered to a request sent as that account.
 *
 * @package Teme
 * @since   next
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\Contracts\Accounts;

use JsonException;

/**
 * The status, body and headers the service answered with.
 *
 * @since next
 */
final readonly class OutboundAnswer
{
    /**
     * @param  array<string, list<string>>  $headers
     *
     * @since next
     */
    public function __construct(
        public int $status,
        public string $body,
        public array $headers = [],
    ) {}

    /**
     * The body decoded as JSON.
     *
     * @throws JsonException when the body is not JSON
     *
     * @since next
     */
    public function json(): mixed
    {
        return json_decode($this->body, true, 512, JSON_THROW_ON_ERROR);
    }
}
