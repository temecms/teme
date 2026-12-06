<?php

declare(strict_types=1);

namespace Tests\Fixtures\Plugins\Careless;

/**
 * Counts in statics: rule 1. Its own properties are its own business, not the plugin class's.
 */
final class Counter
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
        return new self;
    }
}
