<?php

/**
 * A person was suspended, or let back in.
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
 * A person was suspended, or let back in. A suspended person can't sign in,
 * and what they wrote stays as it is. Sent after the change is saved. Needs
 * people.read.
 *
 * @since 1.34.0
 */
#[HookContract(capability: 'people.read')]
final readonly class PersonSuspended implements Notification
{
    /**
     * @param  string  $personId  the person's account ID
     * @param  string  $name  the name the site shows for them
     * @param  bool  $suspended  true when they were suspended, false when they were let back in
     * @param  string|null  $actorId  the account ID of the person who did it, or null when no signed-in person did
     *
     * @since 1.34.0
     */
    public function __construct(
        public string $personId,
        public string $name,
        public bool $suspended,
        public ?string $actorId = null,
    ) {}
}
