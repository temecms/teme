<?php

/**
 * A reference to a media item, stored as its ID — never a path or URL (rule
 * 9) — with the alt text and decorative mark for this one use, which are
 * versioned with the content (docs/architecture/media.md, "Alt text").
 *
 * @package Teme
 * @since   0.7.0-alpha.2
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Fields\Types;

use App\Domain\Cards\CardMedia;
use App\Domain\Cards\CardReference;
use App\Domain\Fields\Field;
use App\Domain\Fields\FieldType;
use App\Domain\Fields\Rules\MediaReference;
use App\Domain\Media\OutsideImage;
use App\Domain\Site\ViewModels\ImageRef;
use App\Domain\StructuredData\ImageObjects;

final class MediaField implements FieldType
{
    /**
     * @param  list<string>  $kinds  the kinds of media this field accepts
     * @param  bool  $allowsDecorative  whether a use may be marked decorative (I-237)
     */
    public function __construct(public readonly array $kinds = ['image'], public readonly bool $allowsDecorative = true) {}

    public function name(): string
    {
        return 'media';
    }

    public function rules(Field $field): array
    {
        return ['nullable', new MediaReference($this->kinds, $this->allowsDecorative)];
    }

    public function default(Field $field): mixed
    {
        return null;
    }

    /**
     * @return array{id: string, alt: string|null, decorative: bool}|array{source: string, width: int|null, height: int|null, alt: string|null, decorative: false}|null
     */
    public function normalise(Field $field, mixed $value): ?array
    {
        // An outside picture, which only an import writes while it copies the file (#716).
        if (is_array($value) && ($value['id'] ?? null) === null && is_string($value['source'] ?? null) && $value['source'] !== '') {
            $alt = is_string($value['alt'] ?? null) ? trim($value['alt']) : '';

            return [
                'source' => $value['source'],
                'width' => is_int($value['width'] ?? null) ? $value['width'] : null,
                'height' => is_int($value['height'] ?? null) ? $value['height'] : null,
                'alt' => $alt === '' ? null : $alt,
                'decorative' => false,
            ];
        }

        if (! is_array($value) || ! isset($value['id']) || $value['id'] === '') {
            return null;
        }

        $alt = is_string($value['alt'] ?? null) ? trim($value['alt']) : '';

        return [
            'id' => (string) $value['id'],
            'alt' => $alt === '' ? null : $alt,
            'decorative' => (bool) filter_var($value['decorative'] ?? false, FILTER_VALIDATE_BOOL),
        ];
    }

    /**
     * The image as an ImageObject.
     *
     * @return array<string, mixed>|null
     */
    public function structuredData(Field $field, mixed $value): ?array
    {
        $id = is_array($value) && is_string($value['id'] ?? null) && $value['id'] !== '' ? $value['id'] : null;

        return $id === null ? null : (app(ImageObjects::class)->for($id)['object'] ?? null);
    }

    /** The control, with the kinds of media it takes and whether a use may be decorative. */
    public function edit(Field $field): array
    {
        return ['component' => 'media', 'settings' => ['kinds' => $this->kinds, 'allowsDecorative' => $this->allowsDecorative]];
    }

    /** The image as a template draws it, or null when nothing is stored. */
    public function render(Field $field, mixed $value): ?ImageRef
    {
        $outside = self::outside($value);

        if ($outside !== null) {
            return $outside;
        }

        $id = $this->idOf($value);

        if ($id === null) {
            return null;
        }

        $media = app(CardMedia::class);

        return new ImageRef($id, is_string($value['alt'] ?? null) ? $value['alt'] : null, (bool) ($value['decorative'] ?? false), ...$media->sizeOf($id), colour: $media->colourOf($id));
    }

    /** Not sortable. */
    public function sqlType(Field $field): ?string
    {
        return null;
    }

    /** The media item, by ID. */
    public function references(Field $field, mixed $value): array
    {
        $id = $this->idOf($value);

        return $id === null ? [] : [CardReference::media($id)];
    }

    /** Nothing: an image adds no words to search. */
    public function text(Field $field, mixed $value): string
    {
        return '';
    }

    /** The media ID in a stored value, or null. */
    /**
     * An outside picture's reference, a theme drawing it as any image, or
     * null for a value that isn't one.
     */
    public static function outside(mixed $value): ?ImageRef
    {
        if (! is_array($value) || ($value['id'] ?? null) !== null || ! is_string($value['source'] ?? null) || ! OutsideImage::isWebAddress($value['source'])) {
            return null;
        }

        $width = is_int($value['width'] ?? null) ? $value['width'] : null;
        $height = is_int($value['height'] ?? null) ? $value['height'] : null;

        return new ImageRef(
            OutsideImage::id($value['source'], $width, $height),
            is_string($value['alt'] ?? null) ? $value['alt'] : null,
            false,
            width: $width,
            height: $height,
        );
    }

    private function idOf(mixed $value): ?string
    {
        return is_array($value) && is_string($value['id'] ?? null) && $value['id'] !== '' ? $value['id'] : null;
    }
}
