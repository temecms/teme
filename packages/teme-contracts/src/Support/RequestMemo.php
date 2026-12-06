<?php

/**
 * Remembers a value until the request or queued job ends, for one plugin:
 * the one place a plugin keeps something it worked out, instead of a
 * property or a static that would outlive the request (issue 946).
 *
 * @package Teme
 * @since   1.18.0
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\Contracts\Support;

use Closure;

/**
 * Remembers a value until the request or queued job ends, for the plugin
 * that asked for it. Offered to every plugin with no capability. Teme
 * empties it after each request and each queued job, and one plugin never
 * sees another's keys. Ask for it in the constructor, like any other door.
 *
 * @since 1.18.0
 */
interface RequestMemo
{
    /**
     * The value for this key in this request or job: $make's answer, called
     * the first time the key is asked for and kept until the request or job
     * ends. A null answer is kept too.
     *
     * @param  Closure(): mixed  $make
     *
     * @since 1.18.0
     */
    public function remember(string $key, Closure $make): mixed;
}
