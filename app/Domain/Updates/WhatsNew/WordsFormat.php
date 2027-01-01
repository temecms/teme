<?php

/**
 * What a release says of itself, for the person who runs the site (issue
 * 1918): one to three highlights, each with where to find it and perhaps a
 * picture, then the smaller changes, one line each. Written in
 * resources/whats-new/{version}, and carried by the release as one file with
 * its pictures inside. Every rule of both is here, for the release that writes
 * the file and the site that reads one; it needs nothing of the application,
 * so scripts/whats-new.php runs it on a bare PHP.
 *
 * @package Teme
 * @since   5.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Updates\WhatsNew;

final class WordsFormat
{
    /** The file's name, as the release carries it. */
    public const string FILE = 'whats-new.json';

    /** The largest such file a site reads, in bytes: three pictures, as text, and the words. */
    public const int MOST_BYTES = 2_097_152;

    public const int MOST_HIGHLIGHTS = 3;

    public const int MOST_SMALL = 30;

    /** The largest picture, in bytes and in pixels across. */
    public const int MOST_PICTURE_BYTES = 409_600;

    public const int MOST_PICTURE_WIDTH = 1_600;

    /** What a picture may be, by what its own bytes say. */
    public const array PICTURES = [IMAGETYPE_PNG => 'image/png', IMAGETYPE_JPEG => 'image/jpeg', IMAGETYPE_WEBP => 'image/webp'];

    /** The longest each of a highlight's texts is, in characters. */
    private const array TEXTS = ['title' => 80, 'words' => 300, 'where' => 60, 'opens' => 80];

    private const int LONGEST_ALT = 200;

    private const int LONGEST_LINE = 200;

    /**
     * The words, checked, and the pictures' bytes in the highlights' order;
     * or what is wrong with them, a sentence each.
     *
     * @param  callable(array<string, mixed>): ?string  $bytes  a picture's bytes from its entry, null when there are none
     *
     * @return array{words: array{highlights: list<array{title: string, words: string, where: string, opens: string, picture: array{alt: string, width: int, height: int, type: string}|null}>, small: list<string>}, pictures: list<string|null>, problems: list<string>}
     */
    public static function read(mixed $data, callable $bytes): array
    {
        $problems = [];
        $data = is_array($data) ? $data : [];
        $given = is_array($data['highlights'] ?? null) ? array_values($data['highlights']) : [];
        $lines = is_array($data['small'] ?? null) ? array_values($data['small']) : [];
        $highlights = [];
        $pictures = [];

        if ($given === [] && $lines === []) {
            $problems[] = 'It says nothing: give it highlights, or smaller changes.';
        }

        if (count($given) > self::MOST_HIGHLIGHTS) {
            $problems[] = 'It has more than '.self::MOST_HIGHLIGHTS.' highlights.';
        }

        if (count($lines) > self::MOST_SMALL) {
            $problems[] = 'It has more than '.self::MOST_SMALL.' smaller changes.';
        }

        foreach (array_slice($given, 0, self::MOST_HIGHLIGHTS) as $at => $entry) {
            $entry = is_array($entry) ? $entry : [];
            $name = 'Highlight '.($at + 1);
            $texts = [];

            foreach (self::TEXTS as $key => $longest) {
                $texts[$key] = self::text($entry[$key] ?? null, $longest);

                if ($texts[$key] === null) {
                    $problems[] = "{$name} needs {$key}, of at most {$longest} characters.";
                }
            }

            $picture = null;
            $pictures[$at] = null;

            if (isset($entry['picture'])) {
                [$picture, $pictures[$at], $wrong] = self::picture(is_array($entry['picture']) ? $entry['picture'] : [], $bytes);
                $problems = [...$problems, ...array_map(fn (string $problem): string => "{$name}’s picture {$problem}", $wrong)];
            }

            $highlights[] = ['title' => $texts['title'] ?? '', 'words' => $texts['words'] ?? '', 'where' => $texts['where'] ?? '', 'opens' => $texts['opens'] ?? '', 'picture' => $picture];
        }

        $small = [];

        foreach (array_slice($lines, 0, self::MOST_SMALL) as $at => $line) {
            $line = self::text($line, self::LONGEST_LINE);

            if ($line === null) {
                $problems[] = 'Smaller change '.($at + 1).' must be a line of at most '.self::LONGEST_LINE.' characters.';
            } else {
                $small[] = $line;
            }
        }

        return ['words' => ['highlights' => $highlights, 'small' => $small], 'pictures' => $pictures, 'problems' => $problems];
    }

    /**
     * The words in a folder of resources/whats-new, its pictures the files
     * beside them; null when the version has no folder.
     *
     * @return array{words: array{highlights: list<array{title: string, words: string, where: string, opens: string, picture: array{alt: string, width: int, height: int, type: string}|null}>, small: list<string>}, pictures: list<string|null>, problems: list<string>}|null
     */
    public static function inFolder(string $folder): ?array
    {
        $file = "{$folder}/words.json";

        return is_file($file)
            ? self::read(json_decode((string) file_get_contents($file), true), function (array $picture) use ($folder): ?string {
                $name = $picture['file'] ?? null;

                // A name beside the words, never a path.
                return is_string($name) && preg_match('/^[a-z0-9][a-z0-9-]*\.(?:png|jpg|webp)$/D', $name) === 1 && is_file("{$folder}/{$name}")
                    ? (string) file_get_contents("{$folder}/{$name}")
                    : null;
            })
            : null;
    }

    /**
     * The file a release carries, from words that were read without a problem.
     *
     * @param  array{highlights: list<array{title: string, words: string, where: string, opens: string, picture: array{alt: string, width: int, height: int, type: string}|null}>, small: list<string>}  $words
     * @param  list<string|null>  $pictures
     */
    public static function file(string $version, array $words, array $pictures): string
    {
        foreach ($words['highlights'] as $at => $highlight) {
            if ($highlight['picture'] !== null) {
                $words['highlights'][$at]['picture']['data'] = base64_encode((string) ($pictures[$at] ?? ''));
            }
        }

        return json_encode(['format' => 1, 'version' => $version, ...$words], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /**
     * The words and pictures in such a file, or null for one that isn't this
     * version's, is of a later format, or breaks a rule.
     *
     * @return array{words: array{highlights: list<array{title: string, words: string, where: string, opens: string, picture: array{alt: string, width: int, height: int, type: string}|null}>, small: list<string>}, pictures: list<string|null>}|null
     */
    public static function fromFile(string $version, string $contents): ?array
    {
        $data = strlen($contents) > self::MOST_BYTES ? null : json_decode($contents, true);

        if (! is_array($data) || ($data['format'] ?? null) !== 1 || ($data['version'] ?? null) !== $version) {
            return null;
        }

        $read = self::read($data, function (array $picture): ?string {
            $found = is_string($picture['data'] ?? null) ? base64_decode($picture['data'], true) : false;

            return $found === false || $found === '' ? null : $found;
        });

        return $read['problems'] === [] ? ['words' => $read['words'], 'pictures' => $read['pictures']] : null;
    }

    /**
     * @param  array<array-key, mixed>  $entry
     * @param  callable(array<string, mixed>): ?string  $bytes
     *
     * @return array{array{alt: string, width: int, height: int, type: string}|null, string|null, list<string>}
     */
    private static function picture(array $entry, callable $bytes): array
    {
        $alt = self::text($entry['alt'] ?? null, self::LONGEST_ALT);
        $problems = $alt === null ? ['needs alt, what it shows, of at most '.self::LONGEST_ALT.' characters.'] : [];
        /** @var array<string, mixed> $entry */
        $data = $bytes($entry);

        if ($data === null) {
            return [null, null, [...$problems, 'is missing.']];
        }

        $size = @getimagesizefromstring($data);
        $type = is_array($size) ? (self::PICTURES[$size[2]] ?? null) : null;

        if (! is_array($size) || $type === null) {
            return [null, null, [...$problems, 'must be a PNG, a JPEG or a WebP.']];
        }

        if (strlen($data) > self::MOST_PICTURE_BYTES) {
            $problems[] = 'is larger than '.intdiv(self::MOST_PICTURE_BYTES, 1024).' KB.';
        }

        if ($size[0] > self::MOST_PICTURE_WIDTH) {
            $problems[] = 'is wider than '.self::MOST_PICTURE_WIDTH.' pixels.';
        }

        return [['alt' => $alt ?? '', 'width' => $size[0], 'height' => $size[1], 'type' => $type], $data, $problems];
    }

    /** A line of text with something in it, no longer than this; null for anything else. */
    private static function text(mixed $value, int $longest): ?string
    {
        $text = is_string($value) ? trim($value) : '';

        return $text === '' || str_contains($text, "\n") || preg_match('/^.{1,'.$longest.'}$/Du', $text) !== 1 ? null : $text;
    }
}
