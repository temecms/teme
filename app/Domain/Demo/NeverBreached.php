<?php

/**
 * The breached-password check that answers "not breached" without asking anyone, for the demo's own accounts,
 * whose passwords are random and never used, so making them sends nothing off the machine.
 *
 * @package Teme
 * @since   1.22.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Demo;

use Illuminate\Contracts\Validation\UncompromisedVerifier;

final readonly class NeverBreached implements UncompromisedVerifier
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function verify($data): bool
    {
        return true;
    }
}
