<?php

/**
 * The social networks Teme knows, each with its name and its icon, from
 * core's own file: for the site's links, a person's, a menu item's and a
 * theme's share links alike (issues 1951 and 1986).
 *
 * @package Teme
 * @since   5.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Site;

final class NetworkIcons
{
    /** The icon of a link to any other site. */
    private const string LINK = 'link';

    /** @var array<string, array{name: string, path: string}>|null */
    private ?array $networks = null;

    /** The network's own name, or null for one Teme doesn't know. */
    public function name(string $network): ?string
    {
        return $network === self::LINK ? null : ($this->all()[$network]['name'] ?? null);
    }

    /** The icon's outline, on a 24 by 24 grid: the network's, or a plain link's. */
    public function path(?string $network): string
    {
        return $this->all()[$network ?? self::LINK]['path'] ?? $this->all()[self::LINK]['path'] ?? '';
    }

    /** Whether Teme has an icon for this network. */
    public function has(string $network): bool
    {
        return $this->name($network) !== null;
    }

    /** An outline as an inline SVG in the text's colour, 1em wide and hidden from screen readers. */
    public static function svg(string $path): string
    {
        return '<svg class="teme-social-icon" viewBox="0 0 24 24" width="1em" height="1em" fill="currentColor" aria-hidden="true" focusable="false"><path fill-rule="evenodd" d="'.$path.'"/></svg>';
    }

    /**
     * @return array<string, array{name: string, path: string}>
     */
    private function all(): array
    {
        if ($this->networks === null) {
            /** @var array<string, array{name: string, path: string}> $read */
            $read = json_decode((string) file_get_contents(resource_path('data/social-networks.json')), true, flags: JSON_THROW_ON_ERROR);
            $this->networks = $read;
        }

        return $this->networks;
    }
}
