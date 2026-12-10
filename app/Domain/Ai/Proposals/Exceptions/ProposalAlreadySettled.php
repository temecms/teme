<?php

/**
 * A proposal settled already: used, put aside, out of date or lapsed. Its
 * message is what the person reads.
 *
 * @package Teme
 * @since   1.24.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Ai\Proposals\Exceptions;

use RuntimeException;

final class ProposalAlreadySettled extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('This proposal was already used or put aside.');
    }
}
