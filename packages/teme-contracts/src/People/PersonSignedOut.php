<?php

/**
 * A person signed out. Carries their account ID only.
 *
 * @package Teme
 * @since   next
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\Contracts\People;

use Teme\Contracts\Hooks\HookContract;
use Teme\Contracts\Hooks\Notification;

/**
 * A person signed out. Carries their account ID only. Sent after the answer
 * to them is sent, and never holds sign-out up. Needs people.signins.
 *
 * @since next
 */
#[HookContract(capability: 'people.signins')]
final readonly class PersonSignedOut implements Notification
{
    /**
     * @param  string  $personId  the person's account ID
     *
     * @since next
     */
    public function __construct(
        public string $personId,
    ) {}
}
