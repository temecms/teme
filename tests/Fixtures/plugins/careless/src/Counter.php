<?php

declare(strict_types=1);

namespace Tests\Fixtures\Plugins\Careless;

/**
 * Counts in statics: rule 1. Its own properties are its own business, not
 * the plugin class's. Not final, so that static:: and new static stay as written.
 */
class Counter
{
    public const int MOST = 10;

    private static array $seen = [];

    private array $ids = [];

    public function add(string $id): void
    {
        static $calls = 0;
        $calls++;
        self::$seen[] = $id;
        $this->ids[] = $id;
    }

    public static function make(): static
    {
        return new static;
    }

    public static function from(object $o): static
    {
        $limit = static fn (): int => static::MOST;
        $check = static function (int $n) use ($limit): bool {
            return $n <= $limit();
        };

        return $o instanceof static && $check(1) ? $o : new static;
    }
}
