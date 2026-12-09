<?php

declare(strict_types=1);

use App\Domain\Plugins\Contributions\ContributionsValidator;
use App\Domain\Plugins\ImportedBlocks\DeclaredImportedBlocks;
use App\Domain\Plugins\Manifest;
use App\Domain\Plugins\PluginWords;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/*
 * The blocks and shortcodes of an old WordPress site a plugin takes over:
 * what its manifest may say, and what the person agrees to (issue 970).
 */

beforeEach(function (): void {
    $this->cards = [['id' => 'slot', 'label' => 'Ad slot', 'description' => 'One ad.', 'places' => ['regions', 'articles']], ['id' => 'banner', 'label' => 'Banner', 'description' => 'A banner.']];
    $this->errors = fn (array $importedBlocks, ?array $cards = null): array => app(ContributionsValidator::class)->errors(['cards' => $cards ?? $this->cards, 'importedBlocks' => $importedBlocks], '1.0.0');
});

it('accepts a block and a shortcode that each become a card allowed in articles', function (): void {
    expect(($this->errors)([
        ['kind' => 'shortcode', 'name' => 'ad_inserter', 'card' => 'slot'],
        ['kind' => 'block', 'name' => 'stackable/notification', 'card' => 'slot'],
    ]))->toBe([]);
});

it('refuses a card that is not the plugin’s own, or is for regions only', function (): void {
    expect(($this->errors)([['kind' => 'shortcode', 'name' => 'ad_inserter', 'card' => 'missing']]))->toBe(['“ad_inserter” becomes the card missing, which the plugin doesn’t declare under cards.'])
        ->and(($this->errors)([['kind' => 'shortcode', 'name' => 'ad_inserter', 'card' => 'banner']]))->toBe(['“ad_inserter” becomes the card banner, which must be allowed in articles: its places must include articles.']);
});

it('refuses a kind or a name that is not one, an extra key, a repeat, and more than forty', function (): void {
    expect(($this->errors)([['kind' => 'widget', 'name' => 'x', 'card' => 'slot']]))->toBe(['An imported block’s kind is block or shortcode.'])
        ->and(($this->errors)([['kind' => 'block', 'name' => 'no-namespace', 'card' => 'slot']]))->toHaveCount(1)
        ->and(($this->errors)([['kind' => 'shortcode', 'name' => 'has space', 'card' => 'slot']]))->toHaveCount(1)
        ->and(($this->errors)([['kind' => 'shortcode', 'name' => 'ad', 'card' => 'slot', 'extra' => 1]]))->toBe(['An imported block can’t have extra.'])
        ->and(($this->errors)([['kind' => 'shortcode', 'name' => 'ad', 'card' => 'slot'], ['kind' => 'shortcode', 'name' => 'ad', 'card' => 'slot']]))->toBe(['Two entries take over the same shortcode, ad.'])
        ->and(($this->errors)(array_fill(0, 41, ['kind' => 'shortcode', 'name' => 'ad', 'card' => 'slot'])))->toContain('A plugin can take over at most 40 blocks and shortcodes.')
        ->and(($this->errors)([]))->toBe(['importedBlocks must list the blocks and shortcodes the plugin takes over.']);
});

it('says what the person agrees to, naming each block and shortcode once', function (): void {
    $manifest = new Manifest(['name' => 'acme/adplacr', 'code' => 'adplacr', 'contributes' => ['importedBlocks' => [
        ['kind' => 'shortcode', 'name' => 'ad_inserter', 'card' => 'slot'],
        ['kind' => 'block', 'name' => 'ad_inserter', 'card' => 'slot'],
        ['kind' => 'block', 'name' => 'stackable/notification', 'card' => 'slot'],
    ]]]);

    expect(DeclaredImportedBlocks::consentWords($manifest))->toBe([PluginWords::importedBlocks(['ad_inserter', 'stackable/notification'])])
        ->and(PluginWords::importedBlocks(['ad_inserter', 'stackable/notification']))->toBe('Take over imported “ad_inserter”, “stackable/notification” blocks.');
});
