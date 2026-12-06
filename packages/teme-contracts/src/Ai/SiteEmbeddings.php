<?php

/**
 * Turns up to 100 texts into vectors through the site's AI connection, for
 * one of the calling plugin's declared tasks, for a named person.
 *
 * @package Teme
 * @since   next
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\Contracts\Ai;

/**
 * Turns up to 100 texts into vectors through the site's AI connection, for
 * one of the calling plugin's declared tasks whose needs include embeddings,
 * for a named person. It uses only the model chosen for the task, never a
 * fallback, since vectors from different models can't be compared, and
 * records the request's figures under the plugin, never its words.
 *
 * @since next
 */
interface SiteEmbeddings
{
    /**
     * Sends the texts in one request through the model chosen for the task,
     * and records it under this plugin for $actingPersonId.
     *
     * @throws AiRefused when it may not be asked, or the model fails; the reason says which
     *
     * @since next
     */
    public function embed(AiEmbed $embed, string $actingPersonId): AiEmbeddings;
}
