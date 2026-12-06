<?php

/**
 * What each plugin's RequestMemo holds in this request or queued job, by the
 * plugin's code (issue 946). Bound scoped, and emptied when a request is
 * handled and when a queued job starts and ends, so nothing a plugin
 * remembered reaches the next request or job a long-lived process serves.
 *
 * @package Teme
 * @since   1.18.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Plugins;

use Closure;

final class RequestMemos
{
    /** @var array<string, array<string, mixed>> each plugin's values, by its code, then by key */
    private array $values = [];

    /**
     * The value this plugin keeps under this key in this request or job,
     * made by $make the first time it is asked for.
     *
     * @param  Closure(): mixed  $make
     */
    public function remember(string $code, string $key, Closure $make): mixed
    {
        if (! array_key_exists($code, $this->values) || ! array_key_exists($key, $this->values[$code])) {
            $this->values[$code][$key] = $make();
        }

        return $this->values[$code][$key];
    }
}
