<?php

/**
 * What `EditProfile` needs: whose profile, what readers are to see of them,
 * and who is asking. Every value is the whole new one: empty clears it.
 *
 * @package Teme
 * @since   5.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\People\Operations\Input;

use App\Domain\People\Credit;
use Teme\Contracts\Operations\OperationInput;

final readonly class EditProfileInput implements OperationInput
{
    /**
     * @param  array<mixed>  $publicProfile  the role line, coverage line and links, as App\Domain\People\PublicProfile reads them
     * @param  string|null  $pictureId  an image in Media, or null for none
     */
    public function __construct(
        public ?string $actorId,
        public Credit $person,
        public string $name,
        public string $bio,
        public array $publicProfile,
        public ?string $pictureId,
    ) {}

    public function actorId(): ?string
    {
        return $this->actorId;
    }
}
