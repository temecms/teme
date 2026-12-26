<?php

/**
 * How many installed themes have a newer version that fits this Teme, for
 * the count beside Themes in the menu (issue 1754). Only for someone who may
 * install it.
 *
 * @package Teme
 * @since   4.5.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Extensions\Queries;

use App\Domain\Extensions\ExtensionsAccess;
use App\Domain\Navigation\BadgeProvider;
use App\Models\User;

final readonly class ThemeUpdatesWaiting implements BadgeProvider
{
    public function __construct(private ExtensionsScreen $extensions) {}

    /**
     * Returns the count; 0 for someone who may not install.
     */
    public function countFor(User $user): int
    {
        return $user->can(ExtensionsAccess::INSTALL) ? $this->extensions->updatesWaiting('theme') : 0;
    }
}
