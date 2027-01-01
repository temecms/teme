<?php

/**
 * What UndoChange takes: one line of what an app did, and who presses Undo.
 *
 * @package Teme
 * @since   5.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\ManageApi\Operations\Input;

use Teme\Contracts\Operations\OperationInput;

final readonly class UndoChangeInput implements OperationInput
{
    public function __construct(public string $changeId, public ?string $actorId) {}

    public function actorId(): ?string
    {
        return $this->actorId;
    }
}
