<?php

/**
 * Lets a plugin's tests use its classes before plugin() is called: finds the
 * plugin a test file belongs to and loads the folders its composer.json's
 * psr-4 names, as Teme does when it starts the plugin.
 *
 * @package Teme
 * @since   next
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\Testing;

use Composer\Autoload\ClassLoader;

final class PluginClasses
{
    /** How many folders above a test file the plugin's own is looked for. */
    private const int FURTHEST = 8;

    /** @var array<string, true> the plugin folders whose classes load already */
    private static array $loaded = [];

    /**
     * Returns the folder holding teme-plugin.json that this file is in, the
     * nearest one above it, or null when it is in no plugin.
     */
    public static function folderOf(string $file): ?string
    {
        $folder = dirname($file);

        for ($up = 0; $up < self::FURTHEST; $up++) {
            if (is_file($folder.'/teme-plugin.json')) {
                return $folder;
            }

            if (dirname($folder) === $folder) {
                return null;
            }

            $folder = dirname($folder);
        }

        return null;
    }

    /**
     * Loads the classes of the plugin in this folder from now on.
     */
    public static function load(string $folder): void
    {
        if (isset(self::$loaded[$folder])) {
            return;
        }

        self::$loaded[$folder] = true;
        $composer = json_decode((string) @file_get_contents($folder.'/composer.json'), true);
        $loader = new ClassLoader;

        foreach (is_array($composer['autoload']['psr-4'] ?? null) ? $composer['autoload']['psr-4'] : [] as $prefix => $folders) {
            $loader->addPsr4((string) $prefix, array_map(fn (mixed $each): string => $folder.'/'.$each, (array) $folders));
        }

        $loader->register();
    }
}
