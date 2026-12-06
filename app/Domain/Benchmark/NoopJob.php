<?php

declare(strict_types=1);

namespace App\Domain\Benchmark;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Benchmark branch only: a job that does almost nothing, to time the queue itself.
 */
final class NoopJob implements ShouldQueue
{
    use Queueable;

    public function __construct(public int $number) {}

    public function handle(): void
    {
        crc32((string) $this->number);
    }
}
