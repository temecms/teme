<?php

/**
 * Some of the item's own blocks, by the IDs they carry in its document: the
 * cards of a region that are kept but not drawn (issue 1905). An ID whose
 * block has gone names nothing and does no harm.
 *
 * @package Teme
 * @since   5.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Fields\Types;

use App\Domain\Cards\DocumentSchema;
use App\Domain\Fields\Field;
use App\Domain\Fields\FieldType;
use Closure;

final class BlocksField implements FieldType
{
    /** The most blocks one value names. */
    public const int MOST = 200;

    public function name(): string
    {
        return 'blocks';
    }

    public function rules(Field $field): array
    {
        return ['nullable', 'array', 'list', 'max:'.self::MOST, function (string $attribute, mixed $value, Closure $fail): void {
            if (is_array($value) && ! array_all($value, fn (mixed $id): bool => is_string($id) && preg_match(DocumentSchema::NODE_ID, $id) === 1)) {
                $fail(__('Name blocks by the IDs they have in the document.'));
            }
        }];
    }

    /** None. */
    public function default(Field $field): mixed
    {
        return [];
    }

    /**
     * @return list<string>
     */
    public function normalise(Field $field, mixed $value): array
    {
        return is_array($value) ? array_values(array_unique(array_filter($value, is_string(...)))) : [];
    }

    /** Nothing: which blocks are chosen says nothing about the item. */
    public function structuredData(Field $field, mixed $value): mixed
    {
        return null;
    }

    /** No control: only core's own panels choose blocks. */
    public function edit(Field $field): array
    {
        return ['component' => null, 'settings' => []];
    }

    /**
     * The IDs.
     *
     * @return list<string>
     */
    public function render(Field $field, mixed $value): array
    {
        return $this->normalise($field, $value);
    }

    /** Not sortable. */
    public function sqlType(Field $field): ?string
    {
        return null;
    }

    /** Nothing: the blocks are the item's own. */
    public function references(Field $field, mixed $value): array
    {
        return [];
    }

    /** Nothing: an ID is no word. */
    public function text(Field $field, mixed $value): string
    {
        return '';
    }
}
