<?php

/**
 * What AskForRestoredExtensions needs: the backup run that was restored and
 * the extensions folder's composer.json and composer.lock it held, decoded.
 * Only the operator restores a site, so there is no other actor.
 *
 * @package Teme
 * @since   1.12.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Extensions\Operations\Input;

use Teme\Contracts\Operations\OperationInput;

final readonly class AskForRestoredExtensionsInput implements OperationInput
{
    /**
     * @param  array<string, mixed>  $project  the backup's composer.json
     * @param  array<string, mixed>  $lock  the backup's composer.lock
     */
    public function __construct(
        public string $runId,
        public array $project,
        public array $lock,
    ) {}

    public function actorId(): ?string
    {
        return null;
    }
}
