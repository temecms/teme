<?php

/**
 * One person a published item's page credits, as readers see them there.
 *
 * @package Teme
 * @since   1.42.0
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\Contracts\Content;

/**
 * One person a published item's page credits, as readers see them there:
 * someone with no account too. Never an account's ID, email or role.
 *
 * @since 1.42.0
 */
final readonly class ItemCredit
{
    /**
     * @param  string  $name  the name readers see
     * @param  string|null  $address  their page on the site, absolute; null when they have none
     *
     * @since 1.42.0
     */
    public function __construct(
        public string $name,
        public ?string $address,
    ) {}
}
