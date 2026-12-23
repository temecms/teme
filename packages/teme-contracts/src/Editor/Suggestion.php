<?php

/**
 * One change the person may use, with a label and a short explanation.
 *
 * @package Teme
 * @since   1.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\Contracts\Editor;

use InvalidArgumentException;

/**
 * One change the person may use, with a label and a short explanation.
 *
 * @since 1.0.0
 */
final readonly class Suggestion
{
    /** A suggestion's id. @since 1.0.0 */
    public const string ID = '/^[a-z0-9][a-z0-9:._-]{0,63}$/D';

    /** The most answers of its own a suggestion takes. @since 1.29.0 */
    public const int MOST_ANSWERS = 2;

    /**
     * @param  string  $id  1 to 64 lower-case letters, digits and : . _ -, starting with a letter or digit
     * @param  string  $label  1 to 120 characters
     * @param  string  $detail  up to 500 characters
     * @param  list<SuggestionAnswer>  $answers  up to 2 answers beside Use and Discard, each id once; see HearsSuggestionAnswers. @since 1.29.0
     *
     * @throws InvalidArgumentException for an id, label, detail or list outside those bounds
     *
     * @since 1.0.0
     * @since 1.29.0 Takes $answers.
     */
    public function __construct(
        public string $id,
        public string $label,
        public string $detail,
        public SuggestedChange $change,
        public array $answers = [],
    ) {
        if (preg_match(self::ID, $id) !== 1) {
            throw new InvalidArgumentException('A suggestion’s id must be 1 to 64 lower-case letters, digits and the characters : . _ -, starting with a letter or digit.');
        }

        if (trim($label) === '' || mb_strlen($label) > 120) {
            throw new InvalidArgumentException('A suggestion’s label must be 1 to 120 characters.');
        }

        if (mb_strlen($detail) > 500) {
            throw new InvalidArgumentException('A suggestion’s detail may be at most 500 characters.');
        }

        if (count($answers) > self::MOST_ANSWERS || count(array_unique(array_map(fn (SuggestionAnswer $answer): string => $answer->id, $answers))) !== count($answers)) {
            throw new InvalidArgumentException('A suggestion takes at most 2 answers of its own, each id once.');
        }
    }
}
