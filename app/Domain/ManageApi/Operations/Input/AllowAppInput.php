<?php

/**
 * What AllowApp takes: the app that asked, what it may do, and the person
 * who allows it, whom it then works as.
 *
 * @package Teme
 * @since   5.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\ManageApi\Operations\Input;

use Teme\Contracts\Operations\OperationInput;

final readonly class AllowAppInput implements OperationInput
{
    /**
     * @param  list<string>  $abilities  values of ApiAbility
     */
    public function __construct(
        public string $appId,
        public array $abilities,
        public ?string $actorId,
    ) {}

    public function actorId(): ?string
    {
        return $this->actorId;
    }
}
