<?php

/**
 * The one-use tokens a tool's preview gives, which its run hands back
 * (issue 785). Kept in the cache for 10 minutes, never in a table.
 *
 * @package Teme
 * @since   1.17.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Plugins\Tools;

use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;
use Teme\Contracts\Tools\ToolChange;
use Teme\Contracts\Tools\ToolPreview;

/**
 * Issues a preview's token, bound to the key, the person, the plugin, the
 * tool, the input's hash and the preview's hash, and takes it back once:
 * a token taken, or past its 10 minutes, is gone. The cache holds only a
 * hash of the token, and plain values.
 */
final class ToolTokens
{
    /** How long a token lasts, in seconds. */
    public const int SECONDS = 600;

    /** The cache key's prefix. */
    private const string PREFIX = 'plugin-tool-token:';

    /**
     * A new token for this binding.
     *
     * @param  array{key: string, person: string, plugin: string, tool: string, input: string, preview: string}  $binding
     */
    public static function issue(array $binding): string
    {
        $token = bin2hex(random_bytes(32));

        Cache::put(self::PREFIX.hash('sha256', $token), $binding, self::SECONDS);

        return $token;
    }

    /**
     * The token's binding, taken so no one can use it again; null when it
     * was never issued, was taken already, or has expired.
     *
     * @return array{key: string, person: string, plugin: string, tool: string, input: string, preview: string}|null
     *
     * @throws LockTimeoutException when another run holds the token's lock too long
     */
    public static function take(string $token): ?array
    {
        $key = self::PREFIX.hash('sha256', $token);

        // Two runs with one token: the lock lets one of them have it.
        $binding = Cache::lock($key.':taking', 10)->block(5, function () use ($key): mixed {
            $binding = Cache::get($key);
            Cache::forget($key);

            return $binding;
        });

        if (! is_array($binding)) {
            return null;
        }

        /** @var array{key: string, person: string, plugin: string, tool: string, input: string, preview: string} $binding */
        return $binding;
    }

    /**
     * The input's hash: its JSON with every object's keys in order.
     *
     * @param  array<string, mixed>  $input
     */
    public static function inputHash(array $input): string
    {
        return hash('sha256', (string) json_encode(self::ordered($input), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION));
    }

    /**
     * The preview's hash: its summary and every change, in order.
     */
    public static function previewHash(ToolPreview $preview): string
    {
        return hash('sha256', (string) json_encode([
            $preview->summary,
            array_map(fn (ToolChange $change): array => [$change->kind, $change->what, $change->subjectId], $preview->changes),
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
    }

    /**
     * The value with every object's keys sorted, lists kept in their order.
     */
    private static function ordered(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }

        if (! array_is_list($value)) {
            ksort($value, SORT_STRING);
        }

        return array_map(self::ordered(...), $value);
    }
}
