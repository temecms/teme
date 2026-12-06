<?php

declare(strict_types=1);

namespace Tests\Fixtures\Plugins\Careless\Local;

/**
 * The plugin's own Config, which shares a facade's short name and changes nothing of Laravel's.
 */
final class Config
{
    public static function set(string $key, string $value): string
    {
        return $key.$value;
    }

    public static function viaShortName(): string
    {
        return Config::set('local', 'only');
    }
}
