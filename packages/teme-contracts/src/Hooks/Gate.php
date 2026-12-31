<?php

/**
 * A hook that lets listeners refuse something before it happens.
 *
 * @package Teme
 * @since   0.5.0
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\Contracts\Hooks;

/**
 * A hook that lets listeners refuse something before it happens. A listener
 * is `fn (TheHook $hook): ?Veto`; the first Veto stops it. A listener that
 * fails, or takes too long, is recorded and passed over, and what it was
 * asked about goes ahead.
 *
 * @since 0.5.0
 */
interface Gate extends Hook {}
