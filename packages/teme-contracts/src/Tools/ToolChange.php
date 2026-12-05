<?php

/**
 * One change a tool's preview says a run would make.
 *
 * @package Teme
 * @since   next
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\Contracts\Tools;

use InvalidArgumentException;

/**
 * One change a tool's preview says a run would make: what kind of change,
 * what it changes in plain text, and the ID of the thing changed, when it
 * has one.
 *
 * @since next
 */
final readonly class ToolChange
{
    /** @since next */
    public const string CREATE = 'create';

    /** @since next */
    public const string UPDATE = 'update';

    /** @since next */
    public const string DELETE = 'delete';

    /** The most characters `what` may hold. @since next */
    public const int MOST_WHAT = 300;

    /**
     * @param  string  $kind  ToolChange::CREATE, UPDATE or DELETE
     * @param  string  $what  plain text, 1 to 300 characters
     * @param  string|null  $subjectId  the ID of the thing changed, when it has one
     *
     * @throws InvalidArgumentException for another kind, or `what` outside those bounds
     *
     * @since next
     */
    public function __construct(
        public string $kind,
        public string $what,
        public ?string $subjectId = null,
    ) {
        if (! in_array($kind, [self::CREATE, self::UPDATE, self::DELETE], true)) {
            throw new InvalidArgumentException('A change’s kind is create, update or delete.');
        }

        if (trim($what) === '' || mb_strlen($what) > self::MOST_WHAT) {
            throw new InvalidArgumentException('A change’s what must be 1 to 300 characters.');
        }
    }
}
