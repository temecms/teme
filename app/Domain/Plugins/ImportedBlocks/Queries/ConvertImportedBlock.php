<?php

/**
 * Asks the plugin that takes over an imported block to convert it, for the
 * editor's Convert button: the card it becomes and its values. A read: it
 * writes nothing; the person swaps the card into the article and saves it
 * (issue 970).
 *
 * @package Teme
 * @since   1.21.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Plugins\ImportedBlocks\Queries;

use App\Domain\Cards\Types\ImportedBlockCard;
use App\Domain\Contents\Models\Content;
use App\Domain\Plugins\ImportedBlocks\ImportedConverters;
use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Teme\Contracts\Import\ImportedBlock;

final readonly class ConvertImportedBlock
{
    public function __construct(private ImportedConverters $converters) {}

    /**
     * The card's key and values for this block; "forbidden" when the viewer
     * may not edit the item, "none" when no running plugin takes this block
     * over, "refused" when the plugin couldn't convert it.
     *
     * @param  array<string, mixed>  $settings
     *
     * @return array{card: string, values: array<string, mixed>}|array{refused: string, plugin?: string}
     */
    public function for(string $contentId, User $viewer, string $kind, string $name, array $settings, string $original, ?string $plugin = null): array
    {
        $content = Content::query()->find($contentId);

        if ($content === null || ! Gate::forUser($viewer)->allows('update', $content)) {
            return ['refused' => 'forbidden'];
        }

        $converter = in_array($kind, ImportedBlockCard::KINDS, true) && ImportedBlockCard::fits($settings, $original) ? $this->converters->find($kind, $name, $plugin) : null;

        if ($converter === null) {
            return ['refused' => 'none'];
        }

        $values = $this->converters->convert($converter, new ImportedBlock($kind, $name, $settings, $original));

        return $values === null
            ? ['refused' => 'refused', 'plugin' => $converter->pluginLabel]
            : ['card' => $converter->card->key(), 'values' => $values];
    }
}
