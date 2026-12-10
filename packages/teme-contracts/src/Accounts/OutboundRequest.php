<?php

/**
 * A request a plugin asks Teme to send as a connected account, by path on the account's service.
 *
 * @package Teme
 * @since   1.23.0
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\Contracts\Accounts;

use InvalidArgumentException;

/**
 * A request to the account's own service. It names a path, never a host or
 * a key: Teme builds the address from the account and signs the request.
 *
 * @since 1.23.0
 */
final readonly class OutboundRequest
{
    /** The methods a request may use. @since 1.23.0 */
    public const array METHODS = ['GET', 'POST'];

    /**
     * @param  string  $method  GET or POST
     * @param  string  $path  starts with a slash, such as /api/v1/statuses; Teme adds the account's host
     * @param  array<string, string>  $headers  never Authorization or Host, which Teme sets
     * @param  string|null  $body  the exact body of a POST
     * @param  string  $contentType  the body's type
     *
     * @throws InvalidArgumentException for another method, a path that doesn't start with a single slash, or a header Teme sets
     *
     * @since 1.23.0
     */
    public function __construct(
        public string $method,
        public string $path,
        public array $headers = [],
        public ?string $body = null,
        public string $contentType = 'application/json',
    ) {
        if (! in_array($method, self::METHODS, true)) {
            throw new InvalidArgumentException('A request is GET or POST.');
        }

        if (! str_starts_with($path, '/') || str_starts_with($path, '//') || preg_match('~[\s\\\\]|://~', $path) === 1) {
            throw new InvalidArgumentException('A path starts with one slash and names no host.');
        }

        foreach (array_keys($headers) as $name) {
            if (in_array(strtolower((string) $name), ['authorization', 'host', 'cookie'], true)) {
                throw new InvalidArgumentException('Teme sets the '.$name.' header itself.');
            }
        }
    }

    /**
     * A GET request.
     *
     * @param  array<string, string>  $headers
     *
     * @since 1.23.0
     */
    public static function get(string $path, array $headers = []): self
    {
        return new self('GET', $path, $headers);
    }

    /**
     * A POST request with a JSON body.
     *
     * @param  array<string, mixed>  $json
     * @param  array<string, string>  $headers
     *
     * @since 1.23.0
     */
    public static function postJson(string $path, array $json, array $headers = []): self
    {
        return new self('POST', $path, $headers, json_encode($json, JSON_THROW_ON_ERROR), 'application/json');
    }

    /**
     * A POST request with a form body.
     *
     * @param  array<string, string>  $fields
     * @param  array<string, string>  $headers
     *
     * @since 1.23.0
     */
    public static function postForm(string $path, array $fields, array $headers = []): self
    {
        return new self('POST', $path, $headers, http_build_query($fields), 'application/x-www-form-urlencoded');
    }
}
