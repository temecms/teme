<?php

/**
 * The four kinds of script a reader's consent decides, the ones consent
 * tools and the TCF purposes map onto.
 *
 * @package Teme
 * @since   1.22.0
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
 * @since 1.22.0
 */
enum ConsentKind: string
{
    /** @since 1.22.0 */
    case Necessary = 'necessary';

    /** @since 1.22.0 */
    case Preferences = 'preferences';

    /** @since 1.22.0 */
    case Statistics = 'statistics';

    /** @since 1.22.0 */
    case Marketing = 'marketing';
}
