<?php

declare(strict_types=1);

namespace Tests\Fixtures\Plugins\Cardbox;

use Teme\Contracts\Cards\HasCards;
use Teme\Contracts\Hooks\Hooks;
use Teme\Contracts\Plugins\Plugin;

/**
 * Offers a note for a theme's regions, and a slot and a banner for an article.
 */
final class Cardbox implements HasCards, Plugin
{
    public function register(Hooks $hooks): void
    {
        //
    }

    public function precedence(): string
    {
        return 'plugin';
    }

    public function cards(): array
    {
        return ['note' => new NoteCard, 'slot' => new SlotCard, 'banner' => new SlotCard];
    }
}
