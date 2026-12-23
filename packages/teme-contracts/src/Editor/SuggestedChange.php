<?php

/**
 * The changes core knows how to check, show and apply in the editor: the
 * title, a scalar field, terms, an internal link on a phrase, or a whole
 * document shown as a proposal.
 *
 * @package Teme
 * @since   1.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\Contracts\Editor;

use InvalidArgumentException;

/**
 * The changes core knows how to check, show and apply in the editor: the
 * title, a scalar field, terms, an internal link on a phrase, or a whole
 * document shown as a proposal. Made only by its named constructors.
 *
 * @since 1.0.0
 */
final readonly class SuggestedChange
{
    /** A new title. @since 1.0.0 */
    public const string TITLE = 'title';

    /** A scalar field's new value. @since 1.0.0 */
    public const string FIELD = 'field';

    /** Terms to add. @since 1.0.0 */
    public const string TERMS = 'terms';

    /** An internal link on a phrase. @since 1.0.0 */
    public const string LINK = 'link';

    /** A whole document, as a proposal. @since 1.0.0 */
    public const string BODY = 'body';

    /**
     * @param  array<string, mixed>  $values  what the kind needs, as its constructor names them
     */
    private function __construct(
        public string $kind,
        public array $values,
    ) {}

    /**
     * A new title, 1 to 512 characters.
     *
     * @throws InvalidArgumentException for an empty or over-long title
     *
     * @since 1.0.0
     */
    public static function title(string $title): self
    {
        if (trim($title) === '' || mb_strlen($title) > 512) {
            throw new InvalidArgumentException('A suggested title must be 1 to 512 characters.');
        }

        return new self(self::TITLE, ['title' => $title]);
    }

    /**
     * A new value for one of the type's scalar fields, by its handle.
     *
     * @throws InvalidArgumentException for a handle that isn't one, or text over 2,000 characters
     *
     * @since 1.0.0
     */
    public static function field(string $handle, string|int|float|bool|null $value): self
    {
        if (preg_match('/^[a-z][a-z0-9_]{0,63}$/D', $handle) !== 1) {
            throw new InvalidArgumentException('A field’s handle must be lower-case letters, digits and underscores, starting with a letter.');
        }

        if (is_string($value) && mb_strlen($value) > 2_000) {
            throw new InvalidArgumentException('A suggested field value may be at most 2,000 characters.');
        }

        return new self(self::FIELD, ['handle' => $handle, 'value' => $value]);
    }

    /**
     * Terms of one taxonomy to add to the item, by slug or name, 1 to 10.
     *
     * @param  list<string>  $slugsOrNames
     *
     * @throws InvalidArgumentException for an empty taxonomy or list, or a term that is empty or over 200 characters
     *
     * @since 1.0.0
     */
    public static function terms(string $taxonomy, array $slugsOrNames): self
    {
        if (preg_match('/^[a-z][a-z0-9_]{0,31}$/D', $taxonomy) !== 1) {
            throw new InvalidArgumentException('A taxonomy’s key must be lower-case letters, digits and underscores, starting with a letter.');
        }

        if ($slugsOrNames === [] || count($slugsOrNames) > 10) {
            throw new InvalidArgumentException('Suggest 1 to 10 terms at a time.');
        }

        foreach ($slugsOrNames as $term) {
            if (trim($term) === '' || mb_strlen($term) > 200) {
                throw new InvalidArgumentException('A suggested term must be 1 to 200 characters.');
            }
        }

        return new self(self::TERMS, ['taxonomy' => $taxonomy, 'terms' => array_values(array_unique($slugsOrNames))]);
    }

    /**
     * An internal link to another item on the nth plain-text match of a
     * phrase, stored by the item's ID; the address is made when the page
     * is drawn.
     *
     * Give the sentence the match is in as $context: unsaved typing can
     * move the nth match into another sentence, and core then links the
     * match in yours, or refuses the suggestion when your sentence is gone.
     *
<<<<<<< HEAD
     * @param  string|null  $context  the words around the match, from one paragraph, as they stand in the article; since 1.26.0
=======
     * With $adjustable the person may make the link's words fewer or more,
     * within that sentence, before using it.
>>>>>>> fix/2.6.0
     *
     * @param  string|null  $context  the words around the match, from one paragraph, as they stand in the article; since 1.26.0
     * @param  bool  $adjustable  whether the person may change how many of the sentence's words are linked; needs $context. @since next
     *
     * @throws InvalidArgumentException for an empty or over-long phrase, an empty ID, an occurrence outside 1 to 50, or a context that doesn't hold the phrase or is over 1,000 characters, or an adjustable link with no context
     *
     * @since 1.0.0
     */
    public static function link(string $phrase, string $itemId, int $occurrence = 1, ?string $context = null, bool $adjustable = false): self
    {
        if (trim($phrase) === '' || mb_strlen($phrase) > 200) {
            throw new InvalidArgumentException('A linked phrase must be 1 to 200 characters.');
        }

        if ($itemId === '' || strlen($itemId) > 64) {
            throw new InvalidArgumentException('A link needs the ID of the item it leads to.');
        }

        if ($occurrence < 1 || $occurrence > 50) {
            throw new InvalidArgumentException('A link’s occurrence must be from 1 to 50.');
        }

        if ($context !== null && (mb_strlen($context) > 1_000 || mb_stripos($context, $phrase) === false)) {
            throw new InvalidArgumentException('A link’s context must hold the phrase, in at most 1,000 characters.');
        }

        if ($adjustable && $context === null) {
            throw new InvalidArgumentException('A link whose words may be changed needs its sentence.');
        }

        return new self(self::LINK, ['phrase' => $phrase, 'itemId' => $itemId, 'occurrence' => $occurrence, ...($context === null ? [] : ['context' => $context]), ...($adjustable ? ['adjustable' => true] : [])]);
    }

    /**
     * A whole Tiptap document, shown beside the article as a proposal.
     *
     * @param  array<string, mixed>  $document
     *
     * @throws InvalidArgumentException for anything but a document of type doc
     *
     * @since 1.0.0
     */
    public static function body(array $document): self
    {
        if (($document['type'] ?? null) !== 'doc' || ! is_array($document['content'] ?? null)) {
            throw new InvalidArgumentException('A suggested body must be a Tiptap document of type doc.');
        }

        return new self(self::BODY, ['document' => $document]);
    }
}
