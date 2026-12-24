<?php

/**
 * The screens of the admin a plugin may draw in Teme's place (issue 1362),
 * each a slot an administrator fills in Plugins › Provider choices: Home,
 * the list of each type, Media and Comments. Nothing a person needs to get
 * back is one: signing in, Plugins, Settings, People, Backups and Updates
 * are always Teme's. Unlike a service's slot, a screen is a plugin's only
 * when somebody chose it, however many plugins offer it.
 *
 * @package Teme
 * @since   2.13.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Plugins\Slots;

use App\Domain\Plugins\Pages\DeclaredPages;
use App\Domain\Plugins\PluginRecords;
use App\Domain\Plugins\PluginRegistry;
use App\Domain\Types\ContentTypeRegistry;
use Illuminate\Support\Facades\DB;

final readonly class ScreenSlots
{
    /** What a screen's slot begins with, before the screen's key. */
    public const string PREFIX = 'screen.';

    public function __construct(
        private ContentTypeRegistry $types,
        private PluginRecords $records,
        private PluginRegistry $registry,
    ) {}

    /**
     * Every screen a plugin may draw, by key, with its name.
     *
     * @return array<string, string>
     */
    public function screens(): array
    {
        $lists = [];

        foreach ($this->types->all() as $type) {
            if ($type->listed) {
                $lists[$type->key] = $type->plural;
            }
        }

        return ['home' => __('Home'), ...$lists, 'media' => __('Media'), 'comments' => __('Comments')];
    }

    /**
     * The screen a slot is for, or null when the slot isn't a screen's.
     */
    public function screenOf(string $slot): ?string
    {
        $screen = str_starts_with($slot, self::PREFIX) ? substr($slot, strlen(self::PREFIX)) : null;

        return $screen !== null && array_key_exists($screen, $this->screens()) ? $screen : null;
    }

    /**
     * The enabled plugins that offer to draw a screen, by Composer name, each with its label.
     *
     * @return array<string, string>
     */
    public function offers(string $screen): array
    {
        $offers = [];

        foreach ($this->records->enabled() as $record) {
            $name = (string) $record->name;
            $manifest = $this->registry->find($name)?->manifest;

            foreach ($manifest === null ? [] : DeclaredPages::entries($manifest->contributes()) as $page) {
                if ($page['place'] === 'screen' && in_array($screen, $page['on'], true)) {
                    $offers[$name] = $manifest->label();
                }
            }
        }

        asort($offers, SORT_NATURAL | SORT_FLAG_CASE);

        return $offers;
    }

    /**
     * The name of the plugin chosen to draw a screen, or null while it is Teme's.
     */
    public function chosenFor(string $screen): ?string
    {
        $offers = $this->offers($screen);

        // No plugin offers it on most sites, so nothing is asked of the database there.
        if ($offers === []) {
            return null;
        }

        $chosen = DB::table('plugin_slot_choices')->where('slot', self::PREFIX.$screen)->value('plugin');

        return is_string($chosen) && isset($offers[$chosen]) ? $chosen : null;
    }
}
