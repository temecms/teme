<?php

/**
 * The admin's shared modules for a plugin's own pages (issue 821): the import map a plugin's
 * page is resolved through, and the small module behind each name, which hands over the
 * admin's own React, react-dom, JSX runtime, Inertia and kit. Each module's named exports
 * come from resources/js/kit/exports.json, written from the real modules, so a plugin's
 * import of any listed name works.
 *
 * @package Teme
 * @since   1.21.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Plugins\Pages;

use Illuminate\Support\Facades\File;

final class AdminKit
{
    /** The module file each name is served as, keyed by the module's key in the shared object. */
    public const array SPECIFIERS = [
        'react' => 'react',
        'react-dom' => 'react-dom',
        'react-jsx-runtime' => 'react/jsx-runtime',
        'inertia' => '@inertiajs/react',
        'kit' => '@teme/kit',
    ];

    /**
     * The import map's JSON: every name a plugin may import, each resolved to its shared module's
     * address, with a hash of the module's text as its version.
     */
    public static function importMapJson(): string
    {
        $imports = [];

        foreach (self::SPECIFIERS as $module => $specifier) {
            $imports[$specifier] = self::address($module);
        }

        return (string) json_encode(['imports' => $imports], JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    }

    /**
     * The address of one shared module, with its version.
     */
    public static function address(string $module): string
    {
        return '/admin/_kit/'.$module.'.js?v='.substr(hash('sha256', self::shim($module) ?? ''), 0, 12);
    }

    /**
     * The module's text: its named exports, taken from the admin's shared object, or null for a
     * name the admin does not share.
     */
    public static function shim(string $module): ?string
    {
        if (! array_key_exists($module, self::SPECIFIERS)) {
            return null;
        }

        $names = self::exports()[$module] ?? [];
        $named = array_values(array_filter($names, fn (string $name): bool => $name !== 'default' && preg_match('/^[A-Za-z_$][A-Za-z0-9_$]*$/', $name) === 1));
        $lines = [
            '// The admin’s own copy, shared once for the admin and every plugin (issue 821).',
            'const shared = globalThis.__TEME_KIT__['.json_encode($module, JSON_THROW_ON_ERROR).'];',
        ];

        if (in_array('default', $names, true)) {
            $lines[] = 'export default shared.default;';
        }

        if ($named !== []) {
            $lines[] = 'export const { '.implode(', ', $named).' } = shared;';
        }

        return implode("\n", $lines)."\n";
    }

    /**
     * The named exports of each shared module, from resources/js/kit/exports.json.
     *
     * @return array<string, list<string>>
     */
    private static function exports(): array
    {
        $path = base_path('resources/js/kit/exports.json');

        if (! File::isFile($path)) {
            return [];
        }

        $decoded = json_decode(File::get($path), true);

        return is_array($decoded) ? $decoded : [];
    }
}
