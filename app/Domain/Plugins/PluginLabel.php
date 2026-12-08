<?php

/**
 * A plugin's name as people read it, in their language: its manifest's label,
 * or its package name when it is no longer installed.
 *
 * @package Teme
 * @since   1.20.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Plugins;

final class PluginLabel
{
    /**
     * The label of the plugin with this package name and code, in the locale.
     */
    public static function of(string $name, string $code, string $locale): string
    {
        $manifest = app(PluginRegistry::class)->find($name)?->manifest;

        return $manifest === null ? $name : ManifestText::for($code)->text($manifest->label(), $locale);
    }
}
