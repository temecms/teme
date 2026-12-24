<?php

/**
 * The order of plugins' parts where several share a place of the admin (issue
 * 1362): one order for everyone, set by whoever manages plugins. A part nobody
 * placed comes after those that were, as the plugins come. A place is where a
 * part sits, with its position on the screen, such as `list.top`.
 *
 * @package Teme
 * @since   2.14.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Plugins\Pages;

use Illuminate\Support\Facades\DB;

final readonly class PartOrder
{
    /**
     * Every place several parts can share, with its name.
     *
     * @return array<string, string>
     */
    public static function places(): array
    {
        return [
            'list.top' => __('Above a list'),
            'list.bottom' => __('Below a list'),
            'editor' => __('Beside an article'),
            'picker' => __('Tabs in the picture picker'),
            'media.top' => __('Above a file’s details'),
            'media.bottom' => __('Below a file’s details'),
            'settings-page.top' => __('Above a Settings page'),
            'settings-page.bottom' => __('Below a Settings page'),
            'any-screen.top' => __('Above a screen'),
            'any-screen.bottom' => __('Below a screen'),
            'any-screen.side' => __('Beside a screen'),
        ];
    }

    /** The place of a part, from where it is declared and its position there. */
    public static function placeOf(string $spot, ?string $at): string
    {
        return $at === null ? $spot : "{$spot}.{$at}";
    }

    /** What a part is called in an order. */
    public static function partKey(string $code, string $id): string
    {
        return "{$code}:{$id}";
    }

    /**
     * The parts of one spot in their order; asks the database only where there are two to order.
     *
     * @template T of array{code: string, id: string, at: string|null, ...}
     *
     * @param  list<T>  $parts
     *
     * @return list<T>
     */
    public function sort(string $spot, array $parts): array
    {
        $places = array_count_values(array_map(fn (array $part): string => self::placeOf($spot, $part['at']), $parts));
        $shared = array_keys(array_intersect_key(array_filter($places, fn (int $count): bool => $count > 1), self::places()));

        if ($shared === []) {
            return $parts;
        }

        $ranks = [];

        foreach ($shared as $place) {
            $ranks[$place] = array_flip($this->saved($place));
        }

        $rank = fn (array $part): int => $ranks[self::placeOf($spot, $part['at'])][self::partKey($part['code'], $part['id'])] ?? PHP_INT_MAX;
        usort($parts, fn (array $one, array $other): int => $rank($one) <=> $rank($other));

        return $parts;
    }

    /**
     * The order saved for a place, or none.
     *
     * @return list<string>
     */
    public function saved(string $place): array
    {
        $parts = json_decode((string) DB::table('plugin_part_orders')->where('place', $place)->value('parts'), true);

        return is_array($parts) ? array_values(array_filter($parts, is_string(...))) : [];
    }
}
