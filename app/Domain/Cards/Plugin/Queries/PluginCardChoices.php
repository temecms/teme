<?php

/**
 * The options a plugin gives one of its card's choice fields, for a card
 * in a region or an article, as the editor asks while it is filled in.
 *
 * @package Teme
 * @since   1.5.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Cards\Plugin\Queries;

use App\Domain\Cards\Plugin\PluginCards;
use App\Domain\Contents\Models\Content;
use App\Domain\Regions\RegionDeclarations;
use App\Domain\Themes\ThemeRegistry;
use App\Domain\Types\CoreTypes;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Gate;
use Teme\Contracts\Cards\CardChoice;
use Teme\Contracts\Cards\CardRegion;

/**
 * The options a plugin gives one of its card's choice fields while the
 * card is filled in (docs/guides/developers/plugins/cards.md), told the
 * region the card is in and its size, or an empty region for an article
 * (issue 1139); asked within PluginCards' budget.
 */
final readonly class PluginCardChoices
{
    public function __construct(
        private PluginCards $cards,
        private ThemeRegistry $themes,
        private RegionDeclarations $declarations,
    ) {}

    /**
     * The options, each {value, label, hint, fits}; null when no running
     * plugin offers the card there, or no theme declares the region.
     * Refuses a person who may not edit the item.
     *
     *
     * @return list<array{value: string, label: string, hint: string|null, fits: bool|null}>|null
     *
     * @throws AuthorizationException
     */
    public function for(string $contentId, string $card, string $field, string $search, ?Authenticatable $person): ?array
    {
        $content = Content::query()->find($contentId);

        if ($content === null) {
            return null;
        }

        Gate::forUser($person)->authorize('update', $content);

        $definition = $this->cards->find($card);
        $inRegion = $content->type === CoreTypes::REGION;

        if ($definition === null || ! in_array($inRegion ? 'regions' : 'articles', $definition->places, true)) {
            return null;
        }

        $region = $inRegion ? $this->region((string) $content->slug) : new CardRegion('', '');

        return $region === null ? null : array_map(fn (CardChoice $choice): array => [
            'value' => $choice->value,
            'label' => $choice->label,
            'hint' => $choice->hint,
            'fits' => $choice->fits,
        ], $this->cards->choices($definition, $field, $region, mb_substr($search, 0, 100)));
    }

    /**
     * The region a theme declares under this content slug, or null.
     */
    private function region(string $slug): ?CardRegion
    {
        foreach ($this->themes->all() as $theme) {
            $prefix = $theme->code.'--';
            $declared = str_starts_with($slug, $prefix) ? ($this->declarations->for($theme)[substr($slug, strlen($prefix))] ?? null) : null;

            if ($declared !== null) {
                return RegionDeclarations::cardRegion($theme->code, substr($slug, strlen($prefix)), $declared);
            }
        }

        return null;
    }
}
