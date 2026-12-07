<?php

/**
 * What a declared public route's handler answers: status, type, body, and
 * extra headers from Teme's allow-list.
 *
 * @package Teme
 * @since   1.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\Contracts\Routes;

/**
 * What a declared public route's handler answers: status, type, body, and
 * extra headers from Teme's allow-lists; since 1.11.0, also cookies under the
 * plugin's own name and a pass through its gate rules. Cache-Control is
 * always Teme's.
 *
 * @since 1.0.0
 */
final readonly class PublicResponse
{
    /** Headers a handler may set; anything else is dropped. @since 1.0.0 */
    public const array HEADER_ALLOW_LIST = ['content-language', 'link', 'location', 'x-robots-tag'];

    /** More headers a handler may set, besides HEADER_ALLOW_LIST. @since 1.11.0 */
    public const array MORE_HEADERS = ['content-disposition', 'etag', 'last-modified', 'retry-after', 'www-authenticate'];

    /** The longest pass a route may grant, and the longest cookie it may set: 30 days. @since 1.11.0 */
    public const int LONGEST_SECONDS = 2_592_000;

    /**
     * @param  array<string, string>  $headers
     * @param  list<PublicCookie>  $cookies  cookies under the plugin's own name (@since 1.11.0)
     * @param  int|null  $passSeconds  the pass this answer grants, in seconds (@since 1.11.0)
     *
     * @since 1.0.0
     */
    public function __construct(
        public int $status,
        public string $contentType,
        public string $body,
        public array $headers = [],
        public array $cookies = [],
        public ?int $passSeconds = null,
    ) {}

    /**
     * This answer, also granting the visitor a pass for $seconds, at most 30
     * days: a security plugin whose rule set lets a pass through answers its
     * declared pass route with it once the visitor has proved themselves.
     * Teme sets and checks the pass itself; from any other route it is
     * dropped.
     *
     * @since 1.11.0
     */
    public function grantPass(int $seconds): self
    {
        return new self($this->status, $this->contentType, $this->body, $this->headers, $this->cookies, max(1, min(self::LONGEST_SECONDS, $seconds)));
    }

    /**
     * This answer, also setting $cookie. One whose name doesn't start with the
     * plugin's code and an underscore is dropped.
     *
     * @since 1.11.0
     */
    public function withCookie(PublicCookie $cookie): self
    {
        return new self($this->status, $this->contentType, $this->body, $this->headers, [...$this->cookies, $cookie], $this->passSeconds);
    }
}
