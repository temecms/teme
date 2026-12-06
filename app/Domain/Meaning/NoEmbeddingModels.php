<?php

/**
 * The embeddings call of a site whose AI services offer no embedding model
 * (issue 948). Bound only when nothing else binds EmbedsTexts.
 *
 * @package Teme
 * @since   1.19.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Meaning;

use LogicException;

/**
 * Offers no model, so nothing is ever sent.
 */
final class NoEmbeddingModels implements EmbedsTexts
{
    public function models(): array
    {
        return [];
    }

    public function embed(array $texts, string $model): EmbeddedTexts
    {
        throw new LogicException('No AI service of this site makes embeddings.');
    }
}
