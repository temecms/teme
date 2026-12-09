<?php

/**
 * A sign-in failed. Carries the address and the kind of failure, never what was typed.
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
 * A sign-in failed. Carries the IP address it came from and why it failed,
 * never the email or the password that was typed. Sent after the answer is
 * sent, and never holds sign-in up. Needs people.signins.
 *
 * @since 1.22.0
 */
#[HookContract(capability: 'people.signins')]
final readonly class SignInFailed implements Notification
{
    /** No account has that email. @since 1.22.0 */
    public const string UNKNOWN_PERSON = 'unknown-person';

    /** The account exists and the password was wrong. @since 1.22.0 */
    public const string WRONG_PASSWORD = 'wrong-password';

    /** The sign-in was held back for too many tries. @since 1.22.0 */
    public const string THROTTLED = 'throttled';

    /** The password was right and the two-factor code was wrong. @since 1.22.0 */
    public const string TWO_FACTOR = 'two-factor';

    /** Every value `$reason` takes. @since 1.22.0 */
    public const array REASONS = [self::UNKNOWN_PERSON, self::WRONG_PASSWORD, self::THROTTLED, self::TWO_FACTOR];

    /**
     * @param  string  $address  the IP address the request came from, or an empty string when there is none
     * @param  string  $reason  one of REASONS
     *
     * @since 1.22.0
     */
    public function __construct(
        public string $address,
        public string $reason,
    ) {}
}
