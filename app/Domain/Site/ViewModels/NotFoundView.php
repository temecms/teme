<?php

/**
 * An address with nothing at it, as its template sees it, as `$page`.
 *
 * @package Teme
 * @since   0.7.0-alpha.2
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Site\ViewModels;

use App\Domain\Site\NotFoundLatest;

/**
 * An address with nothing at it, as its template sees it, as `$page`.
 */
final class NotFoundView
{
    /**
     * The latest items, once read.
     *
     * @var list<ListingItem>|null
     */
    private ?array $latestItems = null;

    /**
     * @param  string  $path  the address that was asked for
     */
    public function __construct(public readonly string $path) {}

    /**
     * Up to six of the site's latest published items, newest first, as listing cards, for a page to offer a way on from a dead end: the types Settings › Home page and lists ticks, in the page's language. Read the first time a template asks, never otherwise.
     *
     * @since 1.22.0
     *
     * @var list<ListingItem>
     */
    public array $latest {
        get => $this->latestItems ??= app(NotFoundLatest::class)->items();
    }
}
