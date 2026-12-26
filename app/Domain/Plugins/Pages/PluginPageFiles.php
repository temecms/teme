<?php

/**
 * Says what Teme serves for a plugin's own admin page (issue 821): the built script or
 * stylesheet a page declares in contributes.pages, read from inside its package and
 * given with a hash of its content as its version. Anything else, a file not declared,
 * a plugin not enabled, or a link on the path, is refused.
 *
 * @package Teme
 * @since   1.21.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Plugins\Pages;

use App\Domain\Extensions\PackagePictures;
use App\Domain\Plugins\Layout\FormLayout;
use App\Domain\Plugins\PluginRecords;
use App\Domain\Plugins\PluginRegistry;
use App\Domain\Plugins\Styles\PluginStylesheet;
use InvalidArgumentException;

final class PluginPageFiles
{
    /** The cascade layer a page's stylesheet is wrapped in: below core's layers, as plugin styles are above them. */
    public const string LAYER = 'teme.plugins-admin';

    public function __construct(
        private readonly PluginRecords $records,
        private readonly PluginRegistry $registry,
        private readonly PluginStylesheet $stylesheets,
    ) {}

    /**
     * The served form of an enabled plugin's declared page file: its body, the content type
     * it is served as, and the hash of its content, or null when Teme doesn't serve the file.
     *
     * @return array{body: string, contentType: string, hash: string}|null
     */
    public function serve(string $code, string $file): ?array
    {
        $name = $this->nameOf($code);

        if ($name === null) {
            return null;
        }

        $picture = $this->picture($name, $file);

        if ($picture !== null) {
            return $picture;
        }

        if (! $this->declares($name, $file)) {
            return null;
        }

        try {
            $source = $this->stylesheets->source($name, $file);
        } catch (InvalidArgumentException) {
            return null;
        }

        if ($source === null) {
            return null;
        }

        $raw = (string) file_get_contents($source);
        $hash = substr(hash('sha256', $raw), 0, 12);

        if (str_ends_with($file, '.css')) {
            try {
                return ['body' => PluginStylesheet::wrap($raw, self::LAYER), 'contentType' => 'text/css; charset=UTF-8', 'hash' => $hash];
            } catch (InvalidArgumentException) {
                return null;
            }
        }

        return ['body' => $raw, 'contentType' => 'text/javascript; charset=UTF-8', 'hash' => $hash];
    }

    /**
     * The address of a picture the plugin's forms or pages show, or null when it isn't one of them or isn't there.
     *
     * @since 4.3.0
     */
    public function pictureUrl(string $code, string $path): ?string
    {
        $served = $this->serve($code, $path);

        return $served === null ? null : '/admin/_plugins/'.$code.'/'.implode('/', array_map(rawurlencode(...), explode('/', $path))).'?v='.$served['hash'];
    }

    /**
     * A picture one of the plugin's forms or pages shows, by the path its manifest gives; null for any other file.
     *
     * @return array{body: string, contentType: string, hash: string}|null
     */
    private function picture(string $name, string $file): ?array
    {
        $plugin = $this->registry->all()[$name] ?? null;

        if ($plugin?->manifest === null || ! in_array($file, FormLayout::pictures($plugin->manifest->contributes()), true)) {
            return null;
        }

        $found = PackagePictures::find($plugin->path, $file);

        if ($found === null) {
            return null;
        }

        $body = (string) file_get_contents($found['path']);

        return ['body' => $body, 'contentType' => $found['type'], 'hash' => substr(hash('sha256', $body), 0, 12)];
    }

    /**
     * The name of the enabled plugin with this code, or null when none is enabled.
     */
    private function nameOf(string $code): ?string
    {
        $name = null;

        foreach ($this->records->enabled() as $record) {
            if ((string) $record->code === $code) {
                $name = (string) $record->name;
            }
        }

        return $name;
    }

    /**
     * Whether one of the plugin's declared pages names this file as its script or stylesheet.
     */
    private function declares(string $name, string $file): bool
    {
        $manifest = $this->registry->all()[$name]->manifest ?? null;

        if ($manifest === null) {
            return false;
        }

        foreach (DeclaredPages::entries($manifest->contributes()) as $page) {
            if ($file === $page['entry'] || $file === $page['style']) {
                return true;
            }
        }

        return false;
    }
}
