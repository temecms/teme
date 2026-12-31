<?php

/**
 * The parts of an item as an outside tool sends them, turned into what the
 * Operations take: fields by handle, terms by taxonomy, the featured media;
 * and an Operation's refusal turned back into the names that were sent.
 *
 * @package Teme
 * @since   5.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\ManageApi;

use App\Domain\Fields\BuiltInFields;
use App\Domain\Fields\FieldRegistry;
use App\Domain\ManageApi\Queries\CreditablePeople;
use App\Domain\Media\Models\Media;
use App\Domain\People\Credit;
use App\Domain\Taxonomy\Models\Term;
use App\Domain\Types\ContentTypeRegistry;
use App\Domain\Types\CoreTypes;
use App\Domain\Types\TaxonomyRegistry;
use Illuminate\Validation\ValidationException;

final readonly class ItemParts
{
    public function __construct(
        private ContentTypeRegistry $types,
        private TaxonomyRegistry $taxonomies,
        private FieldRegistry $fields,
    ) {}

    /**
     * The content types an outside tool works with: every one but the
     * theme's regions, which may hold the site's own code.
     *
     * @return list<string>
     */
    public function types(): array
    {
        return array_values(array_filter($this->types->keys(), fn (string $type): bool => $type !== CoreTypes::REGION));
    }

    /**
     * Refuses a type the site doesn't have, naming those it has.
     */
    public function requireType(string $type): void
    {
        if (! $this->types->has($type)) {
            throw ManageApiProblem::invalid(['type' => __('type must be a content type of this site: :types.', ['types' => implode(', ', $this->types->keys())])]);
        }
    }

    /**
     * Field values keyed as the Operations store them, from the handles
     * sent, with the featured media folded into its built-in field.
     *
     * @param  array<array-key, mixed>  $byHandle
     *
     * @return array<string, mixed>
     */
    public function fields(string $type, array $byHandle, ?string $featuredMedia): array
    {
        $this->requireType($type);
        $keys = array_flip($this->handles($type));
        $fields = [];
        $refused = [];

        foreach ($byHandle as $handle => $value) {
            if (! isset($keys[$handle])) {
                $refused["fields.{$handle}"] = __('A :type has no field :handle.', ['type' => $type, 'handle' => $handle]);

                continue;
            }

            $fields[$keys[$handle]] = $value;
        }

        if ($featuredMedia !== null) {
            if (preg_match('/^[0-9a-hjkmnp-tv-z]{26}$/i', $featuredMedia) !== 1 || ! Media::query()->whereKey($featuredMedia)->exists()) {
                $refused['featured_media'] = __('featured_media must be the ID of a media item.');
            } else {
                $fields[BuiltInFields::FEATURED_IMAGE] = ['id' => $featuredMedia, 'alt' => null, 'decorative' => false];
            }
        }

        if ($refused !== []) {
            throw ManageApiProblem::invalid($refused);
        }

        return $fields;
    }

    /**
     * Stored field values by handle, those the type still has.
     *
     * @param  array<array-key, mixed>  $stored
     *
     * @return array<string, mixed>
     */
    public function byHandle(string $type, array $stored): array
    {
        $values = [];

        foreach ($this->handles($type) as $key => $handle) {
            if (array_key_exists($key, $stored)) {
                $values[$handle] = $stored[$key];
            }
        }

        return $values;
    }

    /**
     * The term IDs sent, each checked to be a term of the taxonomy it was sent under.
     *
     * @param  array<string, list<string>>  $byTaxonomy
     *
     * @return list<string>
     */
    public function terms(array $byTaxonomy): array
    {
        $ids = [];
        $refused = [];

        foreach ($byTaxonomy as $taxonomy => $termIds) {
            if (! $this->taxonomies->has($taxonomy)) {
                $refused["terms.{$taxonomy}"] = ManageApiWords::noTaxonomy($taxonomy);

                continue;
            }

            $found = Term::query()->where('taxonomy', $taxonomy)->whereIn('id', $termIds)->pluck('id')->map(fn (mixed $id): string => (string) $id)->all();

            if (count(array_unique($termIds)) !== count($found)) {
                $refused["terms.{$taxonomy}"] = __('Each ID under terms.:taxonomy must be a :taxonomy term, from /taxonomies/:taxonomy/terms.', ['taxonomy' => $taxonomy]);

                continue;
            }

            array_push($ids, ...array_values(array_unique($termIds)));
        }

        if ($refused !== []) {
            throw ManageApiProblem::invalid($refused);
        }

        return $ids;
    }

    /**
     * Credit keys for the people named, in order, each checked to be one who
     * may be credited.
     *
     * @param  list<int>  $ids
     *
     * @return list<string>
     */
    public function credits(array $ids): array
    {
        if (array_any($ids, fn (int $id): bool => ! app(CreditablePeople::class)->has($id))) {
            throw ManageApiProblem::invalid(['authors' => __('authors must list the IDs of people from /people.')]);
        }

        return array_map(fn (int $id): string => Credit::account($id)->key(), $ids);
    }

    /**
     * An Operation's refusal, each field named as the request sent it: the
     * document as body, a field by its handle.
     *
     * @return array<string, string>
     */
    public function namedAsSent(string $type, ValidationException $refusal): array
    {
        $handles = $this->handles($type);
        $errors = [];

        foreach ($refusal->errors() as $key => $messages) {
            $key = (string) $key;
            $name = match (true) {
                str_starts_with($key, 'document') => 'body',
                str_starts_with($key, 'fields.') => 'fields.'.($handles[substr($key, 7)] ?? substr($key, 7)),
                str_starts_with($key, 'terms') => 'terms',
                // SetBylines' and LinkTranslations' names for them.
                $key === 'people' => 'authors',
                $key === 'items' => 'translation_of',
                default => $key,
            };
            $errors[$name] ??= (string) ($messages[0] ?? '');
        }

        return $errors;
    }

    /**
     * The type's field handles by the key each is stored under.
     *
     * @return array<string, string>
     */
    private function handles(string $type): array
    {
        $handles = [];

        foreach ($this->fields->forType($type) as $field) {
            $handles[$field->key] = $field->handle;
        }

        return $handles;
    }
}
