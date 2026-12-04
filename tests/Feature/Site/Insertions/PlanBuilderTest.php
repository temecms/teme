<?php

declare(strict_types=1);

use App\Domain\Cards\DocumentRenderer;
use App\Domain\Cards\LinkResolver;
use App\Domain\Cards\RenderContext;
use App\Domain\Site\Insertions\PlanBuilder;
use Teme\Contracts\Insertions\ArticleFacts;
use Teme\Contracts\Insertions\Insertion;
use Teme\Contracts\Insertions\Position;

/**
 * Fixed document: five paragraphs, an h2, a list, an image card, a table.
 * Indexes: 0 p1, 1 p2, 2 h2, 3 p3, 4 list, 5 p4, 6 image, 7 p5, 8 table.
 */
function insertionDocument(): array
{
    return [
        'type' => 'doc',
        'content' => [
            ['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'One']]],
            ['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'Two']]],
            ['type' => 'heading', 'attrs' => ['level' => 2], 'content' => [['type' => 'text', 'text' => 'Mid']]],
            ['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'Three']]],
            ['type' => 'bulletList', 'content' => [['type' => 'listItem', 'content' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'Item']]]]]]],
            ['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'Four']]],
            ['type' => 'image', 'attrs' => ['mediaId' => 'x']],
            ['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'Five']]],
            ['type' => 'table', 'content' => []],
        ],
    ];
}

function insertionFacts(int $paragraphs = 5): ArticleFacts
{
    return new ArticleFacts('c1', 'post', [], 'en', [], 50, $paragraphs);
}

it('maps each Position to the expected top-level index', function (Position $at, ?int $index): void {
    $plan = PlanBuilder::for(insertionDocument(), insertionFacts(), [
        new Insertion('one', $at, '<aside>x</aside>'),
    ]);

    if ($index === null) {
        expect($plan->at())->toBe([]);

        return;
    }

    expect($plan->at())->toBe([$index => ['<aside>x</aside>']]);
})->with([
    'beforeContent' => [Position::beforeContent(), 0],
    'afterContent' => [Position::afterContent(), 9],
    'afterParagraph 2' => [Position::afterParagraph(2), 2],
    'afterParagraph 5' => [Position::afterParagraph(5), 8],
    'afterParagraph 9 missing' => [Position::afterParagraph(9), null],
    'beforeHeading h2 first' => [Position::beforeHeading(2, 1), 2],
    'afterHeading h2 first' => [Position::afterHeading(2, 1), 3],
    'beforeHeading missing' => [Position::beforeHeading(3, 1), null],
    'nearEnd' => [Position::nearEnd(), 7],
    'beforeParagraph 1' => [Position::beforeParagraph(1), 0],
    'beforeParagraph 5' => [Position::beforeParagraph(5), 7],
    'beforeParagraph 6 missing' => [Position::beforeParagraph(6), null],
    'afterParagraphFromEnd 1, the last' => [Position::afterParagraphFromEnd(1), 8],
    'afterParagraphFromEnd 5, the first' => [Position::afterParagraphFromEnd(5), 1],
    'afterParagraphFromEnd 6 missing' => [Position::afterParagraphFromEnd(6), null],
    'beforeParagraphFromEnd 1, the last' => [Position::beforeParagraphFromEnd(1), 7],
    'beforeParagraphFromEnd 2' => [Position::beforeParagraphFromEnd(2), 5],
    'beforeBlock the list' => [Position::beforeBlock('list'), 4],
    'afterBlock the list' => [Position::afterBlock('list'), 5],
    'beforeBlock the image' => [Position::beforeBlock('image'), 6],
    'afterBlock the image' => [Position::afterBlock('image'), 7],
    'afterBlock the table, the last block' => [Position::afterBlock('table'), 9],
    'afterBlock the second image, missing' => [Position::afterBlock('image', 2), null],
    'beforeBlock a quote, missing' => [Position::beforeBlock('quote'), null],
    'beforeBlock a card the article lacks' => [Position::beforeBlock('video'), null],
]);

it('counts only paragraphs at least the minimum length long', function (Position $at, ?int $index): void {
    $plan = PlanBuilder::for(insertionDocument(), insertionFacts(), [
        new Insertion('one', $at, '<i>x</i>'),
    ]);

    if ($index === null) {
        expect($plan->at())->toBe([]);

        return;
    }

    expect($plan->at())->toBe([$index => ['<i>x</i>']]);
})->with([
    // Paragraphs of four characters or more: Three (3), Four (5), Five (7). "One" and "Two" are three long.
    'afterParagraph 1, min 4' => [Position::afterParagraph(1, 4), 4],
    'afterParagraph 3, min 4' => [Position::afterParagraph(3, 4), 8],
    'afterParagraph 4, min 4, missing' => [Position::afterParagraph(4, 4), null],
    'beforeParagraph 1, min 4' => [Position::beforeParagraph(1, 4), 3],
    'afterParagraphFromEnd 3, min 4' => [Position::afterParagraphFromEnd(3, 4), 4],
    'beforeParagraphFromEnd 1, min 4' => [Position::beforeParagraphFromEnd(1, 4), 7],
    // Only Three is five characters long.
    'afterParagraph 1, min 5' => [Position::afterParagraph(1, 5), 4],
    'afterParagraph 2, min 5, missing' => [Position::afterParagraph(2, 5), null],
]);

it('draws everyParagraphs only after paragraphs of the minimum length', function (): void {
    $plan = PlanBuilder::for(insertionDocument(), insertionFacts(), [
        new Insertion('every', Position::everyParagraphs(1, 10, 4), '<i>e</i>'),
    ]);

    expect($plan->at())->toBe([
        4 => ['<i>e</i>'],
        6 => ['<i>e</i>'],
        8 => ['<i>e</i>'],
    ]);
});

it('takes a camelCase editor node name as a block type', function (): void {
    $document = ['type' => 'doc', 'content' => [
        ['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'One']]],
        ['type' => 'horizontalRule'],
        ['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'Two']]],
    ]];

    $plan = PlanBuilder::for($document, insertionFacts(2), [
        new Insertion('rule', Position::afterBlock('horizontalRule'), '<i>r</i>'),
    ]);

    expect($plan->at())->toBe([2 => ['<i>r</i>']]);
});

it('refuses a position whose argument can never be met', function (Closure $make): void {
    expect($make)->toThrow(InvalidArgumentException::class);
})->with([
    'a paragraph before the first' => [fn () => Position::beforeParagraph(0)],
    'a paragraph from the end of none' => [fn () => Position::afterParagraphFromEnd(0)],
    'a negative minimum length' => [fn () => Position::afterParagraph(1, -1)],
    'a block type with capitals' => [fn () => Position::afterBlock('Bullet List')],
    'a block type with a space' => [fn () => Position::beforeBlock('list item')],
    'a block index of zero' => [fn () => Position::afterBlock('list', 0)],
]);

it('never lands a point inside the list, card or table', function (): void {
    $plan = PlanBuilder::for(insertionDocument(), insertionFacts(), [
        new Insertion('a', Position::afterParagraph(3), '<i>a</i>'),
        new Insertion('b', Position::afterParagraph(4), '<i>b</i>'),
        new Insertion('c', Position::afterParagraph(5), '<i>c</i>'),
    ]);

    // after p3 → index 4 (before the list); after p4 → 6 (before image); after p5 → 8 (before table)
    expect($plan->at())->toBe([
        4 => ['<i>a</i>'],
        6 => ['<i>b</i>'],
        8 => ['<i>c</i>'],
    ])
        ->and(array_keys($plan->at()))->not->toContain(5, 7);
});

it('stops everyParagraphs at its ceiling', function (): void {
    $plan = PlanBuilder::for(insertionDocument(), insertionFacts(), [
        new Insertion('every', Position::everyParagraphs(1, 3), '<i>e</i>'),
    ]);

    expect($plan->at())->toBe([
        1 => ['<i>e</i>'],
        2 => ['<i>e</i>'],
        4 => ['<i>e</i>'],
    ]);
});

it('draws nothing for NearEnd when there are fewer than three paragraphs', function (): void {
    $short = [
        'type' => 'doc',
        'content' => [
            ['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'One']]],
            ['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'Two']]],
        ],
    ];

    $plan = PlanBuilder::for($short, insertionFacts(2), [
        new Insertion('end', Position::nearEnd(), '<i>e</i>'),
    ]);

    expect($plan->at())->toBe([]);
});

it('draws everyParagraphs at most ten times, by default and when a larger ceiling is asked for', function (?int $max): void {
    $long = ['type' => 'doc', 'content' => array_map(
        fn (int $n): array => ['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => "P{$n}"]]],
        range(1, 25),
    )];
    $at = $max === null ? Position::everyParagraphs(1) : Position::everyParagraphs(1, $max);

    $plan = PlanBuilder::for($long, insertionFacts(25), [new Insertion('every', $at, '<i>e</i>')]);

    expect(array_keys($plan->at()))->toBe(range(1, 10))
        ->and($at->args['max'] ?? null)->toBe(10);
})->with([
    'the default' => [null],
    'a ceiling of 50' => [50],
]);

it('counts top-level nodes as the renderer does, a node that is not an array included', function (): void {
    $document = ['type' => 'doc', 'content' => [
        'stray',
        ['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'One']]],
        ['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'Two']]],
        ['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'Three']]],
    ]];

    $plan = PlanBuilder::for($document, insertionFacts(3), [new Insertion('after-2', Position::afterParagraph(2), '<i>e</i>')]);
    $html = app(DocumentRenderer::class)->html($document, new RenderContext(app(LinkResolver::class), insertions: $plan));

    expect($plan->at())->toBe([3 => ['<i>e</i>']])
        ->and((int) strpos($html, 'Two'))->toBeLessThan((int) strpos($html, '<i>e</i>'))
        ->and((int) strpos($html, '<i>e</i>'))->toBeLessThan((int) strpos($html, 'Three'));
});
