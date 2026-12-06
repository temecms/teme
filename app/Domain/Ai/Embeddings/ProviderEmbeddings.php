<?php

/**
 * Core's embeddings call for Meaning (issue 948): the site's own AI services
 * turn texts into vectors with exactly the model named, never its fallback.
 * Its spend counts against the site's monthly budget and is recorded for
 * nobody, so it never counts against a person; when the budget is reached,
 * or the service asks for fewer requests, the caller is told to pause.
 *
 * @package Teme
 * @since   1.19.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Ai\Embeddings;

use App\Domain\Ai\AiAvailability;
use App\Domain\Ai\AiFailure;
use App\Domain\Ai\AiFailureType;
use App\Domain\Ai\ModelRef;
use App\Domain\Ai\Queries\AiSpend;
use App\Domain\Meaning\EmbeddedTexts;
use App\Domain\Meaning\EmbeddingsPaused;
use App\Domain\Meaning\EmbedsTexts;
use InvalidArgumentException;
use LogicException;

final readonly class ProviderEmbeddings implements EmbedsTexts
{
    /** What core's own embeddings are recorded as in AI activity. */
    public const string TASK = 'meaning';

    public function __construct(
        private EmbeddingCall $call,
        private AiAvailability $availability,
        private AiSpend $spend,
    ) {}

    public function models(): array
    {
        return $this->call->models();
    }

    /**
     * @throws AiFailure when AI is off, the model isn't offered, or the service fails
     * @throws InvalidArgumentException for texts outside the bounds
     * @throws LogicException inside a database transaction
     */
    public function embed(array $texts, string $model): EmbeddedTexts
    {
        // A rollback would take the record and the spend with it while the service still bills.
        if (EmbeddingCall::inTransaction()) {
            throw new LogicException('Embeddings are asked for only outside a database transaction.');
        }

        self::check($texts);

        $ref = ModelRef::parse($model);
        $chosen = $ref === null || ! $this->availability->enabled() ? null : $this->call->model($ref);

        if ($chosen === null) {
            throw AiFailure::unavailable();                           // nothing sent, nothing recorded
        }

        if ($this->spend->budgetReached()) {
            throw new EmbeddingsPaused('budget');                     // nothing sent, nothing recorded
        }

        try {
            return $this->call->embed($texts, $chosen, self::TASK);
        } catch (AiFailure $failure) {
            if ($failure->type === AiFailureType::RateLimited) {
                throw new EmbeddingsPaused('rate-limited', $failure->retryAfterSeconds);
            }

            throw $failure;
        }
    }

    /**
     * @param  array<array-key, mixed>  $texts
     *
     * @throws InvalidArgumentException
     */
    private static function check(array $texts): void
    {
        if ($texts === [] || count($texts) > self::MOST_TEXTS || ! array_is_list($texts)) {
            throw new InvalidArgumentException('An embeddings request holds 1 to 100 texts.');
        }

        foreach ($texts as $text) {
            if (! is_string($text) || trim($text) === '') {
                throw new InvalidArgumentException('An embeddings request holds texts, none of them empty.');
            }
        }
    }
}
