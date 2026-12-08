<?php

/**
 * What a plugin's manifest says about editorial stages, `contributes.statuses`:
 * the checks that refuse a badly formed list, and the entries as the consent
 * records them. A stage is a kind of draft a plugin names (issue 972).
 *
 * @package Teme
 * @since   1.20.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Plugins\Stages;

use App\Domain\Plugins\Area\PluginPermissions;
use App\Domain\Plugins\Manifest;

final class StageDeclarations
{
    /** At most this many stages per plugin. */
    public const int MOST = 12;

    /** A stage's key; stored as `{code}:{key}`. */
    public const string KEY = '/^[a-z][a-z0-9-]{1,31}$/D';

    /** The tones a stage's pill may take. */
    public const array TONES = ['neutral', 'info', 'warn'];

    /** The longest a stored stage, `{code}:{key}`, may be. */
    public const int STORED = 64;

    /** The longest label, in characters. */
    public const int LABEL = 40;

    /**
     * The sentences that refuse a `statuses` list, none when it is well formed.
     * `$permissionIds` are the ids the plugin declares under `permissions`, which
     * a stage's `permission` must name.
     *
     * @param  list<string>  $permissionIds
     *
     * @return list<string>
     */
    public static function errors(mixed $stages, array $permissionIds): array
    {
        if (! is_array($stages) || ! array_is_list($stages) || $stages === []) {
            return [__('statuses must be a list of at least one stage.')];
        }

        $errors = [];

        if (count($stages) > self::MOST) {
            $errors[] = __('A plugin can add at most :most stages.', ['most' => self::MOST]);
        }

        $keys = [];

        foreach ($stages as $stage) {
            if (! is_array($stage)) {
                $errors[] = __('Each stage must be an object.');

                continue;
            }

            foreach (array_keys($stage) as $name) {
                if (! in_array($name, ['key', 'label', 'tone', 'order', 'permission'], true)) {
                    $errors[] = __('A stage can’t have :key.', ['key' => (string) $name]);
                }
            }

            $key = is_string($stage['key'] ?? null) ? $stage['key'] : '';

            if (preg_match(self::KEY, $key) !== 1) {
                $errors[] = __('A stage’s key must be 2 to 32 lower-case letters, digits and hyphens, starting with a letter.');
            } elseif (in_array($key, $keys, true)) {
                $errors[] = __('Two stages can’t share the key :key.', ['key' => $key]);
            }

            $keys[] = $key;
            $label = is_string($stage['label'] ?? null) ? trim($stage['label']) : '';

            if ($label === '' || mb_strlen($label) > self::LABEL) {
                $errors[] = __('A stage’s label must be 1 to :most characters.', ['most' => self::LABEL]);
            }

            if (array_key_exists('tone', $stage) && ! in_array($stage['tone'], self::TONES, true)) {
                $errors[] = __('A stage’s tone must be neutral, info or warn.');
            }

            if (array_key_exists('order', $stage) && (! is_int($stage['order']) || $stage['order'] < 0 || $stage['order'] > 10000)) {
                $errors[] = __('A stage’s order must be a whole number from 0 to 10000.');
            }

            if (array_key_exists('permission', $stage) && (! is_string($stage['permission']) || ! in_array($stage['permission'], $permissionIds, true))) {
                $errors[] = __('A stage’s permission must be the id of one of the plugin’s own permissions.');
            }
        }

        return $errors;
    }

    /**
     * A stage is kept as `{code}:{key}` in 64 characters, so a plugin whose code
     * and a stage's key together come to more can't declare it.
     *
     * @return list<string>
     */
    public static function lengthErrors(Manifest $manifest): array
    {
        $errors = [];

        foreach (self::declared($manifest) as $stage) {
            if (strlen($manifest->code()) + 1 + strlen($stage['key']) > self::STORED) {
                $errors[] = __('The stage :key is too long beside the plugin’s code: both, with a colon, must fit in :most characters.', ['key' => $stage['key'], 'most' => self::STORED]);
            }
        }

        return $errors;
    }

    /**
     * The stages a manifest declares, as the consent records them, in their
     * declared order sorted by `order` (declared order breaks ties); what isn't
     * well formed is left out, the validator having refused it first.
     *
     * @return list<array{key: string, label: string, tone: string, order: int, permission: string|null}>
     */
    public static function declared(Manifest $manifest): array
    {
        $entries = $manifest->contributes()['statuses'] ?? null;
        $declared = [];

        foreach (is_array($entries) ? array_values($entries) : [] as $position => $entry) {
            if (! is_array($entry) || ! is_string($entry['key'] ?? null) || ! is_string($entry['label'] ?? null)) {
                continue;
            }

            $declared[] = [
                'key' => $entry['key'],
                'label' => $entry['label'],
                'tone' => in_array($entry['tone'] ?? null, self::TONES, true) ? (string) $entry['tone'] : 'neutral',
                'order' => is_int($entry['order'] ?? null) ? $entry['order'] : 1000 + $position,
                'permission' => is_string($entry['permission'] ?? null) ? $entry['permission'] : null,
            ];
        }

        usort($declared, fn (array $a, array $b): int => $a['order'] <=> $b['order']);

        return $declared;
    }

    /**
     * The status map `imports.statuses` declares: a WordPress status to the
     * key of one of the plugin's stages. Entries naming no declared stage are left out.
     *
     * @return array<string, string>
     */
    public static function importMap(Manifest $manifest): array
    {
        $raw = $manifest->raw()['imports']['statuses'] ?? null;
        $keys = array_column(self::declared($manifest), 'key');
        $map = [];

        foreach (is_array($raw) && ! array_is_list($raw) ? $raw : [] as $status => $key) {
            if (is_string($key) && in_array($key, $keys, true)) {
                $map[(string) $status] = $key;
            }
        }

        return $map;
    }

    /** The id of a plugin permission a stage names, as the Gate knows it. */
    public static function permissionName(string $code, string $id): string
    {
        return PluginPermissions::name($code, $id);
    }
}
