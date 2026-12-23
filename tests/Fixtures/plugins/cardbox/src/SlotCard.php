<?php

declare(strict_types=1);

namespace Tests\Fixtures\Plugins\Cardbox;

use Teme\Contracts\Cards\CardChoice;
use Teme\Contracts\Cards\CardInstance;
use Teme\Contracts\Cards\CardRegion;
use Teme\Contracts\Cards\OffersCardChoices;
use Teme\Contracts\Cards\PluginCard;

/**
 * Draws its label in an article; declared with places "articles", so a
 * theme's region refuses it. Its sizes say whether they were asked for in
 * an article.
 */
final class SlotCard implements OffersCardChoices, PluginCard
{
    public function render(CardInstance $card): string
    {
        $label = is_string($card->values['label'] ?? null) ? $card->values['label'] : '';

        return '<p data-test="slot">'.htmlspecialchars($label).'</p>';
    }

    public function choices(string $field, CardRegion $region, string $search = ''): array
    {
        return [$region->slug === '' && $region->theme === '' ? new CardChoice('article', 'For an article') : new CardChoice('region', 'For a region')];
    }
}
