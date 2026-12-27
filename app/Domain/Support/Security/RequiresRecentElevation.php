<?php

/**
 * An Operation that asks for the password again after a short time, however
 * long a confirmation lasts for everything else (issue 1813): people and
 * their roles, tokens, backup and recovery keys, a copy of the whole site
 * and an account's e-mail address. A small list, kept small.
 *
 * @package Teme
 * @since   4.11.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Support\Security;

use Teme\Contracts\Operations\RequiresElevation;

interface RequiresRecentElevation extends RequiresElevation {}
