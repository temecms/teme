<?php

/**
 * A plugin that supplies the site's views and visitors figures: fills the figures slot (docs/guides/developers/plugins/figures.md).
 *
 * @package Teme
 * @since   next
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\Contracts\Figures;

/**
 * Answers a query for views and visitors. Core asks every few minutes for the
 * last two days and keeps the answer, so lists and Home never wait on the
 * plugin. Return only what the plugin knows: an item it has no figures for is
 * left out of the answer, not given zeros.
 *
 * @since next
 */
interface HasFigures
{
    /**
     * The figures for the items and days the query names; a query with no items asks for the whole site.
     *
     * @since next
     */
    public function figures(FiguresQuery $query): FiguresAnswer;
}
