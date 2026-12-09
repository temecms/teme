<?php

declare(strict_types=1);

namespace Tests\Fixtures\Plugins\Cardbox;

use Teme\Contracts\Cards\CardInstance;
use Teme\Contracts\Cards\PluginCard;

/**
 * Draws its label in an article; declared with places "articles", so a
 * theme's region refuses it.
 */
final class SlotCard implements PluginCard
{
    public function render(CardInstance $card): string
    {
        $label = is_string($card->values['label'] ?? null) ? $card->values['label'] : '';

        return '<p data-test="slot">'.htmlspecialchars($label).'</p>';
    }
}
