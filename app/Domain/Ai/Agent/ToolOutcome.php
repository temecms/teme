<?php

/**
 * What one tool call came to: the text the model is given back, and the
 * figures recorded about it (never its arguments or what it returned). A
 * refusal is an outcome with a short sentence for the model, never an
 * exception.
 *
 * @package Teme
 * @since   1.24.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Ai\Agent;

use InvalidArgumentException;

final readonly class ToolOutcome
{
    /** The refusal codes a call may record. */
    public const array REFUSALS = ['not-allowed', 'not-found', 'limit', 'invalid'];

    /**
     * @param  string  $text  what the model is told
     * @param  string  $outcome  answered, refused or proposed
     * @param  string|null  $itemId  the item it looked at or proposed for
     * @param  int|null  $count  rows found or terms listed
     * @param  string|null  $refusal  a code in REFUSALS, only for a refused call
     * @param  string|null  $proposalId  the proposal it stored, only for a proposed call
     */
    public function __construct(
        public string $text,
        public string $outcome = 'answered',
        public ?string $itemId = null,
        public ?int $count = null,
        public ?string $refusal = null,
        public ?string $proposalId = null,
    ) {
        if (! in_array($outcome, ['answered', 'refused', 'proposed'], true)
            || ($outcome === 'refused') !== ($refusal !== null)
            || ($refusal !== null && ! in_array($refusal, self::REFUSALS, true))
            || ($outcome === 'proposed') !== ($proposalId !== null)) {
            throw new InvalidArgumentException('A tool outcome is answered, refused with a code, or proposed with a proposal.');
        }
    }

    /**
     * An answer the model reads.
     */
    public static function answered(string $text, ?string $itemId = null, ?int $count = null): self
    {
        return new self($text, 'answered', $itemId, $count);
    }

    /**
     * A refusal, with the sentence the model is given.
     */
    public static function refused(string $refusal, string $sentence, ?string $itemId = null): self
    {
        return new self($sentence, 'refused', $itemId, null, $refusal);
    }

    /**
     * A proposal stored for the person.
     */
    public static function proposed(string $text, string $proposalId, ?string $itemId = null): self
    {
        return new self($text, 'proposed', $itemId, null, null, $proposalId);
    }
}
