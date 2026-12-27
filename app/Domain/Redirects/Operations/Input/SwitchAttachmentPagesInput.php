<?php

/**
 * What SwitchAttachmentPages needs: the imported site, whether its old
 * attachment pages send readers on, and who is asking.
 *
 * @package Teme
 * @since   4.10.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Redirects\Operations\Input;

use Teme\Contracts\Operations\OperationInput;

final readonly class SwitchAttachmentPagesInput implements OperationInput
{
    public function __construct(
        public string $sourceId,
        public bool $on,
        public ?string $actorId = null,
    ) {}

    public function actorId(): ?string
    {
        return $this->actorId;
    }
}
