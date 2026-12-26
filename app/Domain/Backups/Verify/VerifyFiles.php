<?php

/**
 * The test restore's private work folder, storage/app/verify/{ulid}, mode 0700: the dump and the media files read back, each removed by its known name, then the folder; never a listing (NoStorageListingTest).
 *
 * @package Teme
 * @since   0.7.0-alpha.2
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Backups\Verify;

use Illuminate\Support\Str;
use InvalidArgumentException;
use RuntimeException;

final class VerifyFiles
{
    /** @var array<string, true> */
    private array $names = [];

    /** A folder untouched for this long belongs to a run that died: no test restore takes a day. */
    private const int DEAD_AFTER_SECONDS = 86400;

    private function __construct(public readonly string $folder) {}

    public static function make(): self
    {
        self::sweep();
        $folder = storage_path('app/verify/'.Str::lower((string) Str::ulid()));

        if (! is_dir($folder)) {
            @mkdir($folder, 0700, true);
        }

        @chmod($folder, 0700);

        if (! is_dir($folder)) {
            throw new RuntimeException("Teme couldn’t make the folder {$folder}.");
        }

        $files = new self($folder);
        // A fatal error skips the caller's finally, and the dump isn't encrypted (issue 1576).
        register_shutdown_function($files->remove(...));

        return $files;
    }

    /**
     * Removes the folders runs that were killed left behind (issue 1576).
     */
    private static function sweep(): void
    {
        foreach (glob(storage_path('app/verify/*'), GLOB_ONLYDIR) ?: [] as $folder) {
            $files = array_filter(glob($folder.'/*') ?: [], is_file(...));
            $touched = max([(int) @filemtime($folder), ...array_map(fn (string $file): int => (int) @filemtime($file), $files)]);

            if (! Str::isUlid(basename($folder)) || $touched > time() - self::DEAD_AFTER_SECONDS) {
                continue;
            }

            foreach ($files as $file) {
                @unlink($file);
            }

            @rmdir($folder);
        }
    }

    /**
     * The full path of a work file, remembered so remove() can delete it.
     */
    public function path(string $name): string
    {
        if (preg_match('/^[a-z0-9.-]+$/', $name) !== 1 || str_contains($name, '..')) {
            throw new InvalidArgumentException("A work file’s name is letters, digits, dots and hyphens: [{$name}].");
        }

        $this->names[$name] = true;

        return $this->folder.DIRECTORY_SEPARATOR.$name;
    }

    public function forget(string $name): void
    {
        $path = $this->path($name);

        if (is_file($path)) {
            unlink($path);
        }

        unset($this->names[$name]);
    }

    public function remove(): void
    {
        foreach (array_keys($this->names) as $name) {
            $path = $this->folder.DIRECTORY_SEPARATOR.$name;

            if (is_file($path)) {
                unlink($path);
            }
        }

        $this->names = [];

        if (is_dir($this->folder)) {
            rmdir($this->folder);
        }
    }
}
