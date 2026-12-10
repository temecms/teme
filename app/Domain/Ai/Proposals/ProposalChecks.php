<?php

/**
 * The checks a proposal passes when it is made, the ones the Operation that
 * will later write it asks: a new draft as CreateDraft checks one, a change
 * as SaveDraft checks a save. Nothing is written. The fields a proposal may
 * carry are the plain-text ones a person reads and decides on.
 *
 * @package Teme
 * @since   1.24.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Ai\Proposals;

use App\Domain\Cards\DocumentNormaliser;
use App\Domain\Cards\DocumentValidator;
use App\Domain\Cards\OutsidePictures;
use App\Domain\Fields\FieldRegistry;
use App\Domain\Fields\FieldValidator;
use App\Domain\Taxonomy\TermRules;
use App\Domain\Types\ContentTypeRegistry;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

final class ProposalChecks
{
    /** The fields a proposal may set, by handle. */
    public const array FIELDS = ['excerpt', 'meta_description'];

    /**
     * The values for the fields the input names, by field key, for the
     * fields this type has; null when it names one the type doesn't have.
     *
     * @param  array<string, mixed>  $input
     *
     * @return array<string, string>|null
     */
    public static function fields(string $type, array $input): ?array
    {
        $values = [];
        $declared = [];

        foreach (app(FieldRegistry::class)->forType($type) as $field) {
            $declared[$field->handle] = $field->key;
        }

        foreach (self::FIELDS as $handle) {
            if (! isset($input[$handle]) || ! is_string($input[$handle])) {
                continue;
            }

            if (! isset($declared[$handle])) {
                return null;
            }

            if (trim($input[$handle]) !== '') {
                $values[$declared[$handle]] = trim($input[$handle]);
            }
        }

        return $values;
    }

    /**
     * The handles of the fields the input sets, in FIELDS' order.
     *
     * @param  array<string, mixed>  $input
     * @param  array<string, string>  $fields  as fields() gave them
     *
     * @return list<string>
     */
    public static function named(array $input, array $fields): array
    {
        return $fields === [] ? [] : array_values(array_filter(self::FIELDS, fn (string $handle): bool => is_string($input[$handle] ?? null) && trim($input[$handle]) !== ''));
    }

    /**
     * The handles of the fields whose new value differs from the item's.
     *
     * @param  array<string, string>  $new  by field key
     * @param  array<string, mixed>  $current  by field key
     *
     * @return list<string>
     */
    public static function changed(string $type, array $new, array $current): array
    {
        $handles = [];

        foreach (app(FieldRegistry::class)->forType($type) as $field) {
            if (array_key_exists($field->key, $new) && ($current[$field->key] ?? '') !== $new[$field->key]) {
                $handles[] = $field->handle;
            }
        }

        return $handles;
    }

    /**
     * Throws a ValidationException when a new draft with these would be refused.
     *
     * @param  array<mixed>  $document
     * @param  array<string, mixed>  $fields
     * @param  list<string>  $terms
     */
    public static function draft(string $type, string $title, array $document, array $fields, array $terms): void
    {
        Validator::make(
            ['type' => $type, 'title' => trim($title), 'document' => $document, 'terms' => $terms],
            [
                'type' => ['required', 'string', Rule::in(app(ContentTypeRegistry::class)->keys())],
                'title' => ['required', 'string', 'max:512'],
                'document' => ['required', 'array'],
                'terms' => ['array', 'max:50'],
                'terms.*' => ['string', 'distinct', TermRules::usableBy($type, null)],
            ],
        )->validate();

        app(FieldValidator::class)->validate($type, $fields);
        app(DocumentValidator::class)->validate(DocumentNormaliser::normalise($document));
        OutsidePictures::refuseAdded($document, []);
        OutsidePictures::refuseAddedFields($fields, []);
    }
}
