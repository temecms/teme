<?php

/**
 * Whether a plugin's package is fit to be released (issue 1790): everything
 * that would stop a site using it, then what works today and will trouble
 * someone later. Reads its files and runs none of its code, so a plugin that
 * was never enabled, or isn't on this site, can be checked too.
 *
 * @package Teme
 * @since   4.4.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Plugins;

use App\Domain\Plugins\Workers\WorkerFinding;
use App\Domain\Updates\TemeVersion;

/**
 * @phpstan-type Report array{plugin: string, version: string, errors: list<string>, warnings: list<string>, asks: list<string>}
 */
final readonly class PluginCheck
{
    /** The manifest's keys whose value names a file, or files, of the package. */
    private const array FILES = ['entry', 'file', 'icon', 'image', 'pictures', 'screenshots', 'script', 'style', 'types'];

    public function __construct(private PluginRegistry $registry) {}

    /**
     * The report on the plugin with this Composer name or code, or in this folder; null when there is none.
     *
     * @return Report|null
     */
    public function run(string $given): ?array
    {
        $folder = $this->folder($given);

        if ($folder === null) {
            return null;
        }

        [$plugin, $worker] = $this->registry->in($folder);
        $manifest = $plugin->manifest;

        return [
            'plugin' => $plugin->name,
            'version' => $manifest?->version() ?? '',
            'errors' => $manifest === null ? $plugin->problems : [
                ...$plugin->problems,
                ...$this->packageErrors($folder),
                ...$this->missingFiles($manifest->raw(), $folder),
                ...$this->codeTaken($plugin),
                // Turning on a plugin that says it keeps nothing between requests is refused for each of these.
                ...($manifest->workerSafe() ? array_map(fn (WorkerFinding $finding): string => "{$finding->file}:{$finding->line}: {$finding->sentence}", $worker->findings) : []),
            ],
            'warnings' => $manifest === null ? [] : $this->warnings($manifest, $folder),
            'asks' => $manifest === null ? [] : [...$manifest->capabilities(), ...$manifest->hosts()],
        ];
    }

    private function folder(string $given): ?string
    {
        $path = realpath($given);

        if ($path !== false && is_dir($path)) {
            return $path;
        }

        return array_find($this->registry->all(), fn (FoundPlugin $plugin): bool => in_array($given, [$plugin->name, $plugin->code], true))?->path;
    }

    /**
     * What installing the package from Plugins › Add plugin would refuse in its composer.json.
     *
     * @return list<string>
     */
    private function packageErrors(string $folder): array
    {
        $file = $folder.'/composer.json';
        $composer = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;

        if (! is_array($composer)) {
            return [__('It has no readable composer.json, so it can’t be installed as a package.')];
        }

        $errors = [];

        if (($composer['type'] ?? null) !== 'teme-plugin') {
            $errors[] = __('composer.json must have "type": "teme-plugin".');
        }

        if (is_array($composer['autoload'] ?? null) && ($composer['autoload']['files'] ?? []) !== []) {
            $errors[] = __('composer.json declares autoload.files, which would run on every request. Register the code through the plugin’s class instead.');
        }

        return $errors;
    }

    /**
     * Each file the manifest names that isn't in the package.
     *
     * @param  array<array-key, mixed>  $manifest
     *
     * @return list<string>
     */
    private function missingFiles(array $manifest, string $folder): array
    {
        $missing = [];

        foreach ($this->named($manifest) as $path) {
            if (! is_file($folder.'/'.$path)) {
                $missing[$path] = __('The manifest names :file, which isn’t in the package.', ['file' => $path]);
            }
        }

        return array_values($missing);
    }

    /**
     * The package's files the manifest names, wherever it does. A name with no
     * ending, such as an icon of the admin's own set, is no file.
     *
     * @param  array<array-key, mixed>  $values
     *
     * @return list<string>
     */
    private function named(array $values, bool $files = false): array
    {
        $named = [];

        foreach ($values as $key => $value) {
            $here = $files || in_array($key, self::FILES, true);

            if (is_array($value)) {
                array_push($named, ...$this->named($value, $here && in_array($key, ['pictures', 'screenshots'], true)));
            } elseif ($here && is_string($value) && preg_match('~^[^:?#]+\.(css|gif|jpe?g|js|json|mjs|png|svg|webp)$~i', $value) === 1) {
                $named[] = $value;
            }
        }

        return $named;
    }

    /**
     * @return list<string>
     */
    private function codeTaken(FoundPlugin $plugin): array
    {
        $other = array_find($this->registry->all(), fn (FoundPlugin $one): bool => $one->code === $plugin->code && $one->name !== $plugin->name);

        return $other === null ? [] : [__('The code ":code" is already used by :plugin on this site.', ['code' => $plugin->code, 'plugin' => $other->name])];
    }

    /**
     * @return list<string>
     */
    private function warnings(Manifest $manifest, string $folder): array
    {
        $names = TemeVersion::namesTeme($manifest->teme());
        $warnings = $names === null ? [] : [$names];

        foreach (['README.md' => __('It has no README.md, which the directory shows as its Overview.'), 'CHANGELOG.md' => __('It has no CHANGELOG.md, so an update can’t say what is new.')] as $file => $line) {
            if (! is_file($folder.'/'.$file)) {
                $warnings[] = $line;
            }
        }

        return $warnings;
    }
}
