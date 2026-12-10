<?php

/**
 * Refused before sending (reason as AiStanding's, or no-person, no-permission,
 * in-transaction, no-task, task-waiting, too-many-tokens, no-schema, too-long, no-search; for a run with tools, since 1.24.0, also no-tools, needs-tools, tools-off, no-tools-model and not-queued), or failed
 * after (unavailable, rate-limited, invalid-output, timeout, refused, search-off).
 *
 * @package Teme
 * @since   1.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\Contracts\Ai;

use RuntimeException;

/**
 * Refused before sending (reason as AiStanding's, or no-person, no-permission,
 * in-transaction, no-task, task-waiting, too-many-tokens, no-schema, too-long, no-search; for a run with tools, since 1.24.0, also no-tools, needs-tools, tools-off, no-tools-model and not-queued), or failed
 * after (unavailable, rate-limited, invalid-output, timeout, refused, search-off). Its
 * message is one plain sentence, never the AI service's own words.
 *
 * @since 1.0.0
 */
final class AiRefused extends RuntimeException
{
    /**
     * @since 1.0.0
     */
    public function __construct(public readonly string $reason, string $sentence)
    {
        parent::__construct($sentence);
    }
}
