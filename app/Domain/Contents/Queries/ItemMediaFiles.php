<?php

/**
 * The public addresses of the pictures and files a published public item uses
 * (docs/guides/developers/plugins/content-read.md): those its published
 * body's cards show or link to, found as the page finds them, never a
 * draft's.
 *
 * @package Teme
 * @since   4.9.1
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Contents\Queries;

use App\Domain\Cards\CardMedia;
use Teme\Contracts\Content\ImageSize;
use Teme\Contracts\Content\ItemMedia;
use Teme\Contracts\Content\ReadRefused;

final readonly class ItemMediaFiles
{
    public function __construct(private ItemBodies $bodies, private CardMedia $media) {}

    /**
     * Returns the item's media by ID, or refuses as its body is refused.
     *
     * @return array<string, ItemMedia>
     *
     * @throws ReadRefused
     */
    public function of(string $itemId): array
    {
        $files = [];

        foreach ($this->media->forDocument($this->bodies->of($itemId)->document) as $id => $entry) {
            $sizes = [];

            foreach ($entry['variants'] as $name => $variant) {
                $sizes[] = new ImageSize((string) $name, $variant['width'], $variant['height'], url($variant['url']));
            }

            usort($sizes, fn (ImageSize $one, ImageSize $other): int => [$one->width, $one->name] <=> [$other->width, $other->name]);
            // The thumbnail is cropped, so it is the picture's address only when there is nothing else.
            $widths = array_values(array_filter($sizes, fn (ImageSize $size): bool => str_starts_with($size->name, 'w'))) ?: $sizes;
            $address = $entry['kind'] === 'image' ? (end($widths) ?: null)?->address : $entry['fileUrl'];

            if ($address === null || $address === '') {
                continue;
            }

            $alt = trim((string) $entry['alt']);
            $files[(string) $id] = new ItemMedia((string) $id, $entry['kind'], $entry['mimeType'], url($address), $entry['kind'] === 'image' ? $sizes : [], $alt === '' ? null : $alt, $entry['title']);
        }

        return $files;
    }
}
