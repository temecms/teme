<?php

/**
 * The parts plugins draw on the admin screen a request opens (issue 1362):
 * above or below a content list or Media, in a file's details, on one of
 * Settings' own pages, on any screen named by its address, or in place of
 * a whole screen where an administrator chose it. Every screen gets them the same way, as a shared prop,
 * so a new screen needs a line here and nothing of its own.
 *
 * @package Teme
 * @since   2.11.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Plugins\Pages;

use App\Domain\Plugins\PluginAccess;
use App\Domain\Plugins\PluginRegistry;
use App\Domain\Plugins\Slots\ScreenSlots;
use App\Domain\Types\ContentTypeRegistry;
use App\Models\User;
use Illuminate\Http\Request;

final readonly class ScreenSpots
{
    public function __construct(
        private PluginPageEntries $entries,
        private ContentTypeRegistry $types,
        private ScreenSlots $screens,
        private PluginRegistry $registry,
    ) {}

    /**
     * The parts for this request's screen, by spot; a screen with none has no key.
     *
     * @return array<string, list<array<string, string|bool|null>>>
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

        // Whose the whole screen is, where an administrator chose a plugin's version.
        $screen = match ($path) {
            'admin' => 'home',
            'admin/media' => 'media',
            'admin/comments' => 'comments',
            default => $list,
        };

        if ($screen !== null) {
            $spots['screen'] = $this->screen($screen, $person);
        }

        // Any screen of the admin, by its address. Plugins stays clean, as it is where one that misbehaves is turned
        // off, and the editor, which fills the window, has places of its own.
        $here = $path === 'admin' ? 'home' : (str_starts_with($path, 'admin/') ? substr($path, 6) : null);

        if ($here !== null && preg_match('#^(plugins(/|$)|content/[^/]+/edit$)#', $here) !== 1) {
            $spots['any-screen'] = array_map(fn (array $part): array => [...$part, 'screen' => $here], $this->entries->spots('any-screen', $person, $here));
        }

        return array_filter($spots, fn (array $parts): bool => $parts !== []);
    }

    /**
     * The chosen plugin's version of a screen, or none while it is Teme's or this person may not open the plugin's.
     *
     * @return list<array<string, string|bool|null>>
     */
    private function screen(string $screen, User $person): array
    {
        $chosen = $this->screens->chosenFor($screen);
        $code = $chosen === null ? null : $this->registry->find($chosen)?->code;

        if ($code === null) {
            return [];
        }

        foreach ($this->entries->spots('screen', $person, $screen) as $part) {
            if ($part['code'] === $code) {
                return [[
                    ...$part,
                    'screen' => $screen,
                    'slot' => ScreenSlots::PREFIX.$screen,
                    'title' => $this->screens->screens()[$screen],
                    'canChoose' => $person->can(PluginAccess::MANAGE),
                ]];
            }
        }

        return [];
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
