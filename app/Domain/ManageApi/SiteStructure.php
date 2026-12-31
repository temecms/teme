<?php

/**
 * How the site is built, for an outside tool (issue 1880): its content
 * types with their fields, and its taxonomies, read and changed through the
 * Operations the admin runs, as the person the key acts as. What code or a
 * plugin brought is read here and never changed, and neither is who may
 * work on a type, or its address pattern, which Settings › Addresses keeps.
 *
 * @package Teme
 * @since   5.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\ManageApi;

use App\Domain\Fields\Field;
use App\Domain\Fields\FieldRegistry;
use App\Domain\Fields\Operations\AddField;
use App\Domain\Fields\Operations\Input\AddFieldInput;
use App\Domain\Fields\Operations\Input\RemoveFieldInput;
use App\Domain\Fields\Operations\Input\RestoreFieldInput;
use App\Domain\Fields\Operations\Input\UpdateFieldInput;
use App\Domain\Fields\Operations\RemoveField;
use App\Domain\Fields\Operations\RestoreField;
use App\Domain\Fields\Operations\UpdateField;
use App\Domain\Fields\Stored\FieldDefinition;
use App\Domain\Fields\Stored\StoredFields;
use App\Domain\ManageApi\Changes\ChangeKind;
use App\Domain\ManageApi\Changes\ChangeLog;
use App\Domain\Types\ContentType;
use App\Domain\Types\ContentTypeRegistry;
use App\Domain\Types\CoreTypes;
use App\Domain\Types\Operations\CreateTaxonomy;
use App\Domain\Types\Operations\CreateType;
use App\Domain\Types\Operations\DeleteTaxonomy;
use App\Domain\Types\Operations\DeleteType;
use App\Domain\Types\Operations\Input\CreateTaxonomyInput;
use App\Domain\Types\Operations\Input\CreateTypeInput;
use App\Domain\Types\Operations\Input\DeleteTaxonomyInput;
use App\Domain\Types\Operations\Input\DeleteTypeInput;
use App\Domain\Types\Operations\Input\UpdateTaxonomyInput;
use App\Domain\Types\Operations\Input\UpdateTypeInput;
use App\Domain\Types\Operations\UpdateTaxonomy;
use App\Domain\Types\Operations\UpdateType;
use App\Domain\Types\StoredTaxonomies;
use App\Domain\Types\StoredTypes;
use App\Domain\Types\Taxonomy;
use App\Domain\Types\TaxonomyDefinition;
use App\Domain\Types\TaxonomyRegistry;
use App\Domain\Types\TypeDefinition;
use Closure;
use InvalidArgumentException;
use Throwable;

final readonly class SiteStructure
{
    /** What a tool may say of a type. */
    private const array TYPE = ['singular', 'plural', 'segment', 'icon', 'public', 'archive', 'searchable', 'single', 'taxonomies', 'supports', 'comments'];

    /** What a tool may say of a field; `kind` can't change once it is made. */
    private const array FIELD = ['handle', 'label', 'help', 'kind', 'settings', 'required', 'search', 'filterable', 'show'];

    /** What a tool may say of a taxonomy. */
    private const array TAXONOMY = ['singular', 'plural', 'segment', 'icon', 'hierarchical', 'public', 'types'];

    public function __construct(
        private ContentTypeRegistry $types,
        private TaxonomyRegistry $taxonomies,
        private FieldRegistry $fields,
        private StoredTypes $storedTypes,
        private StoredTaxonomies $storedTaxonomies,
        private StoredFields $storedFields,
        private ChangeLog $changes,
    ) {}

    /**
     * Every content type but the theme's regions, each with its fields, and every taxonomy.
     *
     * @return array{types: list<array<string, mixed>>, taxonomies: list<array<string, mixed>>}
     */
    public function read(ApiCaller $caller): array
    {
        if (! $caller->may(ApiAbility::StructureWrite)) {
            $caller->need(ApiAbility::ContentRead);
        }

        return [
            'types' => array_values(array_map($this->typeShape(...), array_filter($this->types->all(), fn (ContentType $type): bool => $type->key !== CoreTypes::REGION))),
            'taxonomies' => array_map($this->taxonomyShape(...), $this->taxonomies->all()),
        ];
    }

    /**
     * A choice field's choices as they are set, without the empty one the
     * form adds for "none"; null for a field of another kind.
     *
     * @return list<array{value: string, label: string}>|null
     */
    private static function choices(Field $field): ?array
    {
        $choices = [];

        foreach ($field->options as $value => $label) {
            if ((string) $value !== '') {
                $choices[] = ['value' => (string) $value, 'label' => $label];
            }
        }

        return $choices === [] ? null : $choices;
    }

    /**
     * Adds a content type.
     *
     * @param  array<array-key, mixed>  $given  `key`, `singular`, `plural` and `segment` at least
     *
     * @return array<string, mixed>
     */
    public function createType(ApiCaller $caller, array $given): array
    {
        $caller->need(ApiAbility::StructureWrite);
        self::known($given, ['key', ...self::TYPE]);
        $definition = self::reads('key', fn (): TypeDefinition => TypeDefinition::fromArray([
            ...(new TypeDefinition('', '', '', '', supports: ['seo', 'excerpt', 'featured_image']))->toArray(), ...$given,
        ]));
        $this->run($caller, fn (): mixed => app(CreateType::class)->execute(new CreateTypeInput($definition, $caller->personId)));
        $this->changes->made($caller, ChangeKind::TypeCreated, $definition->key, $definition->singular, []);

        return $this->typeNow($definition->key);
    }

    /**
     * Changes what is given of a type made in the admin, and leaves the rest.
     *
     * @param  array<array-key, mixed>  $given
     *
     * @return array<string, mixed>
     */
    public function updateType(ApiCaller $caller, string $key, array $given): array
    {
        $caller->need(ApiAbility::StructureWrite);
        self::known($given, self::TYPE);
        $current = $this->type($key)->stored ? $this->storedTypes->find($key) : null;
        // One declared by code has nothing stored to change; the Operation says so.
        $definition = $current === null
            ? new TypeDefinition($key, '', '', '')
            : self::reads('type', fn (): TypeDefinition => TypeDefinition::fromArray([...$current->toArray(), ...$given]));
        $names = array_map(strval(...), array_keys($given));
        $was = $this->madeType($key, $names);
        $this->run($caller, fn (): mixed => app(UpdateType::class)->execute(new UpdateTypeInput($definition, $caller->personId)));
        $this->changes->made($caller, ChangeKind::TypeChanged, $key, $definition->singular, ['before' => $was, 'after' => $this->madeType($key, $names)]);

        return $this->typeNow($key);
    }

    /**
     * Deletes a type made in the admin: only one with no items, as for a person.
     *
     * @return array{key: string, deleted: true}
     */
    public function deleteType(ApiCaller $caller, string $key): array
    {
        $caller->need(ApiAbility::StructureWrite);
        $name = $this->type($key)->singular;
        $this->run($caller, fn (): mixed => app(DeleteType::class)->execute(new DeleteTypeInput($key, $caller->personId)));
        $this->changes->made($caller, ChangeKind::TypeDeleted, $key, $name);

        return ['key' => $key, 'deleted' => true];
    }

    /**
     * Adds a field to a type, after those it has.
     *
     * @param  array<array-key, mixed>  $given  `handle`, `label` and `kind` at least
     *
     * @return array<string, mixed> the type as it is now
     */
    public function addField(ApiCaller $caller, string $type, array $given): array
    {
        $caller->need(ApiAbility::StructureWrite);
        $this->type($type);
        self::known($given, self::FIELD);
        $definition = self::field($type, $given);
        $this->run($caller, fn (): mixed => app(AddField::class)->execute(new AddFieldInput($type, $definition, $caller->personId)));
        $this->noteField($caller, ChangeKind::FieldAdded, $type, $definition);

        return $this->typeNow($type);
    }

    /**
     * Changes what is given of a field the site made, and leaves the rest.
     *
     * @param  array<array-key, mixed>  $given
     *
     * @return array<string, mixed>
     */
    public function updateField(ApiCaller $caller, string $type, string $handle, array $given): array
    {
        $caller->need(ApiAbility::StructureWrite);
        self::known($given, self::FIELD);
        $field = $this->storedField($type, $handle, removed: false);
        $definition = self::field($type, [...self::asGiven($field), ...$given]);
        $this->run($caller, fn (): mixed => app(UpdateField::class)->execute(new UpdateFieldInput($type, $field->key, $definition, $caller->personId)));
        $this->noteField($caller, ChangeKind::FieldChanged, $type, $definition, [
            'before' => array_intersect_key(self::asGiven($field), $given),
            'after' => $this->madeField($type, $definition->handle, array_map(strval(...), array_keys($given))),
        ]);

        return $this->typeNow($type);
    }

    /**
     * Takes a field off a type. What was written in it is kept, and
     * restoreField() brings it back.
     *
     * @return array<string, mixed>
     */
    public function removeField(ApiCaller $caller, string $type, string $handle): array
    {
        $caller->need(ApiAbility::StructureWrite);
        $field = $this->storedField($type, $handle, removed: false);
        $this->run($caller, fn (): mixed => app(RemoveField::class)->execute(new RemoveFieldInput($type, $field->key, $caller->personId)));
        $this->noteField($caller, ChangeKind::FieldRemoved, $type, $field);

        return $this->typeNow($type);
    }

    /**
     * Brings a removed field back, with what was written in it.
     *
     * @return array<string, mixed>
     */
    public function restoreField(ApiCaller $caller, string $type, string $handle): array
    {
        $caller->need(ApiAbility::StructureWrite);
        $field = $this->storedField($type, $handle, removed: true);
        $this->run($caller, fn (): mixed => app(RestoreField::class)->execute(new RestoreFieldInput($type, $field->key, $caller->personId)));
        $this->noteField($caller, ChangeKind::FieldRestored, $type, $field);

        return $this->typeNow($type);
    }

    /**
     * Adds a taxonomy, used by the types named in `types`.
     *
     * @param  array<array-key, mixed>  $given  `key`, `singular`, `plural` and `segment` at least
     *
     * @return array<string, mixed>
     */
    public function createTaxonomy(ApiCaller $caller, array $given): array
    {
        $caller->need(ApiAbility::StructureWrite);
        self::known($given, ['key', 'base', ...self::TAXONOMY]);
        $types = $this->typeKeys($given['types'] ?? []);
        unset($given['types']);
        $definition = self::reads('key', fn (): TaxonomyDefinition => TaxonomyDefinition::fromArray([
            ...(new TaxonomyDefinition('', '', '', ''))->toArray(),
            // Its archives' addresses begin with its segment, unless it says another.
            'base' => ($given['public'] ?? true) === true ? ($given['segment'] ?? null) : null,
            ...$given,
        ]));
        $this->run($caller, fn (): mixed => app(CreateTaxonomy::class)->execute(new CreateTaxonomyInput($definition, $types, $caller->personId)));
        $this->changes->made($caller, ChangeKind::TaxonomyCreated, $definition->key, $definition->plural, []);

        return $this->taxonomyNow($definition->key);
    }

    /**
     * Changes what is given of a taxonomy made in the admin, and leaves the
     * rest. `types` is every type that is to use it.
     *
     * @param  array<array-key, mixed>  $given
     *
     * @return array<string, mixed>
     */
    public function updateTaxonomy(ApiCaller $caller, string $key, array $given): array
    {
        $caller->need(ApiAbility::StructureWrite);
        self::known($given, self::TAXONOMY);
        $current = $this->taxonomy($key)->stored ? $this->storedTaxonomies->find($key) : null;
        $names = array_map(strval(...), array_keys($given));
        $was = $this->madeTaxonomy($key, $names);
        $types = array_key_exists('types', $given) ? $this->typeKeys($given['types']) : $this->usedBy($key);
        unset($given['types']);
        $definition = $current === null
            ? new TaxonomyDefinition($key, '', '', '')
            : self::reads('taxonomy', fn (): TaxonomyDefinition => TaxonomyDefinition::fromArray([...$current->toArray(), ...$given]));
        $this->run($caller, fn (): mixed => app(UpdateTaxonomy::class)->execute(new UpdateTaxonomyInput($definition, $types, $caller->personId)));
        $this->changes->made($caller, ChangeKind::TaxonomyChanged, $key, $definition->plural, ['before' => $was, 'after' => $this->madeTaxonomy($key, $names)]);

        return $this->taxonomyNow($key);
    }

    /**
     * Deletes a taxonomy made in the admin, under the rules a person meets.
     *
     * @return array{key: string, deleted: true}
     */
    public function deleteTaxonomy(ApiCaller $caller, string $key): array
    {
        $caller->need(ApiAbility::StructureWrite);
        $name = $this->taxonomy($key)->plural;
        $this->run($caller, fn (): mixed => app(DeleteTaxonomy::class)->execute(new DeleteTaxonomyInput($key, $caller->personId)));
        $this->changes->made($caller, ChangeKind::TaxonomyDeleted, $key, $name);

        return ['key' => $key, 'deleted' => true];
    }

    /**
     * These parts of a type made in the admin, as updateType() takes them; null when there is none.
     *
     * @param  list<string>  $names
     *
     * @return array<string, mixed>|null
     */
    public function madeType(string $key, array $names): ?array
    {
        $this->types->refreshStored();
        $type = $this->storedTypes->find($key);

        return $type === null ? null : array_intersect_key($type->toArray(), array_flip($names));
    }

    /**
     * These parts of a field the site made, as updateField() takes them; null when there is none in use.
     *
     * @param  list<string>  $names
     *
     * @return array<string, mixed>|null
     */
    public function madeField(string $type, string $handle, array $names): ?array
    {
        $this->fields->refreshStored();
        $field = array_find($this->storedFields->forType($type), fn (FieldDefinition $field): bool => $field->handle === $handle && $field->removedAt === null);

        return $field === null ? null : array_intersect_key(self::asGiven($field), array_flip($names));
    }

    /**
     * These parts of a taxonomy made in the admin, as updateTaxonomy() takes them; null when there is none.
     *
     * @param  list<string>  $names
     *
     * @return array<string, mixed>|null
     */
    public function madeTaxonomy(string $key, array $names): ?array
    {
        $this->types->refreshStored();
        $taxonomy = $this->storedTaxonomies->find($key);

        return $taxonomy === null ? null : array_intersect_key([...$taxonomy->toArray(), 'types' => $this->usedBy($key)], array_flip($names));
    }

    /**
     * A field by the names a tool gives its parts.
     *
     * @return array<string, mixed>
     */
    private static function asGiven(FieldDefinition $field): array
    {
        return [...array_diff_key($field->toArray(), ['key' => 1, 'type' => 1, 'fieldType' => 1]), 'kind' => $field->fieldType];
    }

    /**
     * @param  array<string, mixed>  $undo
     */
    private function noteField(ApiCaller $caller, ChangeKind $kind, string $type, FieldDefinition $field, array $undo = []): void
    {
        $this->changes->made($caller, $kind, $field->handle, $field->label, ['type' => $type, ...$undo], [$this->type($type)->plural]);
    }

    /**
     * @return array<string, mixed>
     */
    private function typeShape(ContentType $type): array
    {
        return [
            'key' => $type->key,
            'singular' => $type->singular,
            'plural' => $type->plural,
            'segment' => $type->segment,
            'icon' => $type->icon,
            'public' => $type->public,
            'archive' => $type->archive,
            'searchable' => $type->searchable,
            'single' => $type->single,
            'nested' => $type->hierarchical,
            'taxonomies' => $type->taxonomies,
            'supports' => $type->supports,
            'comments' => $type->comments === null ? null : mb_strtolower($type->comments->name),
            // Whether it was made in the admin, and so can be changed here.
            'editable' => $type->stored,
            'fields' => array_map(fn (Field $field): array => [
                'handle' => $field->handle,
                'label' => $field->label,
                'help' => $field->description,
                'kind' => $field->type->name(),
                'required' => $field->required,
                'choices' => self::choices($field),
                'search' => $field->search,
                'filterable' => $field->filterable,
                'show' => $field->show->value,
                'editable' => $field->stored,
            ], $this->fields->forType($type->key)),
            'removed_fields' => array_values(array_map(
                fn (FieldDefinition $field): string => $field->handle,
                array_filter($this->storedFields->forType($type->key), fn (FieldDefinition $field): bool => $field->removedAt !== null),
            )),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function taxonomyShape(Taxonomy $taxonomy): array
    {
        return [
            'key' => $taxonomy->key,
            'singular' => $taxonomy->singular,
            'plural' => $taxonomy->plural,
            'segment' => $taxonomy->segment,
            'icon' => $taxonomy->icon,
            'hierarchical' => $taxonomy->hierarchical,
            'public' => $taxonomy->public,
            'types' => $this->usedBy($taxonomy->key),
            'editable' => $taxonomy->stored,
        ];
    }

    /**
     * @return list<string>
     */
    private function usedBy(string $taxonomy): array
    {
        return array_values(array_map(fn (ContentType $type): string => $type->key, array_filter($this->types->all(), fn (ContentType $type): bool => in_array($taxonomy, $type->taxonomies, true))));
    }

    /**
     * @return array<string, mixed>
     */
    private function typeNow(string $key): array
    {
        $this->types->refreshStored();
        $this->fields->refreshStored();

        return $this->typeShape($this->types->get($key));
    }

    /**
     * @return array<string, mixed>
     */
    private function taxonomyNow(string $key): array
    {
        $this->types->refreshStored();

        return $this->taxonomyShape($this->taxonomies->get($key));
    }

    private function type(string $key): ContentType
    {
        if ($key === CoreTypes::REGION || ! $this->types->has($key)) {
            throw ManageApiProblem::notFound(__('This site has no content type :type.', ['type' => $key]));
        }

        return $this->types->get($key);
    }

    private function taxonomy(string $key): Taxonomy
    {
        if (! $this->taxonomies->has($key)) {
            throw ManageApiProblem::notFound(ManageApiWords::noTaxonomy($key));
        }

        return $this->taxonomies->get($key);
    }

    /** A field of the type that the site made, by its handle, in use or removed. */
    private function storedField(string $type, string $handle, bool $removed): FieldDefinition
    {
        $this->type($type);
        $field = array_find($this->storedFields->forType($type), fn (FieldDefinition $field): bool => $field->handle === $handle && ($field->removedAt !== null) === $removed);

        if ($field !== null) {
            return $field;
        }

        if (! $removed && array_any($this->fields->forType($type), fn (Field $own): bool => $own->handle === $handle)) {
            throw ManageApiProblem::invalid(['field' => __('The field :handle is part of Teme or a plugin, so it can’t be changed.', ['handle' => $handle])]);
        }

        throw ManageApiProblem::notFound(__('A :type has no field :handle.', ['type' => $type, 'handle' => $handle]));
    }

    /**
     * @param  array<array-key, mixed>  $given
     */
    private static function field(string $type, array $given): FieldDefinition
    {
        if (array_key_exists('kind', $given)) {
            $given['fieldType'] = $given['kind'];
            unset($given['kind']);
        } else {
            throw ManageApiProblem::invalid(['kind' => __('kind must be a kind of field, such as text, number or select.')]);
        }

        return self::reads('field', fn (): FieldDefinition => FieldDefinition::fromArray([...$given, 'type' => $type]));
    }

    /**
     * @return list<string>
     */
    private function typeKeys(mixed $types): array
    {
        if (! is_array($types) || array_any($types, fn (mixed $type): bool => ! is_string($type) || $type === CoreTypes::REGION || ! $this->types->has($type))) {
            throw ManageApiProblem::invalid(['types' => __('types must list content types of this site.')]);
        }

        return array_values(array_unique($types));
    }

    /**
     * Refuses a name that isn't one a tool may set, so nothing sent is passed over in silence.
     *
     * @param  array<array-key, mixed>  $given
     * @param  list<string>  $names
     */
    private static function known(array $given, array $names): void
    {
        $unknown = array_values(array_diff(array_map(strval(...), array_keys($given)), $names));

        if ($unknown !== []) {
            throw ManageApiProblem::invalid(array_fill_keys($unknown, __('This can’t be set here. What can: :names.', ['names' => implode(', ', $names)])));
        }

        if ($given === []) {
            throw ManageApiProblem::invalid([$names[0] => __('Name what to set. What can be: :names.', ['names' => implode(', ', $names)])]);
        }
    }

    /**
     * Reads a definition, its problems answered as the request's.
     *
     * @template T
     *
     * @param  Closure(): T  $read
     *
     * @return T
     */
    private static function reads(string $name, Closure $read): mixed
    {
        try {
            return $read();
        } catch (InvalidArgumentException $wrong) {
            throw ManageApiProblem::invalid([$name => $wrong->getMessage()]);
        }
    }

    /**
     * @param  Closure(): mixed  $does
     */
    private function run(ApiCaller $caller, Closure $does): void
    {
        $this->changes->ready($caller);

        try {
            $does();
        } catch (Throwable $refusal) {
            throw ManageApiProblem::fromRefusal($refusal);
        }
    }
}
