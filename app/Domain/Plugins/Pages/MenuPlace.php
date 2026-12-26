<?php

/**
 * Where a plugin belongs in the admin's menu, as its developer says (issue 1794):
 * the part it fits, Content, Structure or Manage, and whether it asks to stand
 * there for everyone who may use it. Whoever runs the site has the last word.
 *
 * @package Teme
 * @since   4.3.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Plugins\Pages;

use App\Domain\Navigation\NavSection;

final class MenuPlace
{
    /** What an area's `menu` and a page's `place` call each part of the menu. */
    private const array PARTS = [
        'content' => NavSection::Content,
        'site' => NavSection::Structure,
        'tools' => NavSection::Manage,
        'settings' => NavSection::Manage,
    ];

    /**
     * The part of the menu the plugin fits: its area's, else its first own page's, else Manage.
     *
     * @param  array<array-key, mixed>  $contributes
     */
    public static function of(array $contributes): NavSection
    {
        $area = is_array($contributes['area'] ?? null) ? ($contributes['area']['menu'] ?? null) : null;
        $said = is_string($area) ? $area : (self::ownPages($contributes)[0]['place'] ?? '');

        return self::PARTS[$said] ?? NavSection::Manage;
    }

    /**
     * Whether the plugin asks to be in everyone's menu. Only one with pages of
     * its own, beside its settings, may.
     *
     * @param  array<array-key, mixed>  $contributes
     */
    public static function asks(array $contributes): bool
    {
        return ($contributes['menuForEveryone'] ?? null) === true && self::hasPages($contributes);
    }

    /**
     * What is wrong with the manifest's `menuForEveryone`.
     *
     * @param  array<array-key, mixed>  $contributes
     *
     * @return list<string>
     */
    public static function errors(array $contributes): array
    {
        if (! array_key_exists('menuForEveryone', $contributes)) {
            return [];
        }

        if (! is_bool($contributes['menuForEveryone'])) {
            return [__('contributes.menuForEveryone must be true or false.')];
        }

        return $contributes['menuForEveryone'] && ! self::hasPages($contributes)
            ? [__('It asks to be in everyone’s menu, which only a plugin with an area or a page of its own can.')]
            : [];
    }

    /** @param  array<array-key, mixed>  $contributes */
    private static function hasPages(array $contributes): bool
    {
        return is_array($contributes['area'] ?? null) || self::ownPages($contributes) !== [];
    }

    /**
     * @param  array<array-key, mixed>  $contributes
     *
     * @return list<array{place: string}>
     */
    private static function ownPages(array $contributes): array
    {
        /** @var array<string, mixed> $contributes */
        return array_values(array_filter(DeclaredPages::entries($contributes), fn (array $page): bool => in_array($page['place'], DeclaredPages::MENU, true)));
    }
}
