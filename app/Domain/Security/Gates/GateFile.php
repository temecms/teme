<?php

/**
 * The compiled gates file: every enabled security plugin's rule set as a PHP
 * array of packed ranges, which OPcache keeps in shared memory, in the
 * folder every process of the site shares. Each version is a file of its own,
 * named by its content, and a one-line `current` file names the one in use,
 * so a server that never checks a file's time still reads a new version.
 *
 * @package Teme
 * @since   1.11.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Security\Gates;

use RuntimeException;
use Throwable;

final class GateFile
{
    /** Versions kept besides the one in use, for a request that read `current` just before it changed. */
    private const int KEPT = 2;

    /**
     * The rule sets the file in use holds, by plugin code; none when there is
     * no file, or it can't be read.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function sets(): array
    {
        $folder = self::folder();
        $name = @file_get_contents($folder.'/current');

        if (! is_string($name) || preg_match('/^rules-[0-9a-f]{40}\.php$/D', $name = trim($name)) !== 1) {
            return [];
        }

        // A file that won't load gates nothing, rather than failing every request (issue 357).
        try {
            $sets = @include $folder.'/'.$name;
        } catch (Throwable $failure) {
            report($failure);

            return [];
        }

        return is_array($sets) ? $sets : [];
    }

    /**
     * Writes these rule sets as the file in use, unless it already holds
     * them; returns whether it wrote. No rule set at all leaves no file.
     *
     * @param  array<string, array<string, mixed>>  $sets
     *
     * @throws RuntimeException when the folder can't be written
     */
    public static function write(array $sets): bool
    {
        $folder = self::folder();
        ksort($sets);
        $source = "<?php\n\n// Written by Teme from the security plugins' rule sets; never edit it.\n\nreturn ".self::export($sets).";\n";
        $name = $sets === [] ? '' : 'rules-'.sha1($source).'.php';

        if ((string) @file_get_contents($folder.'/current') === $name) {
            return false;
        }

        if (! is_dir($folder) && ! @mkdir($folder, 0755, true) && ! is_dir($folder)) {
            throw new RuntimeException("The gates folder {$folder} can't be made.");
        }

        if ($name !== '' && ! is_file($folder.'/'.$name)) {
            self::place($folder.'/'.$name, $source);
        }

        self::place($folder.'/current', $name);
        self::prune($folder, $name);

        return true;
    }

    /**
     * The folder the file lives in.
     */
    public static function folder(): string
    {
        return rtrim((string) config('teme.gates.path'), '/');
    }

    /**
     * Writes a whole file under a name of its own, then moves it into place.
     */
    private static function place(string $path, string $contents): void
    {
        $partial = $path.'.'.bin2hex(random_bytes(6)).'.part';

        if (@file_put_contents($partial, $contents) === false || ! @rename($partial, $path)) {
            @unlink($partial);

            throw new RuntimeException("The gates file {$path} can't be written.");
        }
    }

    /**
     * Removes all but the newest versions besides the one in use.
     */
    private static function prune(string $folder, string $current): void
    {
        $older = array_values(array_filter(glob($folder.'/rules-*.php') ?: [], fn (string $path): bool => basename($path) !== $current));
        usort($older, fn (string $a, string $b): int => filemtime($b) <=> filemtime($a));

        foreach (array_slice($older, self::KEPT) as $path) {
            @unlink($path);
        }
    }

    /**
     * A PHP literal for the value: a string of anything but plain printable
     * characters is written byte by byte, so packed ranges stay one literal.
     */
    private static function export(mixed $value): string
    {
        if (is_array($value)) {
            $items = [];

            foreach ($value as $key => $item) {
                $items[] = self::export($key).' => '.self::export($item);
            }

            return '['.implode(', ', $items).']';
        }

        if (is_string($value) && preg_match('/^[\x20-\x7E]*$/D', $value) !== 1) {
            return '"'.implode('', array_map(fn (string $byte): string => sprintf('\\x%02x', ord($byte)), str_split($value))).'"';
        }

        return var_export($value, true);
    }
}
