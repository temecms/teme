<?php

declare(strict_types=1);

namespace Tests\Fixtures\Plugins\Cardwatch;

use Teme\Contracts\Cards\CardInstance;
use Teme\Contracts\Cards\PluginCard;

final class ListingCard implements PluginCard
{
    public function render(CardInstance $card): string
    {
        return '<p>'.htmlspecialchars((string) ($card->values['link'] ?? '')).'</p>';
    }
}
