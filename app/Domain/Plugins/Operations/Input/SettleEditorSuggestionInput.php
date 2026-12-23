<?php

/**
 * What SettleEditorSuggestion needs: the plugin's code, the panel, the
 * suggestion's id, the item, whether the person used it, and the person.
 *
 * @package Teme
 * @since   1.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Plugins\Operations\Input;

use Teme\Contracts\Operations\OperationInput;

final readonly class SettleEditorSuggestionInput implements OperationInput
{
    public function __construct(
        public string $code,
        public string $panel,
        public string $suggestion,
        public string $contentId,
        public bool $used,
        public string $actorId,
        /** An answer of the plugin's own, given in place of Use or Discard (issue 1188). */
        public ?string $answer = null,
    ) {}

    public function actorId(): string
    {
        return $this->actorId;
    }
}
