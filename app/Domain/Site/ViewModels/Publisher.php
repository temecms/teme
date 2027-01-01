<?php

/**
 * Who publishes the site, or who owns that publisher, from the settings
 * search engines are told the same from.
 *
 * @package Teme
 * @since   5.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Site\ViewModels;

/**
 * Who publishes the site, or who owns that publisher (issue 1946), from
 * `$site->publisher` and `$site->publisherOwner`.
 */
final readonly class Publisher
{
    /**
     * @param  string  $name  what it is called
     * @param  string  $url  its address, absolute: this site's home page for an organization that publishes it, the person's page for a person, and the owner's own site for an owner
     */
    public function __construct(
        public string $name,
        public string $url,
    ) {}
}
