<?php

/**
 * Clears the figures Teme keeps from a plugin that supplies them.
 *
 * @package Teme
 * @since   1.43.0
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\Contracts\Figures;

use Teme\Contracts\Content\WriteRefused;

/**
 * Teme keeps what a figures provider answers, so its screens never wait on
 * the plugin. After the plugin deletes its own counts, it says so here, and
 * the old numbers leave those screens at once. Offered to a plugin granted
 * figures.provide.
 *
 * @since 1.43.0
 */
interface FiguresCache
{
    /**
     * Clears every figure Teme keeps, and has Teme ask for the last 30 days
     * again on its next run. An answer already on its way, from before the
     * clearing, is thrown away.
     *
     * @return bool false when the site takes its figures from another plugin, or from none: nothing was cleared
     *
     * @throws WriteRefused when it is called where a plugin may only read
     *
     * @since 1.43.0
     */
    public function clear(): bool;
}
