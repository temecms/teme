<?php

/**
 * One plugin block or shortcode from an old WordPress site, kept in an
 * article with its settings and its original text, as core hands it to the
 * plugin that declared it can take it over.
 *
 * @package Teme
 * @since   1.21.0
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\Contracts\Import;

/**
 * An imported block as a plugin's converter sees it. `kind` is `block` or
 * `shortcode`; `name` is the block's name (`stackable/notification`) or the
 * shortcode's (`ad_inserter`); `settings` are its attributes by name, a
 * shortcode's unnamed ones as `arg0`, `arg1`, in order, and every address
 * on the old site already an ID; `original` is the text as WordPress had
 * it, up to 16 KB.
 *
 * @since 1.21.0
 */
final readonly class ImportedBlock
{
    /**
     * @param  array<string, mixed>  $settings
     *
     * @since 1.21.0
     */
    public function __construct(
        public string $kind,
        public string $name,
        public array $settings,
        public string $original,
    ) {}
}
