<?php

declare(strict_types=1);

namespace Tests\Fixtures\Plugins\Cardwatch;

use Teme\Contracts\Cards\CardsSaved;
use Teme\Contracts\Cards\HasCards;
use Teme\Contracts\Hooks\Hooks;
use Teme\Contracts\Plugins\Plugin;

/**
 * Offers one card, and hands each CardsSaved it hears to the list a test
 * binds as `cardwatch.heard`.
 */
final class Cardwatch implements HasCards, Plugin
{
    public function register(Hooks $hooks): void
    {
        $hooks->on(CardsSaved::class, function (CardsSaved $saved): void {
            if (app()->bound('cardwatch.heard')) {
                app('cardwatch.heard')->append($saved);
            }
        });
    }

    public function precedence(): string
    {
        return 'plugin';
    }

    public function cards(): array
    {
        return ['listing' => new ListingCard];
    }
}
