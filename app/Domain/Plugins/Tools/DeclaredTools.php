<?php

/**
 * Checks the tools a plugin's manifest declares under `contributes.tools`
 * (issue 785), as part of the manifest's validation.
 *
 * @package Teme
 * @since   1.17.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Plugins\Tools;

use Database\Seeders\RoleSeeder;
use Teme\Contracts\Plugins\Capability;

/**
 * Checks the tools a plugin's manifest declares: at most 20, each with an id,
 * a label, a description, an effect, a permission it may name, and input
 * and output schemas in ToolSchema's subset. The schema states the same
 * limits and pattern. Holds nothing.
 */
final class DeclaredTools
{
    /** At most this many tools a plugin declares. */
    public const int MOST = 20;

    /** A tool's id within its plugin. */
    public const string ID = '/^[a-z][a-z0-9-]{1,39}$/D';

    /** A tool's label, in characters. */
    public const int MOST_LABEL = 40;

    /** A tool's description, in characters. */
    public const int MOST_DESCRIPTION = 300;

    /** The effects a tool may have. */
    public const array EFFECTS = [DeclaredTool::READ, DeclaredTool::WRITE];

    /** The keys a tool may have. */
    private const array KEYS = ['id', 'label', 'description', 'effect', 'destructive', 'permission', 'input', 'output'];

    /**
     * Why the declared tools can't be used, or nothing when they can.
     *
     * @param  array<string, mixed>  $contributes  the whole of `contributes`, for the plugin's own permissions
     * @param  list<string>|null  $capabilities  what the manifest asks for; null where that was checked already
     *
     * @return list<string>
     */
    public static function errors(mixed $tools, array $contributes, ?array $capabilities): array
    {
        if (! is_array($tools) || ! array_is_list($tools) || $tools === [] || count($tools) > self::MOST) {
            return [__('A plugin declares 1 to 20 tools.')];
        }

        $errors = [];

        if ($capabilities !== null && ! in_array(Capability::Tools->value, $capabilities, true)) {
            $errors[] = __('It declares tools, but the plugin doesn’t ask for tools.');
        }

        $own = self::ownPermissions($contributes);
        $ids = [];

        foreach ($tools as $tool) {
            $tool = is_array($tool) ? $tool : [];
            $id = $tool['id'] ?? null;

            foreach (array_keys($tool) as $key) {
                if (! in_array($key, self::KEYS, true)) {
                    $errors[] = __('A tool can’t have :key.', ['key' => (string) $key]);
                }
            }

            if (! is_string($id) || preg_match(self::ID, $id) !== 1 || in_array($id, $ids, true)) {
                $errors[] = __('A tool needs an id of 2 to 40 lower-case letters, digits and hyphens, starting with a letter, and no two alike.');
            } else {
                $ids[] = $id;
            }

            if (! is_string($tool['label'] ?? null) || trim($tool['label']) === '' || mb_strlen($tool['label']) > self::MOST_LABEL) {
                $errors[] = __('A tool needs a label of 1 to 40 characters.');
            }

            if (! is_string($tool['description'] ?? null) || trim($tool['description']) === '' || mb_strlen($tool['description']) > self::MOST_DESCRIPTION) {
                $errors[] = __('A tool needs a description of 1 to 300 characters.');
            }

            $effect = $tool['effect'] ?? null;

            if (! in_array($effect, self::EFFECTS, true)) {
                $errors[] = __('A tool’s effect is read or write.');
            }

            if (array_key_exists('destructive', $tool) && (! is_bool($tool['destructive']) || ($tool['destructive'] && $effect !== DeclaredTool::WRITE))) {
                $errors[] = __('Only a write tool can be destructive, and destructive is true or false.');
            }

            if (array_key_exists('permission', $tool) && (! is_string($tool['permission']) || (! in_array($tool['permission'], $own, true) && ! in_array($tool['permission'], RoleSeeder::PERMISSIONS, true)))) {
                $errors[] = __('A tool’s permission must be one the plugin declares, or one of Teme’s own.');
            }

            array_push($errors, ...ToolSchema::errors($tool['input'] ?? null, 'input'), ...ToolSchema::errors($tool['output'] ?? null, 'output'));
        }

        return $errors;
    }

    /**
     * The ids of the permissions the plugin declares itself.
     *
     * @param  array<string, mixed>  $contributes
     *
     * @return list<string>
     */
    public static function ownPermissions(array $contributes): array
    {
        $entries = is_array($contributes['permissions'] ?? null) ? $contributes['permissions'] : [];

        return array_values(array_filter(array_map(fn (mixed $entry): mixed => is_array($entry) ? ($entry['id'] ?? null) : null, $entries), is_string(...)));
    }
}
