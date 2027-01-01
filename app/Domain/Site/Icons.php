<?php

/**
 * Core's own icons, the set the admin's icon picker offers, as inline SVG
 * for the site (issue 1412): resources/data/icons.json, which
 * scripts/icons.mjs writes from the version of Lucide the admin draws. The
 * file has one icon on each line, so only the lines asked for are parsed.
 *
 * @package Teme
 * @since   5.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Site;

final class Icons
{
    /** A name as the picker stores it; the file's own notes start with _. */
    private const string NAME = '/^[a-z][a-z0-9-]{0,39}$/';

    private ?string $file = null;

    /** @var array<string, string|null> each icon asked for: its shapes, or null when there is none */
    private array $shapes = [];

    /** Whether core has an icon with this name. */
    public function has(string $name): bool
    {
        return $this->shapes($name) !== null;
    }

    /** The icon as an inline SVG in the text's colour, 1em wide and hidden from screen readers; '' for a name core has no icon for. */
    public function svg(string $name): string
    {
        $shapes = $this->shapes($name);

        return $shapes === null ? '' : '<svg class="teme-icon" viewBox="0 0 24 24" width="1em" height="1em" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">'.$shapes.'</svg>';
    }

    private function shapes(string $name): ?string
    {
        if (! array_key_exists($name, $this->shapes)) {
            $this->shapes[$name] = preg_match(self::NAME, $name) === 1 ? $this->read($name) : null;
        }

        return $this->shapes[$name];
    }

    private function read(string $name): ?string
    {
        $this->file ??= (string) file_get_contents(resource_path('data/icons.json'));
        $start = "\n    \"{$name}\": ";
        $at = strpos($this->file, $start);

        if ($at === false) {
            return null;
        }

        $from = $at + strlen($start);
        $shapes = json_decode(rtrim(substr($this->file, $from, (int) strpos($this->file, "\n", $from) - $from), ','));

        return is_string($shapes) ? $shapes : null;
    }
}
