<?php

declare(strict_types=1);

use App\Domain\Cards\DocumentDiff;

/** A document of paragraphs with these words, with no block IDs, so blocks pair by what they say. */
function lrDocument(array $paragraphs): array
{
    return ['type' => 'doc', 'content' => array_map(fn (string $text): array => ['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => $text]]], $paragraphs)];
}

/** How many blocks there are of each kind. */
function lrKinds(array $blocks): array
{
    $kinds = array_count_values(array_map(fn (object $block): string => $block->kind, $blocks));
    ksort($kinds);

    return $kinds;
}

it('compares two long versions that share neither end in little memory (issue 50)', function (int $paragraphs): void {
    $before = array_map(fn (int $n): string => "Paragraph {$n}", range(1, $paragraphs));
    $after = $before;
    // Both ends change, so nothing is paired before the table; one is taken out and one put in.
    $after[0] = 'A new opening';
    $after[$paragraphs - 1] = 'A new ending';
    array_splice($after, 100, 1);
    array_splice($after, 500, 0, ['Put in']);

    gc_collect_cycles();
    memory_reset_peak_usage();
    $start = memory_get_usage();
    $kinds = lrKinds(app(DocumentDiff::class)->between(lrDocument($before), lrDocument($after)));

    expect($kinds['same'])->toBe($paragraphs - 3)
        ->and($kinds['added'])->toBe(1)
        ->and($kinds['removed'])->toBe(1)
        // The old table took 16 bytes a pair: 64 MB at 2,000 blocks.
        ->and(memory_get_peak_usage() - $start)->toBeLessThan(24 * 1024 * 1024);
})->with(['through the table' => 1500, 'past the most compared' => 3000]);

it('pairs the longest run the two versions share, wherever it sits', function (): void {
    $kinds = lrKinds(app(DocumentDiff::class)->between(
        lrDocument(['Same', 'One', 'Two', 'Three', 'Four', 'End']),
        lrDocument(['Same', 'Two', 'Three', 'Extra', 'Four', 'End']),
    ));

    expect($kinds)->toBe(['added' => 1, 'removed' => 1, 'same' => 5]);
});
