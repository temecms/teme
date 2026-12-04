<?php

/**
 * Asks the installer for the next plugin or theme a restored backup listed,
 * once the request before it has ended (issue 643). The installer's own pass
 * does it, as the operator. Returns the request's ID, or null when nothing
 * waits or a request is still open.
 *
 * @package Teme
 * @since   1.12.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Extensions\Operations;

use App\Domain\Extensions\RestoredExtensionQueue;
use App\Domain\Support\Operations\BaseOperation;
use App\Domain\Support\Security\Operator;
use Illuminate\Auth\Access\AuthorizationException;
use Teme\Contracts\Operations\OperationInput;

final class AskForNextRestoredExtension extends BaseOperation
{
    public function __construct(private readonly RestoredExtensionQueue $queue) {}

    protected function authorize(OperationInput $input): void
    {
        if ($input->actorId() !== null || ! Operator::isPresent()) {
            throw new AuthorizationException('Only the installer, as the operator, asks for the next restored plugin or theme.');
        }
    }

    protected function validate(OperationInput $input): void {}

    protected function perform(OperationInput $input): ?string
    {
        return $this->queue->askNext();
    }
}
