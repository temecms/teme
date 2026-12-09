<?php

declare(strict_types=1);

use App\Domain\Cards\CardRegistry;
use App\Domain\Cards\LinkResolver;
use App\Domain\Cards\RenderContext;
use App\Domain\Cards\Types\ImportedBlockCard;
use App\Domain\Import\Convert\KnownTargets;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\Fixtures\Convert\WordPressContent;

uses(RefreshDatabase::class);

/*
 * What the import keeps of a plugin's block or shortcode that carries
 * settings but drew nothing: an imported plugin block, never the old
 * site's address, readers see nothing (issue 970).
 */

beforeEach(function (): void {
    $this->article = '01k5z9p2qh7n3x4c8v6b0m1a01';
    $this->targets = new KnownTargets(pages: ['/ferries' => ['kind' => 'content', 'id' => $this->article]], posts: [12 => $this->article]);
    $this->kept = fn (array $conversion): array => array_values(array_filter(
        array_map(fn (array $node): array => wpWithoutIds($node), $conversion['content']),
        fn (array $node): bool => $node['type'] === 'imported-block',
    ));
});

it('keeps a plugin block with settings and nothing else as an imported block, with its settings and its original text', function (): void {
    $conversion = WordPressContent::convert([
        WordPressContent::classic('<p>Before.</p>'),
        wpBlock('stackable/notification', "\n", ['text' => 'Sale ends soon', 'level' => 3, 'nested' => ['tone' => 'warm']]),
    ]);
    wpAccepted($conversion->document);

    expect(($this->kept)($conversion->document))->toBe([[
        'type' => 'imported-block',
        'attrs' => [
            'kind' => 'block',
            'name' => 'stackable/notification',
            'plugin' => null,
            'settings' => ['text' => 'Sale ends soon', 'level' => 3, 'nested' => ['tone' => 'warm']],
            'original' => '<!-- wp:stackable/notification {"text":"Sale ends soon","level":3,"nested":{"tone":"warm"}} /-->',
        ],
    ]])->and(WordPressContent::said($conversion))->toBe([
        ['imported-block.kept', '1 “stackable/notification” block was kept with its settings; a plugin can take it over.', ['name' => 'stackable/notification', 'count' => 1]],
    ]);
});

it('still drops a plugin block with no settings, and a core block with settings, as WordPress drew them', function (): void {
    $conversion = WordPressContent::convert([
        wpBlock('acme/latest', "\n"),
        wpBlock('core/latest-posts', '', ['postsToShow' => 5]),
    ]);

    expect(($this->kept)($conversion->document))->toBe([])
        ->and(array_column(WordPressContent::said($conversion), 0))->toBe(['block.dynamic', 'block.dynamic']);
});

it('keeps a shortcode the old site registered but did not draw, with its settings, and says so by name', function (): void {
    $conversion = WordPressContent::convert(
        [WordPressContent::classic("<p>[ad_inserter block=\"3\" align=center]</p>\n<p>[ad_inserter block=\"4\"]</p>\n")],
        shortcodes: ['ad_inserter'],
    );
    wpAccepted($conversion->document);

    expect(($this->kept)($conversion->document))->toBe([
        ['type' => 'imported-block', 'attrs' => ['kind' => 'shortcode', 'name' => 'ad_inserter', 'plugin' => null, 'settings' => ['block' => '3', 'align' => 'center'], 'original' => '[ad_inserter block="3" align=center]']],
        ['type' => 'imported-block', 'attrs' => ['kind' => 'shortcode', 'name' => 'ad_inserter', 'plugin' => null, 'settings' => ['block' => '4'], 'original' => '[ad_inserter block="4"]']],
    ])->and(WordPressContent::said($conversion))->toBe([
        ['imported-block.kept', '2 “ad_inserter” shortcodes were kept with their settings; a plugin can take them over.', ['name' => 'ad_inserter', 'count' => 2]],
    ]);
});

it('names a shortcode’s unnamed settings by their place', function (): void {
    $conversion = WordPressContent::convert([WordPressContent::classic("<p>[gallery_plus 12 style=\"grid\"]</p>\n")], shortcodes: ['gallery_plus']);

    expect(($this->kept)($conversion->document)[0]['attrs']['settings'])->toBe(['arg0' => '12', 'style' => 'grid']);
});

it('still removes a shortcode with no settings, and one that holds words, as before', function (): void {
    $conversion = WordPressContent::convert([WordPressContent::classic("<p>[ad_inserter]</p>\n<p>[highlight color=\"red\"]Key point[/highlight]</p>\n")], shortcodes: ['ad_inserter', 'highlight']);

    expect(($this->kept)($conversion->document))->toBe([])
        ->and(array_column(WordPressContent::said($conversion), 0))->toBe(['shortcode.unrendered', 'shortcode.unrendered']);
});

it('stores an address on the old site in its settings by the ID of what it became, never as an address', function (): void {
    $conversion = WordPressContent::convert([
        wpBlock('acme/promo', "\n", ['link' => 'https://old.example/ferries', 'label' => 'Ferries', 'outside' => 'https://elsewhere.example/x']),
    ], $this->targets);
    wpAccepted($conversion->document);

    expect(($this->kept)($conversion->document)[0]['attrs']['settings'])->toBe([
        'link' => "teme:content/{$this->article}",
        'label' => 'Ferries',
        'outside' => 'https://elsewhere.example/x',
    ]);
});

it('removes an old-site address Teme has nothing for from the settings, and reports it', function (): void {
    $conversion = WordPressContent::convert([
        wpBlock('acme/promo', "\n", ['link' => 'https://old.example/gone', 'label' => 'Gone']),
    ], $this->targets);
    $settings = ($this->kept)($conversion->document)[0]['attrs']['settings'];

    expect($settings)->toBe(['label' => 'Gone'])
        ->and(str_contains(json_encode($settings), 'old.example'))->toBeFalse()
        ->and(array_column(WordPressContent::said($conversion), 0))->toContain('imported-block.address-missing');
});

it('leaves out, as dynamic, a block whose settings are too large to keep', function (): void {
    $conversion = WordPressContent::convert([wpBlock('acme/huge', "\n", ['blob' => str_repeat('x', 17000)])]);

    expect(($this->kept)($conversion->document))->toBe([])
        ->and(array_column(WordPressContent::said($conversion), 0))->toBe(['block.dynamic']);
});

it('draws nothing for readers or a feed, holds no words, and refers to what its settings point at', function (): void {
    $card = app(CardRegistry::class)->find('imported-block');
    $attrs = ['kind' => 'shortcode', 'name' => 'ad_inserter', 'plugin' => null, 'settings' => ['page' => "teme:content/{$this->article}"], 'original' => '[ad_inserter page=1]'];

    expect($card)->toBeInstanceOf(ImportedBlockCard::class)
        ->and($card->menu()->inMenus)->toBeFalse()
        ->and($card->renderHtml($attrs, new RenderContext(app(LinkResolver::class))))->toBe('')
        ->and($card->plainText($attrs))->toBe('')
        ->and(array_map(fn ($reference): array => [$reference->kind, $reference->id], $card->references($attrs)))->toBe([['content', $this->article]]);
});

it('refuses settings or an original text over 16 KB', function (): void {
    $card = new ImportedBlockCard;
    $base = ['kind' => 'block', 'name' => 'acme/x', 'plugin' => null, 'settings' => [], 'original' => ''];

    expect(fn () => $card->validate([...$base, 'settings' => ['a' => str_repeat('x', 16400)]]))->toThrow(ValidationException::class)
        ->and(fn () => $card->validate([...$base, 'original' => str_repeat('x', 16400)]))->toThrow(ValidationException::class);
    $card->validate([...$base, 'settings' => ['a' => 'b'], 'original' => '[x a=b]']);
});
