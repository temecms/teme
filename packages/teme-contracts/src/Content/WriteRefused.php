<?php

/**
 * Thrown when a plugin's content or media write is refused.
 *
 * @package Teme
 * @since   1.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\Contracts\Content;

use RuntimeException;
use Throwable;

/**
 * Thrown when a plugin's content or media write is refused. Its message is
 * one plain sentence; nothing was written. A refusal that is about one value
 * names its key, and says why in $reason.
 *
 * @since 1.0.0
 */
final class WriteRefused extends RuntimeException
{
    /**
     * @param  string|null  $key  the setting or field the refusal is about, when it is about one
     * @param  string  $reason  why, in a sentence, when the message alone doesn't say
     *
     * @since 1.20.0
     */
    public function __construct(
        string $message = '',
        int $code = 0,
        ?Throwable $previous = null,
        public ?string $key = null,
        public string $reason = '',
    ) {
        parent::__construct($message, $code, $previous);
    }
}
