<?php

/**
 * An outbound DELETE request, for a plugin that takes down what it put on
 * another service.
 *
 * @package Teme
 * @since   1.40.0
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\Contracts\Http;

/**
 * The optional outbound door a plugin with http is given beside OutboundHttp,
 * under its rules: the hosts agreed to, https alone, no redirect followed, and
 * the same limits of time and size.
 *
 * @since 1.40.0
 */
interface OutboundDelete
{
    /**
     * A DELETE request, with no body. An answer without one, such as 204, has
     * an empty body.
     *
     * @param  array<string, string>  $headers
     *
     * @throws HostRefused when the address may not be reached
     * @throws AnswerTooLarge when the answer passes 1 MB
     * @throws RequestFailed when the request gets no answer
     *
     * @since 1.40.0
     */
    public function delete(string $url, array $headers = [], int $timeoutSeconds = 5): HttpAnswer;
}
