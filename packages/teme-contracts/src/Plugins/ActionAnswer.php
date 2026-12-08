<?php

/**
 * What a plugin gives back when another plugin asks it to act: accepted, or
 * refused with a reason.
 *
 * @package Teme
 * @since   1.20.0
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\Contracts\Plugins;

/**
 * What a plugin gives back when another plugin asks it to act: accepted,
 * with a little data, or refused with a reason a person can read. Teme
 * also answers refused for the cases the receiver never sees: no such
 * action, a plugin that is off, a person who may not, a payload of the wrong
 * shape, or an answer that took longer than two seconds.
 *
 * @since 1.20.0
 */
final readonly class ActionAnswer
{
    /**
     * The most `data` may hold, as JSON, in bytes.
     *
     * @since 1.20.0
     */
    public const int MOST_DATA_BYTES = 4096;

    /**
     * @param  bool  $accepted  whether the receiver took the request
     * @param  string  $reason  why it was refused, in a sentence; empty when accepted
     * @param  array<string, mixed>  $data  plain values to hand back, at most 4 KB as JSON
     *
     * @since 1.20.0
     */
    public function __construct(
        public bool $accepted,
        public string $reason = '',
        public array $data = [],
    ) {}

    /**
     * @param  array<string, mixed>  $data
     *
     * @since 1.20.0
     */
    public static function accepted(array $data = []): self
    {
        return new self(true, '', $data);
    }

    /**
     * @since 1.20.0
     */
    public static function refused(string $reason): self
    {
        return new self(false, $reason);
    }
}
