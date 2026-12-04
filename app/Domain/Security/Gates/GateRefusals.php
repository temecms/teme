<?php

/**
 * Logs a refused request in the security log, after the answer is sent: a
 * counted `request.refused` line, one an address an hour, under the plugin
 * whose rules refused it, and at most MOST_PER_HOUR addresses an hour, so a
 * flood can't fill the log.
 *
 * @package Teme
 * @since   1.11.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Security\Gates;

use App\Domain\Security\SecurityLog;
use Throwable;

final readonly class GateRefusals
{
    /** The most addresses an hour the log keeps a line for. */
    public const int MOST_PER_HOUR = 1000;

    public function __construct(private SecurityLog $log) {}

    /**
     * Counts the refusal; a failure to write is reported, never shown.
     */
    public function record(GateRefusal $refusal, string $address): void
    {
        try {
            $this->log->countRefusal($address, ['plugin' => $refusal->plugin, 'status' => $refusal->status, 'scope' => $refusal->scope], self::MOST_PER_HOUR);
        } catch (Throwable $failure) {
            report($failure);
        }
    }
}
