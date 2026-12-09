<?php

declare(strict_types=1);

namespace Tests\Fixtures\Plugins\Adplacr;

use RuntimeException;
use Teme\Contracts\Cards\HasCards;
use Teme\Contracts\Hooks\Hooks;
use Teme\Contracts\Import\ConvertsImportedBlocks;
use Teme\Contracts\Import\ImportedBlock;
use Teme\Contracts\Plugins\Plugin;

/**
 * Offers an ad slot card for articles, and takes over the ad_inserter
 * shortcode and the acme/ad block: the ad is the setting named block, or
 * ad. A setting named boom makes it throw, one named wrong gives values its
 * card refuses, one named skip gives nothing.
 */
final class Adplacr implements ConvertsImportedBlocks, HasCards, Plugin
{
    /** How many conversions it was asked for. */
    public static int $asked = 0;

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
        return ['slot' => new SlotCard];
    }

    public function convert(ImportedBlock $block): ?array
    {
        self::$asked++;

        if (isset($block->settings['boom'])) {
            throw new RuntimeException('The slot is broken.');
        }

        if (isset($block->settings['skip'])) {
            return null;
        }

        if (isset($block->settings['wrong'])) {
            return ['ad' => str_repeat('x', 500)];
        }

        $ad = $block->settings['block'] ?? $block->settings['ad'] ?? null;

        return is_string($ad) || is_int($ad) ? ['ad' => "slot-{$ad}", 'label' => 'Sponsored'] : null;
    }
}
