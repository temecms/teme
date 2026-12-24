<?php

/**
 * A person's account was deleted.
 *
 * @package Teme
 * @since   1.34.0
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\Contracts\People;

use Teme\Contracts\Hooks\HookContract;
use Teme\Contracts\Hooks\Notification;

/**
 * A person's account was deleted, and their work given to someone else when it
 * was. Remove what your plugin keeps about them. Sent after the change is
 * saved. Needs people.read.
 *
 * @since 1.34.0
 */
#[HookContract(capability: 'people.read')]
final readonly class PersonDeleted implements Notification
{
    /**
     * @param  string  $personId  the account ID they had
     * @param  string  $name  the name the site showed for them
     * @param  string|null  $reassignedTo  the account ID of the person who has their work now, or null when it was given to nobody
     * @param  string|null  $actorId  the account ID of the person who did it, or null when no signed-in person did
     *
     * @since 1.34.0
     */
    public function __construct(
        public string $personId,
        public string $name,
        public ?string $reassignedTo,
        public ?string $actorId = null,
    ) {}
}
