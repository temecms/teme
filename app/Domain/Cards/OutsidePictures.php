<?php

/**
 * The outside pictures a document holds: Image cards, and pictures in an
 * Imported content card, at the old site's address or another site's, and
 * featured images held the same way, which only an import writes, and an
 * outside tool's article until its pictures are copied (issue 587). A
 * person's save may keep one but never add one.
 *
 * @package Teme
 * @since   1.5.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Cards;

use App\Domain\Cards\Imported\MarkupTree;
use App\Domain\Cards\Types\ImageCard;
use Illuminate\Validation\ValidationException;

final class OutsidePictures
{
    /** Why a person's save may not add an outside picture. */
    private const string REFUSED = 'An image from the old site stays only as the import left it: choose another from the library.';

    /**
     * Each outside picture's address in the document, once each.
     *
     * @param  array<mixed>  $document
     *
     * @return list<string>
     */
    public static function sources(array $document): array
    {
        $found = [];
        $walk = function (mixed $node) use (&$walk, &$found): void {
            if (! is_array($node)) {
                return;
            }

            if (($node['type'] ?? null) === 'image' && is_array($node['attrs'] ?? null)) {
                $source = ImageCard::source($node['attrs']);

                if ($source !== null) {
                    $found[$source] = true;
                }
            }

            // Those in an Imported content card, which Convert to paragraphs makes Image cards (issue 1839).
            if (($node['type'] ?? null) === 'imported') {
                $found += array_fill_keys(MarkupTree::sources($node['attrs']['markup'] ?? null), true);
            }

            foreach (is_array($node['content'] ?? null) ? $node['content'] : [] as $child) {
                $walk($child);
            }
        };
        $walk($document);

        return array_keys($found);
    }

    /**
     * The document with each outside picture whose address is among these
     * shown from the library instead, at any depth, keeping its words.
     *
     * @param  array<mixed>  $node  a document, or a node of one
     * @param  array<string, string>  $library  media IDs by address
     *
     * @return array<mixed>
     *
     * @since 5.0.0
     */
    public static function swap(array $node, array $library): array
    {
        $attrs = is_array($node['attrs'] ?? null) ? $node['attrs'] : [];
        $found = ($node['type'] ?? null) === 'image' ? ($library[ImageCard::source($attrs) ?? ''] ?? null) : null;

        if ($found !== null) {
            $node['attrs'] = [...$attrs, 'mediaId' => $found, 'source' => null, 'sourceWidth' => null, 'sourceHeight' => null];
        }

        if (($node['type'] ?? null) === 'imported' && is_array($attrs['markup'] ?? null)) {
            $node['attrs'] = [...$attrs, 'markup' => MarkupTree::swap($attrs['markup'], fn (string $source): ?string => $library[$source] ?? null)];
        }

        if (is_array($node['content'] ?? null)) {
            $node['content'] = array_map(fn (mixed $child): mixed => is_array($child) ? self::swap($child, $library) : $child, $node['content']);
        }

        return $node;
    }

    /**
     * Returns when no field holds an outside picture, a featured image at the
     * old site's address, that the same field didn't hold before; throws a
     * ValidationException naming the field otherwise.
     *
     * @param  array<string, mixed>  $fields
     * @param  array<string, mixed>  $kept  the fields saved before, or [] for a new item
     */
    public static function refuseAddedFields(array $fields, array $kept): void
    {
        foreach ($fields as $key => $value) {
            $source = is_array($value) && ($value['id'] ?? null) === null ? ($value['source'] ?? null) : null;
            $before = $kept[$key] ?? null;

            if ($source !== null && (! is_array($before) || ($before['source'] ?? null) !== $source)) {
                throw ValidationException::withMessages(["fields.{$key}" => self::REFUSED]);
            }
        }
    }

    /**
     * Returns when the document holds no outside picture the kept document
     * didn't; throws a ValidationException naming the document otherwise.
     *
     * @param  array<mixed>  $document
     * @param  array<mixed>  $kept  the document saved before, or [] for a new item
     */
    public static function refuseAdded(array $document, array $kept): void
    {
        if (array_diff(self::sources($document), self::sources($kept)) !== []) {
            throw ValidationException::withMessages(['document' => self::REFUSED]);
        }
    }
}
