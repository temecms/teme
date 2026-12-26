<?php

/**
 * How many installed plugins have a newer version that fits this Teme, for
 * the count beside Plugins in the menu (issue 1373). Only for someone who may
 * install it.
 *
 * @package Teme
 * @since   3.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Extensions\Queries;

use App\Domain\Extensions\ExtensionsAccess;
use App\Domain\Navigation\BadgeProvider;
use App\Models\User;

final readonly class PluginUpdatesWaiting implements BadgeProvider
{
    public function __construct(private ExtensionsScreen $extensions) {}

    /**
     * Returns the count; 0 for someone who may not install.
     */
    public function countFor(User $user): int
    {
        return $user->can(ExtensionsAccess::INSTALL) ? $this->extensions->updatesWaiting('plugin') : 0;
    }
}
