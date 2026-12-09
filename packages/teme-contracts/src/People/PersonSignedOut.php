<?php

/**
 * A person signed out. Carries their account ID only.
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
 * A person signed out. Carries their account ID only. Sent after the answer
 * to them is sent, and never holds sign-out up. Needs people.signins.
 *
 * @since 1.22.0
 */
#[HookContract(capability: 'people.signins')]
final readonly class PersonSignedOut implements Notification
{
    /**
     * @param  string  $personId  the person's account ID
     *
     * @since 1.22.0
     */
    public function __construct(
        public string $personId,
    ) {}
}
