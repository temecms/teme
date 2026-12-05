<?php

/**
 * While core only reads a plugin, its doors that write refuse (issue 442):
 * around an editor panel's view(), settled() on a Discard, list column cells,
 * a plugin list's rows and an area's reads, which run with the signed-in
 * person's rights and without any action of theirs. Bound scoped: one request
 * or job.
 *
 * @package Teme
 * @since   1.11.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Plugins\Doors;

use App\Domain\Plugins\Tools\ToolPreviewing;
use Closure;
use Teme\Contracts\Content\WriteRefused;

final class ReadingWindow
{
    private int $open = 0;

    /**
     * Runs the read with the window open, and closes it after, however the
     * read ends.
     *
     * @template T
     *
     * @param  Closure(): T  $read
     *
     * @return T
     */
    public function during(Closure $read): mixed
    {
        $this->open++;

        try {
            return $read();
        } finally {
            $this->open--;
        }
    }

    /**
     * Whether core is reading a plugin now.
     */
    public function isOpen(): bool
    {
        return $this->open > 0;
    }

    /**
     * A write door's first step: refuses while core is only reading a plugin.
     *
     * @throws WriteRefused
     */
    public static function refuseWrites(): void
    {
        // A tool's preview changes nothing either (issue 785).
        ToolPreviewing::refuseWrites();

        if (app(self::class)->isOpen()) {
            throw new WriteRefused(__('A plugin can’t change anything while Teme is only reading it, such as drawing a panel, a column or an area.'));
        }
    }
}
