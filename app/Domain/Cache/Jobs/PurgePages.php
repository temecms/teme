<?php

/**
 * Purges these tags' pages from the queue, for a process that can't reach the
 * folder pages are stored in, as the installer's container can't: a purge of
 * its own would forget the files and leave the web server serving them
 * (issue 1444, docs/architecture/page-cache.md, "The folder every process
 * shares"). Dispatched after the change has committed.
 *
 * @package Teme
 * @since   4.12.3
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Cache\Jobs;

use App\Domain\Cache\PublicChanges;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

final class PurgePages implements ShouldQueue
{
    use Queueable;

    /** Asked again when the worker stops halfway: purging twice does no harm. */
    public int $tries = 3;

    /**
     * @param  list<string>  $tags
     */
    public function __construct(public readonly array $tags) {}

    public function handle(PublicChanges $changes): void
    {
        $changes->purge($this->tags);
    }
}
