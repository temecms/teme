<?php

/**
 * Makes a new theme from the blank starter in `docs/examples/themes/blank`: copies it into a folder of its own,
 * gives it the code, name and author, and, for a Composer package, a composer.json. It writes no site state.
 *
 * @package Teme
 * @since   1.22.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Themes;

use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Str;
use RuntimeException;

final readonly class ThemeScaffold
{
    /** What a theme's code may be, as the manifest's validator words it. */
    private const string CODE = '/^[a-z0-9][a-z0-9-]{1,39}$/';

    public function __construct(private ThemeRegistry $themes, private Filesystem $files) {}

    /**
     * The folder the blank starter is kept in.
     */
    public function starter(): string
    {
        return base_path('docs/examples/themes/blank');
    }

    /**
     * Returns why a theme with this code can't be made in this parent folder, or null when it can: the code isn't
     * one a theme may have, a theme already has it, or the folder is there.
     */
    public function refusal(string $code, string $parent): ?string
    {
        return match (true) {
            preg_match(self::CODE, $code) !== 1 => __('A theme’s code is two to forty lowercase letters, digits and single hyphens, starting and ending with a letter or a digit.'),
            $this->themes->find($code) !== null => __('A theme with the code “:code” is already installed.', ['code' => $code]),
            $this->files->exists($parent.'/'.$code) => __('The folder :folder already exists.', ['folder' => $parent.'/'.$code]),
            ! $this->files->isDirectory($this->starter()) => __('The blank starter theme is not in this install (docs/examples/themes/blank). Run this from a checkout of Teme.'),
            default => null,
        };
    }

    /**
     * Copies the starter into `{parent}/{code}`, names it, and returns the folder. A package also gets a
     * composer.json of type teme-theme. Call refusal() first.
     *
     * @throws RuntimeException when the folder can't be made
     */
    public function create(string $code, string $name, string $author, string $parent, bool $package): string
    {
        $folder = $parent.'/'.$code;

        if (! $this->files->copyDirectory($this->starter(), $folder)) {
            throw new RuntimeException(__('The folder :folder could not be made.', ['folder' => $folder]));
        }

        $path = $folder.'/teme-theme.json';
        $manifest = json_decode((string) $this->files->get($path), true, 512, JSON_THROW_ON_ERROR);
        $manifest['code'] = $code;
        $manifest['name'] = $name;
        $manifest['author'] = $author;
        $manifest['description'] = $name.', a Teme theme.';
        $this->files->put($path, json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)."\n");

        $this->files->put($folder.'/README.md', "# {$name}\n\nA Teme theme. Check it with `php artisan teme:theme:check {$code}`.\n");

        if ($package) {
            $composer = [
                'name' => (Str::slug($author) ?: 'your-vendor').'/theme-'.$code,
                'description' => $manifest['description'],
                'type' => 'teme-theme',
                'license' => 'MIT',
            ];
            $this->files->put($folder.'/composer.json', json_encode($composer, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)."\n");
        }

        return $folder;
    }
}
