<?php

/**
 * The rules for a password somebody is choosing: the site's own, and a tick
 * before one so short it's easy to guess is taken (issue 1241). Never asked
 * at sign-in.
 *
 * @package Teme
 * @since   2.2.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Users\Security;

use Closure;
use Illuminate\Validation\Rules\Password;

final class NewPassword
{
    /**
     * A password with fewer characters than this needs the tick; password.ts
     * has the same number for the browser.
     *
     * @since 2.2.0
     */
    public const int SHORT_BELOW = 8;

    /**
     * @param  bool  $shortIsFine  whether the person ticked "Use this short password anyway"
     *
     * @return list<mixed>
     *
     * @since 2.2.0
     */
    public static function rules(bool $shortIsFine): array
    {
        return [
            'required',
            'string',
            Password::defaults(),
            'confirmed',
            function (string $attribute, mixed $value, Closure $fail) use ($shortIsFine): void {
                if (! $shortIsFine && is_string($value) && mb_strlen($value) < self::SHORT_BELOW) {
                    $fail((string) __('This password is short, so it’s easy to guess. Choose a longer one, or tick “Use this short password anyway”.'));
                }
            },
        ];
    }
}
