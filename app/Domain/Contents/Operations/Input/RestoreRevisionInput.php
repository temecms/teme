<?php

/**
 * An older revision to bring back as the article's working version. When
 * an expected revision is given, it is brought back only while that one is
 * still the working version; the person's autosaves can be kept.
 *
 * @package Teme
 * @since   0.7.0-alpha.2
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Contents\Operations\Input;

use Teme\Contracts\Operations\OperationInput;

final readonly class RestoreRevisionInput implements OperationInput
{
    public function __construct(
        public string $contentId,
        public string $revisionId,
        public ?string $actorId,
        public ?string $expectedRevisionId = null,
        public bool $keepAutosaves = false,
        /** What brought it back when it wasn't a person in the editor, such as `api:` and a key's name. */
        public ?string $via = null,
    ) {}

    public function actorId(): ?string
    {
        return $this->actorId;
    }
}
