<?php

declare(strict_types=1);

namespace Tests\Fixtures\Plugins\Newsstand;

use RuntimeException;
use Teme\Contracts\Admin\FieldChoice;
use Teme\Contracts\Admin\OffersFieldChoices;
use Teme\Contracts\Hooks\Hooks;
use Teme\Contracts\Plugins\Plugin;

/**
 * A fixture plugin whose field on posts takes its choices from the plugin.
 */
final class Newsstand implements OffersFieldChoices, Plugin
{
    /** @var array<string, string>|null the sections it lists, or null to fail */
    public static ?array $sections = ['sports' => 'Sports', 'local' => 'Local news'];

    /** @var list<string> what it was asked for, as form.field */
    public static array $asked = [];

    public static function reset(): void
    {
        self::$sections = ['sports' => 'Sports', 'local' => 'Local news'];
        self::$asked = [];
    }

    public function register(Hooks $hooks): void {}

    public function fieldChoices(string $form, string $field): array
    {
        self::$asked[] = "{$form}.{$field}";

        if (self::$sections === null) {
            throw new RuntimeException('The service is down.');
        }

        return array_map(fn (string $value, string $label): FieldChoice => new FieldChoice($value, $label), array_keys(self::$sections), self::$sections);
    }
}
