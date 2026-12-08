<?php

/**
 * The visible fields a comment-check plugin adds to the comment form
 * (docs/guides/developers/plugins/comment-check.md): a checkbox or a short
 * text, each with its label and whether it must be filled in. Checked when
 * the manifest is read; core draws them and the check is given their values
 * as signals.
 *
 * @package Teme
 * @since   1.20.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Comments\Checks;

use App\Domain\Plugins\Manifest;
use App\Domain\Plugins\Slots\PluginSlots;
use Teme\Contracts\Plugins\Capability;

/**
 * Up to two visible fields a comment-check plugin declares in its manifest under `commentFields`, read back only after
 * the manifest's own checks have passed again. The one hidden field is `commentField`, in CommentField.
 */
final class CommentFields
{
    /** The most fields a plugin may add. */
    public const int MOST = 2;

    /** The kinds a field may take. */
    public const array KINDS = ['checkbox', 'text'];

    /** The longest label, in characters. */
    public const int MOST_LABEL = 100;

    /** The longest text a text field takes, in characters. */
    public const int MOST_TEXT = 200;

    /**
     * The declared fields, or an empty list when the manifest declares none or they aren't well formed (the validator refused them first).
     *
     * @return list<array{name: string, kind: string, label: string, required: bool}>
     */
    public static function of(?Manifest $manifest): array
    {
        $declared = $manifest?->contributes()['commentFields'] ?? null;

        if (! is_array($declared) || ! array_is_list($declared) || $declared === [] || count($declared) > self::MOST) {
            return [];
        }

        $fields = [];
        $hidden = CommentField::of($manifest)['name'] ?? null;

        foreach ($declared as $field) {
            // Checked again here, as the manifest on disk may have changed since it was validated.
            if (! is_array($field) || self::problem($field, array_column($fields, 'name'), $hidden) !== null) {
                return [];
            }

            $fields[] = ['name' => (string) $field['name'], 'kind' => (string) $field['kind'], 'label' => trim((string) $field['label']), 'required' => ($field['required'] ?? false) === true];
        }

        return $fields;
    }

    /**
     * Why the declared fields can't be used, or nothing when they can. They go only with the comment-check slot,
     * since only that check is given their values; the capability is checked only when the capabilities are given.
     *
     * @param  array<array-key, mixed>  $contributes
     * @param  list<string>|null  $capabilities
     *
     * @return list<string>
     */
    public static function errors(array $contributes, ?array $capabilities): array
    {
        if (! array_key_exists('commentFields', $contributes)) {
            return [];
        }

        $declared = $contributes['commentFields'];

        if (! is_array($declared) || ! array_is_list($declared) || $declared === [] || count($declared) > self::MOST) {
            return [__('Its commentFields must be a list of one or two fields.')];
        }

        $errors = [];
        $names = [];
        $hidden = is_array($contributes['commentField'] ?? null) && is_string($contributes['commentField']['name'] ?? null) ? $contributes['commentField']['name'] : null;

        foreach ($declared as $field) {
            $problem = is_array($field) ? self::problem($field, $names, $hidden) : __('Each comment field must be an object of a name, a kind, a label and, optionally, required.');

            if ($problem !== null) {
                $errors[] = $problem;
            }

            if (is_array($field) && is_string($field['name'] ?? null)) {
                $names[] = $field['name'];
            }
        }

        $provides = is_array($contributes['provides'] ?? null) ? $contributes['provides'] : [];

        if (! in_array(PluginSlots::COMMENT_CHECK, $provides, true)) {
            $errors[] = __('Comment fields go only with the comment check slot, which is where their values are read.');
        }

        if ($capabilities !== null && ! in_array(Capability::CommentsCheck->value, $capabilities, true)) {
            $errors[] = __('It adds comment fields, but the plugin doesn’t ask for :capability.', ['capability' => Capability::CommentsCheck->value]);
        }

        return $errors;
    }

    /**
     * The sentence for what is wrong with one declared field, or null when it is well formed.
     *
     * @param  array<array-key, mixed>  $field
     * @param  list<string>  $taken  the names already used by earlier fields
     */
    private static function problem(array $field, array $taken, ?string $hidden): ?string
    {
        if (array_diff(array_keys($field), ['name', 'kind', 'label', 'required']) !== []) {
            return __('Each comment field must be an object of a name, a kind, a label and, optionally, required.');
        }

        $name = $field['name'] ?? null;

        if (! is_string($name) || preg_match(CommentField::NAME, $name) !== 1 || in_array($name, CommentField::RESERVED, true)) {
            return __('A comment field’s name must be 3 to 40 lowercase letters, digits or hyphens, starting with a letter, and not one core’s comment form uses.');
        }

        if (in_array($name, $taken, true) || $name === $hidden) {
            return __('Two comment fields can’t share the name “:name”.', ['name' => $name]);
        }

        if (! is_string($field['kind'] ?? null) || ! in_array($field['kind'], self::KINDS, true)) {
            return __('A comment field’s kind must be checkbox or text.');
        }

        $label = $field['label'] ?? null;

        if (! is_string($label) || trim($label) === '' || mb_strlen($label) > self::MOST_LABEL) {
            return __('A comment field needs a label of 1 to :most characters.', ['most' => self::MOST_LABEL]);
        }

        if (array_key_exists('required', $field) && ! is_bool($field['required'])) {
            return __('A comment field’s required must be true or false.');
        }

        return null;
    }
}
