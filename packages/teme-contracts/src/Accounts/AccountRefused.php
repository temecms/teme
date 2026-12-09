<?php

/**
 * Thrown when a plugin may not use an account, or the account can't be used now.
 *
 * @package Teme
 * @since   next
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\Contracts\Accounts;

use RuntimeException;

/**
 * The account doesn't exist, belongs to a provider the plugin didn't declare,
 * was disconnected, or needs its person to sign in again. The words are for
 * the plugin's log, never the account's keys.
 *
 * @since next
 */
final class AccountRefused extends RuntimeException {}
