<?php

/**
 * What a person may do on the site changed.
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
 * What a person may do on the site changed. It never says from or to which
 * role: ask what they may do when you need it. Sent after the change is saved.
 * Needs people.read.
 *
 * @since 1.34.0
 */
#[HookContract(capability: 'people.read')]
final readonly class PersonRoleChanged implements Notification
{
    /**
     * @param  string  $personId  the person's account ID
     * @param  string  $name  the name the site shows for them
     * @param  string|null  $actorId  the account ID of the person who did it, or null when no signed-in person did
     *
     * @since 1.34.0
     */
    public function __construct(
        public string $personId,
        public string $name,
        public ?string $actorId = null,
    ) {}
}
