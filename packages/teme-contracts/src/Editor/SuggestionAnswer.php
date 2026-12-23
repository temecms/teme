<?php

/**
 * One more answer a person may give a suggestion, beside Use and Discard.
 *
 * @package Teme
 * @since   1.29.0
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\Contracts\Editor;

use InvalidArgumentException;

/**
 * One more answer a person may give a suggestion, beside Use and Discard,
 * such as "Never suggest this page". Core draws it as a button; choosing it
 * takes the suggestion away and tells the panel, which implements
 * HearsSuggestionAnswers.
 *
 * @since 1.29.0
 */
final readonly class SuggestionAnswer
{
    /** An answer's id. @since 1.29.0 */
    public const string ID = '/^[a-z][a-z0-9-]{0,39}$/D';

    /**
     * @param  string  $id  1 to 40 lower-case letters, digits and hyphens, starting with a letter
     * @param  string  $label  1 to 40 characters
     *
     * @throws InvalidArgumentException for an id or label outside those bounds
     *
     * @since 1.29.0
     */
    public function __construct(
        public string $id,
        public string $label,
    ) {
        if (preg_match(self::ID, $id) !== 1) {
            throw new InvalidArgumentException('An answer’s id must be 1 to 40 lower-case letters, digits and hyphens, starting with a letter.');
        }

        if (trim($label) === '' || mb_strlen($label) > 40) {
            throw new InvalidArgumentException('An answer’s label must be 1 to 40 characters.');
        }
    }
}
