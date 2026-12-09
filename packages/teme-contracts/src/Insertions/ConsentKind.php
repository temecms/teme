<?php

/**
 * The four kinds of script a reader's consent decides, the ones consent
 * tools and the TCF purposes map onto.
 *
 * @package Teme
 * @since   next
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\Contracts\Insertions;

/**
 * The four kinds of script a reader's consent decides. A script of the kind
 * `necessary` always runs; the other three wait while the site has a consent
 * provider (a plugin that declares `contributes.consent`), until the
 * provider's own script grants the kind.
 *
 * @since next
 */
enum ConsentKind: string
{
    /** @since next */
    case Necessary = 'necessary';

    /** @since next */
    case Preferences = 'preferences';

    /** @since next */
    case Statistics = 'statistics';

    /** @since next */
    case Marketing = 'marketing';
}
