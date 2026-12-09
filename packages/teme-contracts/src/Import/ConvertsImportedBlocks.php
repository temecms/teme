<?php

/**
 * A plugin that can take over blocks and shortcodes an import kept from an
 * old WordPress site: it turns the settings it was kept with into the values
 * of one of its own cards.
 *
 * @package Teme
 * @since   1.21.0
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\Contracts\Import;

/**
 * Optional, on the plugin class. The manifest names each block or shortcode
 * it takes over (contributes.importedBlocks) and the card it becomes; this
 * method gives that card's values for one of them.
 *
 * @since 1.21.0
 */
interface ConvertsImportedBlocks
{
    /**
     * The values of the declared card for this block, keyed by the card's
     * field keys, or null when the plugin can't convert this one. It reads
     * and returns; it writes nothing. A throw or more than 250 ms counts
     * as a refusal and is recorded as the plugin's fault.
     *
     * @return array<string, mixed>|null
     *
     * @since 1.21.0
     */
    public function convert(ImportedBlock $block): ?array;
}
