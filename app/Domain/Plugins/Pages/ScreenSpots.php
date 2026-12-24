<?php

/**
 * The parts plugins draw on the admin screen a request opens (issue 1362):
 * above a content list or Media, in a file's details, or under one of
 * Settings' own pages. Every screen gets them the same way, as a shared prop,
 * so a new screen needs a line here and nothing of its own.
 *
 * @package Teme
 * @since   2.11.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Plugins\Pages;

use App\Domain\Types\ContentTypeRegistry;
use App\Models\User;
use Illuminate\Http\Request;

final readonly class ScreenSpots
{
    public function __construct(
        private PluginPageEntries $entries,
        private ContentTypeRegistry $types,
    ) {}

    /**
     * The parts for this request's screen, by spot; a screen with none has no key.
     *
     * @return array<string, list<array<string, string|null>>>
     */
    public function for(Request $request): array
    {
        $person = $request->user();

        if (! $person instanceof User) {
            return [];
        }

        $path = $request->path();
        $list = preg_match('#^admin/([a-z0-9-]+)$#D', $path, $found) === 1 ? $this->typeAt($found[1]) : null;

        $spots = match (true) {
            $path === 'admin/media' => ['list' => $this->entries->spots('list', $person, 'media'), 'media' => $this->entries->spots('media', $person)],
            $list !== null => ['list' => $this->entries->spots('list', $person, $list)],
            preg_match('#^admin/settings/([a-z0-9-]+)$#D', $path, $found) === 1 => ['settings-page' => $this->entries->spots('settings-page', $person, $found[1])],
            default => [],
        };

        return array_filter($spots, fn (array $parts): bool => $parts !== []);
    }

    /**
     * The key of the type listed at this address of the admin, or null when none is.
     */
    private function typeAt(string $segment): ?string
    {
        foreach ($this->types->all() as $type) {
            if ($type->listed && $type->segment === $segment) {
                return $type->key;
            }
        }

        return null;
    }
}
