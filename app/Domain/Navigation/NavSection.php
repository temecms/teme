<?php

/**
 * The sections of the admin's main menu, in the order they appear. The set
 * is closed: content, what the site holds; structure, what it is made of;
 * manage, how it is run (issue 1758). A plugin has no entry in any of them:
 * it opens from Plugins, or from a person's own pin.
 *
 * @package Teme
 * @since   0.7.0-alpha.2
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Navigation;

enum NavSection: string
{
    case Home = 'home';
    case Content = 'content';
    case Structure = 'structure';
    case Manage = 'manage';
}
