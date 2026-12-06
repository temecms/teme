<?php

/**
 * Thrown by an embeddings request that should be tried again later rather
 * than counted as a failure: the provider asked for fewer requests, or the
 * site's monthly AI budget is reached.
 *
 * @package Teme
 * @since   1.19.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Meaning;

use RuntimeException;

final class EmbeddingsPaused extends RuntimeException
{
    /**
     * @param  string  $reason  rate-limited or budget
     * @param  int|null  $retryAfterSeconds  how long the provider asked to wait, when it said
     */
    public function __construct(public readonly string $reason, public readonly ?int $retryAfterSeconds = null)
    {
        parent::__construct($reason === 'budget' ? 'The site’s monthly AI budget is reached.' : 'The AI service asked for fewer requests.');
    }
}
