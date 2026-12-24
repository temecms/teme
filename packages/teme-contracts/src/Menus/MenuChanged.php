<?php

/**
 * A menu's items were saved, or the menu was deleted.
 *
 * @package Teme
 * @since   1.34.0
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\Contracts\Menus;

use Teme\Contracts\Hooks\HookContract;
use Teme\Contracts\Hooks\Notification;

/**
 * A menu's items were saved, or the menu was deleted. Sent after the change is
 * saved. Needs content.read.
 *
 * @since 1.34.0
 */
#[HookContract(capability: 'content.read')]
final readonly class MenuChanged implements Notification
{
    /**
     * @param  string  $menu  the menu's handle, which doesn't change when it is renamed
     * @param  string  $name  the menu's name in the admin
     * @param  bool  $deleted  true when the menu was deleted
     * @param  string|null  $actorId  the account ID of the person who did it, or null when no signed-in person did
     *
     * @since 1.34.0
     */
    public function __construct(
        public string $menu,
        public string $name,
        public bool $deleted,
        public ?string $actorId = null,
    ) {}
}
