<?php

/**
 * Builds the text a published item is embedded from. Version 1: the title,
 * the excerpt (or the SEO description when set), the names of its categories
 * and tags, then the published body's plain text, cut at about 2,000 tokens.
 *
 * @package Teme
 * @since   1.19.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Meaning;

use App\Domain\Contents\Models\Content;

interface MeaningRecipe
{
    /**
     * The recipe's version, part of every space's name: a change to the
     * recipe is a new version, and so a new space.
     */
    public const int VERSION = 1;

    /**
     * Returns the text to embed for an item's published revision, never a
     * draft's words.
     */
    public function textFor(Content $content): string;
}
