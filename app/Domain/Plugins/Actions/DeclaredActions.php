<?php

/**
 * The actions a plugin offers other plugins, `contributes.pluginActions`, and
 * the ones another plugin asks for, the manifest's `asks`: their shape as the
 * manifest gives them, what each payload may hold, and the lines a person
 * agrees to.
 *
 * @package Teme
 * @since   1.20.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Plugins\Actions;

use App\Domain\Plugins\Manifest;
use App\Domain\Plugins\Tools\DeclaredTools;
use Database\Seeders\RoleSeeder;

final class DeclaredActions
{
    /** An action's name. */
    public const string NAME = '/^[a-z][a-z0-9-]{1,39}$/D';

    /** A payload key. */
    public const string KEY = '/^[a-z][A-Za-z0-9_]{0,31}$/D';

    /** A plugin's code, as `asks` names a receiver. */
    public const string CODE = '/^[a-z0-9][a-z0-9-]{1,39}$/D';

    /** At most this many actions a plugin offers. */
    public const int MOST = 20;

    /** At most this many keys in a payload. */
    public const int MOST_KEYS = 12;

    /** At most this many plugins a plugin asks. */
    public const int MOST_PLUGINS = 5;

    /** The types a payload value may have. */
    public const array TYPES = ['string', 'int', 'bool', 'string[]', 'int[]'];

    /** The longest label, in characters. */
    private const int MOST_LABEL = 60;

    /**
     * The plugin's declared actions that are well formed, each its name,
     * label, payload types and permission (null for administrators only).
     *
     * @return list<array{name: string, label: string, payload: array<string, string>, permission: string|null}>
     */
    public static function of(Manifest $manifest): array
    {
        $entries = $manifest->contributes()['pluginActions'] ?? null;
        $declared = [];

        foreach (is_array($entries) && array_is_list($entries) ? $entries : [] as $entry) {
            if (! is_array($entry) || ! is_string($entry['name'] ?? null) || ! is_string($entry['label'] ?? null)) {
                continue;
            }

            $payload = is_array($entry['payload'] ?? null) && ! array_is_list($entry['payload']) ? array_filter($entry['payload'], is_string(...)) : [];

            $declared[] = [
                'name' => $entry['name'],
                'label' => $entry['label'],
                'payload' => $payload,
                'permission' => is_string($entry['permission'] ?? null) ? $entry['permission'] : null,
            ];
        }

        return $declared;
    }

    /**
     * The one declared action with this name, or null.
     *
     * @return array{name: string, label: string, payload: array<string, string>, permission: string|null}|null
     */
    public static function find(Manifest $manifest, string $name): ?array
    {
        foreach (self::of($manifest) as $action) {
            if ($action['name'] === $name) {
                return $action;
            }
        }

        return null;
    }

    /**
     * Why `contributes.pluginActions` can't be used, or [] when it can.
     *
     * @param  array<string, mixed>  $contributes  the whole of `contributes`, for the plugin's own permissions
     *
     * @return list<string>
     */
    public static function errors(mixed $actions, array $contributes): array
    {
        if (! is_array($actions) || ! array_is_list($actions)) {
            return [__('contributes.pluginActions must be a list of actions.')];
        }

        $errors = count($actions) > self::MOST ? [__('A plugin can offer at most 20 actions to other plugins.')] : [];
        $own = DeclaredTools::ownPermissions($contributes);
        $names = [];

        foreach ($actions as $action) {
            if (! is_array($action) || array_diff(array_keys($action), ['name', 'label', 'payload', 'permission']) !== []) {
                $errors[] = __('An action has a name, a label, a payload and a permission, and nothing else.');

                continue;
            }

            $name = is_string($action['name'] ?? null) ? $action['name'] : '';

            if (preg_match(self::NAME, $name) !== 1) {
                $errors[] = __('An action’s name must be 2 to 40 lower-case letters, digits and hyphens, starting with a letter.');
            } elseif (isset($names[$name])) {
                $errors[] = __('Two actions can’t share the name :name.', ['name' => $name]);
            }

            $names[$name] = true;

            if (! is_string($action['label'] ?? null) || trim($action['label']) === '' || mb_strlen($action['label']) > self::MOST_LABEL) {
                $errors[] = __('The action :name needs a label of 1 to 60 characters.', ['name' => $name]);
            }

            array_push($errors, ...self::payloadErrors($name, $action['payload'] ?? []));

            if (array_key_exists('permission', $action) && (! is_string($action['permission']) || (! in_array($action['permission'], $own, true) && ! in_array($action['permission'], RoleSeeder::PERMISSIONS, true)))) {
                $errors[] = __('The action :name’s permission must be one the plugin declares, or one of Teme’s own.', ['name' => $name]);
            }
        }

        return $errors;
    }

    /**
     * Why a declared payload can't be used.
     *
     * @return list<string>
     */
    private static function payloadErrors(string $action, mixed $payload): array
    {
        if (! is_array($payload) || ($payload !== [] && array_is_list($payload))) {
            return [__('The action :name’s payload must be a map of names to types.', ['name' => $action])];
        }

        $errors = count($payload) > self::MOST_KEYS ? [__('The action :name’s payload can hold at most 12 values.', ['name' => $action])] : [];

        foreach ($payload as $key => $type) {
            if (preg_match(self::KEY, (string) $key) !== 1 || ! is_string($type) || ! in_array($type, self::TYPES, true)) {
                $errors[] = __('The action :name’s payload names :key, which isn’t a name with one of string, int, bool, string[] or int[].', ['name' => $action, 'key' => (string) $key]);
            }
        }

        return $errors;
    }

    /**
     * Why a given payload doesn't have the declared shape, or null when it
     * does: every declared value present with its type, and no other.
     *
     * @param  array<string, string>  $declared
     * @param  array<array-key, mixed>  $payload
     */
    public static function payloadProblem(array $declared, array $payload): ?string
    {
        foreach (array_diff(array_keys($payload), array_keys($declared)) as $extra) {
            return __('It sent :key, which the action doesn’t take.', ['key' => (string) $extra]);
        }

        foreach ($declared as $key => $type) {
            if (! array_key_exists($key, $payload)) {
                return __('It left out :key.', ['key' => $key]);
            }

            if (! self::hasType($payload[$key], $type)) {
                return __(':key should be :type.', ['key' => $key, 'type' => $type]);
            }
        }

        return null;
    }

    private static function hasType(mixed $value, string $type): bool
    {
        return match ($type) {
            'string' => is_string($value),
            'int' => is_int($value),
            'bool' => is_bool($value),
            'string[]' => is_array($value) && array_is_list($value) && array_all($value, fn (mixed $item): bool => is_string($item)),
            'int[]' => is_array($value) && array_is_list($value) && array_all($value, fn (mixed $item): bool => is_int($item)),
            default => false,
        };
    }

    /**
     * What the manifest asks other plugins to do, `asks`: each plugin's code
     * with the action names, each once; none when the shape is wrong.
     *
     * @return array<string, list<string>>
     */
    public static function asks(Manifest $manifest): array
    {
        $asks = $manifest->raw()['asks'] ?? null;
        $read = [];

        foreach (is_array($asks) && ! array_is_list($asks) ? $asks : [] as $code => $names) {
            if (is_array($names) && array_is_list($names)) {
                $read[(string) $code] = array_values(array_unique(array_filter($names, is_string(...))));
            }
        }

        return $read;
    }

    /**
     * Why the manifest's `asks` can't be used, or [] when it can.
     *
     * @return list<string>
     */
    public static function asksErrors(mixed $asks): array
    {
        if (! is_array($asks) || ($asks !== [] && array_is_list($asks))) {
            return [__('asks must be an object: each plugin’s code with the actions it asks for.')];
        }

        $errors = count($asks) > self::MOST_PLUGINS ? [__('A plugin can ask at most 5 other plugins to act.')] : [];

        foreach ($asks as $code => $names) {
            if (preg_match(self::CODE, (string) $code) !== 1) {
                $errors[] = __('asks names :code, which isn’t a plugin code.', ['code' => (string) $code]);
            }

            if (! is_array($names) || ! array_is_list($names) || $names === [] || count($names) > self::MOST) {
                $errors[] = __('asks.:code must list 1 to 20 action names.', ['code' => (string) $code]);

                continue;
            }

            foreach ($names as $name) {
                if (! is_string($name) || preg_match(self::NAME, $name) !== 1) {
                    $errors[] = __('asks.:code names an action that isn’t a name.', ['code' => (string) $code]);
                }
            }
        }

        return $errors;
    }

    /**
     * The actions the manifest asks for, as the consent record keeps them:
     * `code:action`, sorted, so a new name asks again and a name taken away
     * doesn't.
     *
     * @return list<string>
     */
    public static function consentLines(Manifest $manifest): array
    {
        $lines = [];

        foreach (self::asks($manifest) as $code => $names) {
            foreach ($names as $name) {
                $lines[] = "{$code}:{$name}";
            }
        }

        sort($lines);

        return $lines;
    }
}
