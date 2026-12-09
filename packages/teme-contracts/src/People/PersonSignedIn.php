<?php

/**
 * A person signed in. Carries their account ID and the address they came from only.
 *
 * @package Teme
 * @since   1.22.0
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\Contracts\People;

use Teme\Contracts\Hooks\HookContract;
use Teme\Contracts\Hooks\Notification;

/**
 * A person signed in, with a password or by a browser that stayed signed
 * in. Carries their account ID and the IP address they came from, never
 * their email, role or password. Sent after the answer to them is sent,
 * and never holds sign-in up. Needs people.signins.
 *
 * @since 1.22.0
 */
#[HookContract(capability: 'people.signins')]
final readonly class PersonSignedIn implements Notification
{
    /**
     * @param  string  $personId  the person's account ID
     * @param  string  $address  the IP address the request came from, or an empty string when there is none
     *
     * @since 1.22.0
     */
    public function __construct(
        public string $personId,
        public string $address,
    ) {}
}
