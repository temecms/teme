<?php

/**
 * The service refused a sign-in, or its answer was not one Teme can use. The
 * words never carry a key, a code or the service's own text.
 *
 * @package Teme
 * @since   next
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Accounts;

use RuntimeException;

final class AccountRefusedByService extends RuntimeException
{
    /**
     * @param  bool  $final  whether the service said the key is no good, rather than failing to answer
     */
    public function __construct(string $message, public readonly bool $final = false)
    {
        parent::__construct($message);
    }
}
