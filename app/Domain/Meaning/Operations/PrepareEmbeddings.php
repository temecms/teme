<?php

/**
 * Makes the tables search by meaning keeps, when pgvector has been installed
 * since the migrations ran (issue 948), and queues any space's missing index.
 * Safe to run again: where the tables exist, or the extension doesn't, it
 * changes nothing. php artisan teme:embeddings:prepare runs it.
 *
 * @package Teme
 * @since   1.19.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Meaning\Operations;

use App\Domain\Ai\AiSettings;
use App\Domain\Meaning\EmbeddingStore;
use App\Domain\Meaning\Operations\Input\PrepareEmbeddingsInput;
use App\Domain\Meaning\Store\MeaningTables;
use App\Domain\Support\Operations\BaseOperation;
use App\Domain\Support\Security\Operator;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Teme\Contracts\Operations\OperationInput;

final class PrepareEmbeddings extends BaseOperation
{
    /** What perform() returns where pgvector isn't installed. */
    public const string NO_EXTENSION = 'no-extension';

    /** What perform() returns once the tables exist. */
    public const string READY = 'ready';

    public function __construct(private readonly EmbeddingStore $store) {}

    protected function authorize(OperationInput $input): void
    {
        /** @var PrepareEmbeddingsInput $input */
        if ($input->actorId === null) {
            // docs/architecture/operations.md, The operator.
            if (Operator::isPresent()) {
                return;
            }

            throw new AuthorizationException('Not permitted to prepare search by meaning.');
        }

        $actor = User::query()->find($input->actorId);

        if ($actor === null || ! $actor->can(AiSettings::ABILITY)) {
            throw new AuthorizationException('Not permitted to prepare search by meaning.');
        }
    }

    protected function validate(OperationInput $input): void {}

    /**
     * @return self::NO_EXTENSION|self::READY
     */
    protected function perform(OperationInput $input): string
    {
        if (! MeaningTables::extensionInstalled()) {
            return self::NO_EXTENSION;
        }

        $this->store->ensure();

        return self::READY;
    }
}
