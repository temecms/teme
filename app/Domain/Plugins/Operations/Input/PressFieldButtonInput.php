<?php

/**
 * Input for PressFieldButton: the plugin, which of its forms and fields the button
 * stands beside, what the form holds now, and the person who pressed it.
 *
 * @package Teme
 * @since   4.2.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Plugins\Operations\Input;

use SensitiveParameter;
use Teme\Contracts\Operations\OperationInput;

final readonly class PressFieldButtonInput implements OperationInput
{
    /**
     * @param  string  $form  `settings`, or the area record's id
     * @param  array<string, mixed>  $values  what is typed, by the form's keys
     */
    public function __construct(
        public string $code,
        public string $form,
        public string $field,
        #[SensitiveParameter]
        public array $values,
        public string $actorId,
    ) {}

    public function actorId(): string
    {
        return $this->actorId;
    }
}
