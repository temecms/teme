<?php

/**
 * Who may connect, reconnect and disconnect accounts, and keep the site's
 * app keys: the people holding settings.accounts.manage, administrators by
 * default.
 *
 * @package Teme
 * @since   1.23.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Accounts;

use App\Domain\Users\Actors;
use Illuminate\Auth\Access\AuthorizationException;

final class AccountAccess
{
    /** The permission that manages connected accounts. */
    public const string MANAGE = 'settings.accounts.manage';

    /**
     * Refuses anyone who may not manage connected accounts, the operator's
     * null actor included.
     *
     * @throws AuthorizationException
     */
    public static function require(?string $actorId): void
    {
        $actor = $actorId === null ? null : app(Actors::class)->find($actorId);

        if ($actor === null || ! $actor->can(self::MANAGE)) {
            throw new AuthorizationException(__('Not permitted to manage connected accounts.'));
        }
    }
}
