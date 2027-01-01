<?php

/**
 * Open while a plugin answers a button a person pressed, so a job it queues
 * then is one they asked for (issue 2009), where a job the same plugin
 * queues as it hears of a save is its own. Another plugin that hears of
 * what the button did asks for nothing. Bound scoped.
 *
 * @package Teme
 * @since   5.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Plugins\Jobs;

use Closure;

final class PersonPressed
{
    /** The code of the plugin whose button it is. */
    private ?string $code = null;

    /**
     * @template T
     *
     * @param  Closure(): T  $answer
     *
     * @return T
     */
    public function during(string $code, Closure $answer): mixed
    {
        $before = $this->code;
        $this->code = $code;

        try {
            return $answer();
        } finally {
            $this->code = $before;
        }
    }

    public function on(string $code): bool
    {
        return $this->code === $code;
    }
}
