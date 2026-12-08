<?php

/**
 * While a plugin's importer runs inside an import, its writes to its own
 * settings may also bring secret settings and repeaters that hold code
 * (issue 463): the values come from the site being imported, and a code field
 * that asks for scripts is still refused. Bound scoped: one request or job.
 *
 * @package Teme
 * @since   1.20.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Plugins\Doors;

use Closure;

final class ImportWindow
{
    private int $open = 0;

    /**
     * Runs the importer's call with the window open, and closes it after, however it ends.
     *
     * @template T
     *
     * @param  Closure(): T  $call
     *
     * @return T
     */
    public function during(Closure $call): mixed
    {
        $this->open++;

        try {
            return $call();
        } finally {
            $this->open--;
        }
    }

    /**
     * Whether a plugin's importer is running now.
     */
    public function isOpen(): bool
    {
        return $this->open > 0;
    }
}
