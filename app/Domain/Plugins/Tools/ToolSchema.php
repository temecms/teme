<?php

/**
 * The small part of JSON Schema a plugin's tool describes its input and
 * output with, which Teme checks itself (issue 785): an object of strings,
 * integers, numbers, booleans and enums, and lists of those.
 *
 * @package Teme
 * @since   1.17.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Plugins\Tools;

/**
 * Checks a tool's schema when its manifest is read, and a value against it
 * when the tool is called: extra properties are always refused, whatever
 * the schema says, and text and lists without a limit of their own get one.
 * Holds nothing.
 */
final class ToolSchema
{
    /** The scalar types a property may take. */
    public const array SCALARS = ['string', 'integer', 'number', 'boolean'];

    /** The keys the top of a schema may hold. */
    private const array TOP_KEYS = ['type', 'properties', 'required', 'additionalProperties', 'title', 'description'];

    /** The keys a property may hold. */
    private const array PROPERTY_KEYS = ['type', 'enum', 'items', 'minLength', 'maxLength', 'minimum', 'maximum', 'maxItems', 'title', 'description'];

    /** The most characters text may hold when its property names no maxLength. */
    public const int MOST_TEXT = 10_000;

    /** The most items a list may hold when its property names no maxItems. */
    public const int MOST_ITEMS = 100;

    /** A property's name. */
    public const string NAME = '/^[A-Za-z_][A-Za-z0-9_]{0,63}$/D';

    /**
     * Why the schema can't be used, or nothing when it can.
     *
     * @param  string  $where  input or output, which the sentences name
     *
     * @return list<string>
     */
    public static function errors(mixed $schema, string $where): array
    {
        if (! is_array($schema) || (array_is_list($schema) && $schema !== []) || ($schema['type'] ?? null) !== 'object') {
            return [__('A tool’s :where is a schema of type object.', ['where' => $where])];
        }

        $errors = [];

        foreach (array_keys($schema) as $key) {
            if (! in_array($key, self::TOP_KEYS, true)) {
                $errors[] = __('A tool’s :where schema can’t have :key.', ['where' => $where, 'key' => (string) $key]);
            }
        }

        if (array_key_exists('additionalProperties', $schema) && $schema['additionalProperties'] !== false) {
            $errors[] = __('A tool’s :where schema always refuses extra properties, so additionalProperties can only be false.', ['where' => $where]);
        }

        $properties = $schema['properties'] ?? [];

        if (! is_array($properties) || (array_is_list($properties) && $properties !== [])) {
            return [...$errors, __('A tool’s :where schema lists its properties by name.', ['where' => $where])];
        }

        foreach ($properties as $name => $property) {
            if (preg_match(self::NAME, (string) $name) !== 1) {
                $errors[] = __('A tool’s :where property name must be 1 to 64 letters, digits and underscores.', ['where' => $where]);

                continue;
            }

            array_push($errors, ...self::propertyErrors($property, $where.'.'.$name, true));
        }

        $required = $schema['required'] ?? [];

        if (! is_array($required) || ! array_is_list($required) || array_any($required, fn (mixed $name): bool => ! is_string($name) || ! array_key_exists($name, $properties))) {
            $errors[] = __('A tool’s :where schema may require only properties it names.', ['where' => $where]);
        }

        return $errors;
    }

    /**
     * Why one property can't be used: a scalar, an enum, or, at the top, a
     * list of either.
     *
     * @return list<string>
     */
    private static function propertyErrors(mixed $property, string $where, bool $mayBeList): array
    {
        if (! is_array($property) || (array_is_list($property) && $property !== [])) {
            return [__(':where must be a schema.', ['where' => $where])];
        }

        $errors = [];

        foreach (array_keys($property) as $key) {
            if (! in_array($key, self::PROPERTY_KEYS, true)) {
                $errors[] = __(':where can’t have :key.', ['where' => $where, 'key' => (string) $key]);
            }
        }

        $type = $property['type'] ?? null;

        if ($type === 'array') {
            if (! $mayBeList) {
                return [...$errors, __(':where can’t be a list of lists.', ['where' => $where])];
            }

            if (array_key_exists('maxItems', $property) && (! is_int($property['maxItems']) || $property['maxItems'] < 1)) {
                $errors[] = __(':where’s maxItems must be a whole number of at least 1.', ['where' => $where]);
            }

            if (array_intersect(array_keys($property), ['enum', 'minLength', 'maxLength', 'minimum', 'maximum']) !== []) {
                $errors[] = __(':where is a list: its items say what each holds.', ['where' => $where]);
            }

            return [...$errors, ...self::propertyErrors($property['items'] ?? null, $where.'[]', false)];
        }

        if (array_key_exists('items', $property) || array_key_exists('maxItems', $property)) {
            $errors[] = __(':where isn’t a list, so it has no items or maxItems.', ['where' => $where]);
        }

        if (array_key_exists('enum', $property)) {
            $enum = $property['enum'];

            if (! is_array($enum) || ! array_is_list($enum) || $enum === [] || array_any($enum, fn (mixed $value): bool => ! is_string($value) && ! is_int($value)) || count(array_unique($enum, SORT_REGULAR)) !== count($enum)) {
                $errors[] = __(':where’s enum lists different strings or whole numbers.', ['where' => $where]);
            }

            if ($type !== null && ! in_array($type, ['string', 'integer'], true)) {
                $errors[] = __(':where’s enum goes with type string or integer, or none.', ['where' => $where]);
            }

            if (is_array($enum) && (($type === 'string' && array_any($enum, fn (mixed $value): bool => ! is_string($value))) || ($type === 'integer' && array_any($enum, fn (mixed $value): bool => ! is_int($value))))) {
                $errors[] = __(':where’s enum must hold only values of its type.', ['where' => $where]);
            }
        } elseif (! in_array($type, self::SCALARS, true)) {
            return [...$errors, __(':where must be of type string, integer, number, boolean or array, or an enum.', ['where' => $where])];
        }

        foreach (['minLength', 'maxLength'] as $bound) {
            if (array_key_exists($bound, $property) && ($type !== 'string' || ! is_int($property[$bound]) || $property[$bound] < 0)) {
                $errors[] = __(':where’s :bound goes with type string and is a whole number.', ['where' => $where, 'bound' => $bound]);
            }
        }

        foreach (['minimum', 'maximum'] as $bound) {
            if (array_key_exists($bound, $property) && (! in_array($type, ['integer', 'number'], true) || (! is_int($property[$bound]) && ! is_float($property[$bound])))) {
                $errors[] = __(':where’s :bound goes with type integer or number and is a number.', ['where' => $where, 'bound' => $bound]);
            }
        }

        if (is_int($property['minLength'] ?? null) && is_int($property['maxLength'] ?? null) && $property['minLength'] > $property['maxLength']) {
            $errors[] = __(':where’s minLength is more than its maxLength.', ['where' => $where]);
        }

        $minimum = $property['minimum'] ?? null;
        $maximum = $property['maximum'] ?? null;

        if ((is_int($minimum) || is_float($minimum)) && (is_int($maximum) || is_float($maximum)) && $minimum > $maximum) {
            $errors[] = __(':where’s minimum is more than its maximum.', ['where' => $where]);
        }

        return $errors;
    }

    /**
     * Why the value doesn't match the schema, by the field's path under
     * $prefix, such as `input.title`; nothing when it matches.
     *
     * @param  array<string, mixed>  $schema  a schema errors() accepted
     *
     * @return array<string, string>
     */
    public static function check(array $schema, mixed $value, string $prefix): array
    {
        if (! is_array($value) || (array_is_list($value) && $value !== [])) {
            return [$prefix => __(':field must be an object.', ['field' => $prefix])];
        }

        /** @var array<string, array<string, mixed>> $properties */
        $properties = is_array($schema['properties'] ?? null) ? $schema['properties'] : [];
        $refused = [];

        foreach ($value as $name => $given) {
            if (! array_key_exists((string) $name, $properties)) {
                $refused[$prefix.'.'.$name] = __(':field isn’t asked for.', ['field' => $prefix.'.'.$name]);
            }
        }

        foreach ((array) ($schema['required'] ?? []) as $name) {
            if (! array_key_exists((string) $name, $value)) {
                $refused[$prefix.'.'.$name] = __(':field is required.', ['field' => $prefix.'.'.$name]);
            }
        }

        foreach ($properties as $name => $property) {
            if (! array_key_exists($name, $value)) {
                continue;
            }

            $why = self::valueProblem($property, $value[$name], $prefix.'.'.$name);

            if ($why !== null) {
                $refused[$why[0]] = $why[1];
            }
        }

        return $refused;
    }

    /**
     * The field and why, when one value doesn't match its property.
     *
     * @param  array<string, mixed>  $property
     *
     * @return array{0: string, 1: string}|null
     */
    private static function valueProblem(array $property, mixed $value, string $field): ?array
    {
        if (($property['type'] ?? null) === 'array') {
            if (! is_array($value) || ! array_is_list($value)) {
                return [$field, __(':field must be a list.', ['field' => $field])];
            }

            $most = is_int($property['maxItems'] ?? null) ? $property['maxItems'] : self::MOST_ITEMS;

            if (count($value) > $most) {
                return [$field, __(':field may hold at most :count items.', ['field' => $field, 'count' => $most])];
            }

            /** @var array<string, mixed> $items */
            $items = is_array($property['items'] ?? null) ? $property['items'] : [];

            foreach ($value as $index => $item) {
                $why = self::valueProblem($items, $item, $field.'.'.$index);

                if ($why !== null) {
                    return $why;
                }
            }

            return null;
        }

        if (array_key_exists('enum', $property)) {
            return in_array($value, (array) $property['enum'], true) ? null : [$field, __(':field must be one of: :values.', ['field' => $field, 'values' => implode(', ', array_map(strval(...), (array) $property['enum']))])];
        }

        return match ($property['type'] ?? null) {
            'string' => self::stringProblem($property, $value, $field),
            'integer' => is_int($value) ? self::rangeProblem($property, $value, $field) : [$field, __(':field must be a whole number.', ['field' => $field])],
            'number' => is_int($value) || is_float($value) ? self::rangeProblem($property, $value, $field) : [$field, __(':field must be a number.', ['field' => $field])],
            'boolean' => is_bool($value) ? null : [$field, __(':field must be true or false.', ['field' => $field])],
            default => [$field, __(':field can’t be checked.', ['field' => $field])],
        };
    }

    /**
     * @param  array<string, mixed>  $property
     *
     * @return array{0: string, 1: string}|null
     */
    private static function stringProblem(array $property, mixed $value, string $field): ?array
    {
        if (! is_string($value)) {
            return [$field, __(':field must be text.', ['field' => $field])];
        }

        if (is_int($property['minLength'] ?? null) && mb_strlen($value) < $property['minLength']) {
            return [$field, __(':field must be at least :count characters.', ['field' => $field, 'count' => $property['minLength']])];
        }

        $most = is_int($property['maxLength'] ?? null) ? $property['maxLength'] : self::MOST_TEXT;

        if (mb_strlen($value) > $most) {
            return [$field, __(':field may be at most :count characters.', ['field' => $field, 'count' => $most])];
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $property
     *
     * @return array{0: string, 1: string}|null
     */
    private static function rangeProblem(array $property, int|float $value, string $field): ?array
    {
        $minimum = $property['minimum'] ?? null;
        $maximum = $property['maximum'] ?? null;

        if ((is_int($minimum) || is_float($minimum)) && $value < $minimum) {
            return [$field, __(':field must be at least :minimum.', ['field' => $field, 'minimum' => $minimum])];
        }

        if ((is_int($maximum) || is_float($maximum)) && $value > $maximum) {
            return [$field, __(':field may be at most :maximum.', ['field' => $field, 'maximum' => $maximum])];
        }

        return null;
    }

    /**
     * The schema as a caller reads it: what was declared, with
     * additionalProperties false said out loud.
     *
     * @param  array<string, mixed>  $schema
     *
     * @return array<string, mixed>
     */
    public static function published(array $schema): array
    {
        return [...$schema, 'properties' => (object) ($schema['properties'] ?? []), 'additionalProperties' => false];
    }
}
