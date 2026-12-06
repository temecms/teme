<?php

/**
 * Finds which of the site's published items are closest in meaning to one of
 * them, or to a text, for a plugin granted meaning.read.
 *
 * @package Teme
 * @since   1.19.0
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\Contracts\Meaning;

/**
 * Finds which of the site's published items are closest in meaning to one of
 * them, or to a text, for a plugin granted meaning.read. Core keeps one
 * vector per published item for the model the site chose; every answer names
 * the space it was read from, and no call ever mixes spaces or falls back to
 * another model.
 *
 * @since 1.19.0
 */
interface SiteMeaning
{
    /**
     * The most candidates one scoring call may name.
     *
     * @since 1.19.0
     */
    public const int MOST_CANDIDATES = 500;

    /**
     * Whether the site can answer now, and why not when it can't.
     *
     * @since 1.19.0
     */
    public function status(): MeaningStatus;

    /**
     * The published items nearest in meaning to a published item, read from
     * stored vectors with no AI call. No hits when the feature isn't available.
     *
     * @throws MeaningRefused when $contentId is not a published item
     *
     * @since 1.19.0
     */
    public function nearItem(string $contentId, NearRequest $request): NearHits;

    /**
     * How close each of up to 500 candidates is to a published item, read
     * from stored vectors with no AI call. A candidate without a stored
     * vector is left out.
     *
     * @param  list<string>  $candidateIds  content IDs, at most 500
     *
     * @throws MeaningRefused when $contentId is not a published item, or there are too many candidates
     *
     * @since 1.19.0
     */
    public function scoreItems(string $contentId, array $candidateIds): NearHits;

    /**
     * The published items nearest in meaning to a text, which core turns into
     * a vector through the model chosen for the plugin's declared task, for
     * $actingPersonId, spending the site's AI budget.
     *
     * @param  string  $task  a task the plugin declares whose needs include embeddings
     *
     * @throws MeaningRefused when it may not be asked, before anything is sent or written
     *
     * @since 1.19.0
     */
    public function nearText(string $text, string $task, NearRequest $request, string $actingPersonId): NearHits;

    /**
     * How close each of up to 500 candidates is to a text, turned into a
     * vector as nearText() does.
     *
     * @param  string  $task  a task the plugin declares whose needs include embeddings
     * @param  list<string>  $candidateIds  content IDs, at most 500
     *
     * @throws MeaningRefused when it may not be asked, before anything is sent or written
     *
     * @since 1.19.0
     */
    public function scoreText(string $text, string $task, array $candidateIds, string $actingPersonId): NearHits;
}
