<?php

/**
 * An editor panel whose suggestions take answers of its own.
 *
 * @package Teme
 * @since   1.29.0
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\Contracts\Editor;

use Teme\Contracts\Content\WriteRefused;

/**
 * An editor panel whose suggestions take answers of its own, beside Use and
 * Discard. Implemented on the same class as EditorPanel; without it, core
 * draws no answer a suggestion carries.
 *
 * @since 1.29.0
 */
interface HearsSuggestionAnswers
{
    /**
     * The person gave this answer to one of the panel's suggestions. Runs as
     * settled() does for a Discard: inside core's transaction, within 2
     * seconds, and with no door that writes the site's content open. Check
     * that both ids are ones the panel gave, since the browser sends them.
     *
     * @throws WriteRefused with one plain sentence; nothing is kept
     *
     * @since 1.29.0
     */
    public function answered(string $suggestionId, string $answerId, EditorPanelContext $context): void;
}
