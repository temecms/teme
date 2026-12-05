<?php

/**
 * A gate's answer when something may not go ahead: the plugin that refused
 * it, one sentence saying why (I-3353), and the field it is aimed at, when
 * a BeforeSave listener answered with a FieldVeto.
 *
 * @package Teme
 * @since   0.7.0-alpha.2
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Hooks;

final readonly class Refusal
{
    public function __construct(
        public string $owner,
        public string $reason,
        public ?string $field = null,
    ) {}
}
