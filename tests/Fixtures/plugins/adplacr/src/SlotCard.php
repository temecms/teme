<?php

declare(strict_types=1);

namespace Tests\Fixtures\Plugins\Adplacr;

use Teme\Contracts\Cards\CardInstance;
use Teme\Contracts\Cards\PluginCard;

/**
 * Draws its ad and its label.
 */
final class SlotCard implements PluginCard
{
    public function render(CardInstance $card): string
    {
        $ad = is_string($card->values['ad'] ?? null) ? $card->values['ad'] : '';

        return '<aside data-test="slot">'.htmlspecialchars($ad).'</aside>';
    }
}
