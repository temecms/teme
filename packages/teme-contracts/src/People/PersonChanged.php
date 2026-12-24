<?php

/**
 * What the site shows of a person changed: their name, biography or public
 * profile.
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
 * What the site shows of a person changed: their name, biography or public
 * profile. Carries their account ID and the name now shown, never an email or
 * a role. Sent after the change is saved. Needs people.read.
 *
 * @since 1.34.0
 */
#[HookContract(capability: 'people.read')]
final readonly class PersonChanged implements Notification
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
