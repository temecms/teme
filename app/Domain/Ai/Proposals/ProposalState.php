<?php

/**
 * Where a proposal stands: waiting for its person, or how it ended.
 *
 * @package Teme
 * @since   1.24.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Ai\Proposals;

enum ProposalState: string
{
    case Waiting = 'waiting';
    case Used = 'used';
    case Discarded = 'discarded';
    case Stale = 'stale';
    case Denied = 'denied';
    case Expired = 'expired';
}
