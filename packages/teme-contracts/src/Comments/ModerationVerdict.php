<?php

/**
 * A moderator's answer for one comment: approved, held for a person to decide,
 * or spam, with one sentence saying why and the signals it saw.
 *
 * @package Teme
 * @since   0.1.0
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\Contracts\Comments;

/**
 * A moderator's answer for one comment: approved, held for a person to
 * decide, or spam, with one sentence saying why and the signals it saw.
 *
 * @since 0.1.0
 */
final readonly class ModerationVerdict
{
    /** Shown to readers at once. @since 0.1.0 */
    public const string APPROVED = 'approved';

    /** Waits for a moderator. @since 0.1.0 */
    public const string PENDING = 'pending';

    /** Kept out of sight, for a moderator to confirm or undo. @since 0.1.0 */
    public const string SPAM = 'spam';

    /** What the writer is shown for a spam or pending verdict, or null. @since 1.20.0 */
    public ?string $readerMessage;

    /** The longest reader message, in characters. @since 1.20.0 */
    public const int MOST_READER_MESSAGE = 200;

    /**
     * @param  string  $status  one of the constants above
     * @param  string  $reason  one sentence for moderators
     * @param  array<string, string|int|float|bool>  $signals  what the moderator saw, stored with the comment
     * @param  string|null  $readerMessage  one plain-text sentence the writer is shown when the status is spam or pending, cut to 200 characters; null shows none (@since 1.20.0)
     *
     * @since 0.1.0
     */
    public function __construct(
        public string $status,
        public string $reason,
        public array $signals = [],
        ?string $readerMessage = null,
    ) {
        $message = $readerMessage === null ? '' : mb_substr(trim(strip_tags($readerMessage)), 0, self::MOST_READER_MESSAGE);
        $this->readerMessage = $message === '' ? null : $message;
    }
}
