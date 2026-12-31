<?php

/**
 * What a theme's region draws on the page: its published content as HTML,
 * and what plugins place before and after it. Built once per page and
 * remembered, so asking whether a region has anything to draw and then
 * drawing it costs one render and one read, however many times a template
 * asks.
 *
 * @package Teme
 * @since   1.7.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Regions;

use App\Domain\Plugins\Styles\PluginStyleUsage;
use App\Domain\Site\Insertions\PageInsertions;
use App\Domain\Site\ViewModels\Block;
use App\Domain\Themes\ActiveTheme;
use Teme\Contracts\Insertions\PagePosition;

final readonly class RegionDrawing
{
    public function __construct(
        private ActiveTheme $active,
        private RegionDeclarations $declarations,
        private Regions $regions,
        private RegionDraw $draw,
    ) {}

    /**
     * The region as the page draws it. `html` is its own content, null when
     * the region is empty or unpublished, and `cards` the same card by card; `before` and `after` what plugins
     * place around it, '' for none, which is drawn also when it is empty;
     * `undeclared` whether the theme's manifest lacks the region while the
     * site is not in production; `minWidth` the viewport width a region
     * with content waits for, in pixels, or null when it is drawn in the
     * page; `start` and `end` what plugins place inside the region, before
     * and after its content, '' for none, drawn only where the region has
     * content and does not wait for a width.
     *
     * @return array{html: string|null, cards: list<Block>, before: string, after: string, start: string, end: string, undeclared: bool, minWidth: int|null}
     */
    public function for(string $name): array
    {
        return $this->regions->drawn($name, fn (): array => $this->build($name));
    }

    /**
     * Whether the region draws anything at all: its own content, or
     * something a plugin places before or after it.
     */
    public function hasContent(string $name): bool
    {
        $drawn = $this->for($name);

        return $drawn['html'] !== null || trim($drawn['before'].$drawn['after']) !== '';
    }

    /**
     * The region card by card, in the order its page draws them, with what
     * plugins place around and inside it among them, each `inserted` (issue
     * 1952). None for a region that waits for a width: it is loaded as one.
     *
     * @return list<Block>
     *
     * @since 5.0.0
     */
    public function cards(string $name): array
    {
        $drawn = $this->for($name);
        $placed = fn (string $html): array => trim($html) === '' ? [] : [new Block('', [], $html, true)];

        return $drawn['minWidth'] !== null ? [] : [
            ...$placed($drawn['before']), ...$placed($drawn['start']),
            ...($drawn['html'] === null ? [] : $drawn['cards']),
            ...$placed($drawn['end']), ...$placed($drawn['after']),
        ];
    }

    /**
     * @return array{html: string|null, cards: list<Block>, before: string, after: string, start: string, end: string, undeclared: bool, minWidth: int|null}
     */
    private function build(string $name): array
    {
        $theme = $this->active->get();
        $declaration = $theme === null ? null : ($this->declarations->for($theme)[$name] ?? null);
        $declared = $declaration !== null;
        // A region that waits for a width is drawn here all the same: its cards' styles and its scripts' hashes and hosts are
        // noted for this page's head and policy, though the component prints only a placeholder (docs/guides/developers/themes/regions.md).
        $waitsForWidth = $declared && ($declaration['minWidth'] ?? null) !== null;
        // Its plugin outputs are kept apart, so their scripts come with the region's fragment rather than the page.
        $cards = ! $declared ? [] : ($waitsForWidth
            ? app(PluginStyleUsage::class)->whileWaiting(fn (): array => $this->draw->cards($theme, $name, $declaration))
            : $this->draw->cards($theme, $name, $declaration));
        $html = implode('', array_map(fn (Block $card): string => $card->html, $cards));
        $before = '';
        $after = '';
        $start = '';
        $end = '';

        if ($declared) {
            $insertions = app(PageInsertions::class);

            foreach ($insertions->at(PagePosition::REGION) as $entry) {
                $at = $entry['insertion']->at;

                if (($at->args['slug'] ?? null) === $name) {
                    $drawn = $insertions->draw($entry);
                    ($at->args['where'] ?? 'after') === 'before' ? $before .= $drawn : $after .= $drawn;
                }
            }

            $own = trim($html) === '' ? null : $html;
            $waits = ($declaration['minWidth'] ?? null) !== null;

            // A region that waits for a width draws nothing inside, so nothing loads before the width is reached.
            foreach ($insertions->at(PagePosition::REGION_START, PagePosition::REGION_END) as $entry) {
                $at = $entry['insertion']->at;

                if ($own === null || $waits || ($at->args['slug'] ?? null) !== $name) {
                    continue;
                }

                $at->kind === PagePosition::REGION_START ? $start .= $insertions->draw($entry) : $end .= $insertions->draw($entry);
            }
        }

        $html = trim($html) === '' ? null : $html;

        return [
            'html' => $html,
            'cards' => $cards,
            'before' => $before,
            'after' => $after,
            'start' => $start,
            'end' => $end,
            'undeclared' => $theme !== null && ! $declared && ! app()->isProduction(),
            'minWidth' => $html === null ? null : ($declaration['minWidth'] ?? null),
        ];
    }
}
