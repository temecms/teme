<?php

declare(strict_types=1);

use App\Domain\Cards\DocumentRenderer;
use App\Domain\Cards\LinkResolver;
use App\Domain\Cards\RenderContext;
use App\Domain\Site\Insertions\InsertionCleaner;
use App\Domain\Site\Insertions\PlanBuilder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Teme\Contracts\Insertions\ArticleFacts;
use Teme\Contracts\Insertions\Insertion;
use Teme\Contracts\Insertions\Position;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
    config(['teme.theme_paths' => [base_path('tests/Fixtures/themes/good')]]);
    themeActivate('good');
});

it('draws a new position where it belongs, with the insertion cleaned as an article\'s is', function (Position $at, ?string $after, ?string $before): void {
    $document = ['type' => 'doc', 'content' => [
        docText('One'),
        docText('Two'),
        ['type' => 'bulletList', 'content' => [['type' => 'listItem', 'content' => [docText('Item')]]]],
        docText('Three'),
    ]];
    $cleaned = InsertionCleaner::clean('<aside data-test="ins" onclick="alert(1)">Ad</aside>');
    $plan = PlanBuilder::for($document, new ArticleFacts('c', 'post', [], 'en', [], 4, 3), [
        new Insertion('ad', $at, $cleaned['html']),
    ]);

    $html = app(DocumentRenderer::class)->html($document, new RenderContext(app(LinkResolver::class), insertions: $plan));
    $start = strpos($html, 'data-test="ins"');

    expect($start)->not->toBeFalse()
        ->and($html)->not->toContain('onclick')
        ->and($html)->toContain('<aside data-test="ins">Ad</aside>');

    if ($after !== null) {
        expect(strpos($html, $after))->toBeLessThan($start);
    }

    if ($before !== null) {
        expect($start)->toBeLessThan(strpos($html, $before));
    }
})->with([
    'before the second paragraph' => [Position::beforeParagraph(2), 'One', 'Two'],
    'after the list' => [Position::afterBlock('list'), 'Item', 'Three'],
    'after the last paragraph' => [Position::afterParagraphFromEnd(1), 'Three', null],
    'before the last paragraph' => [Position::beforeParagraphFromEnd(1), 'Item', 'Three'],
]);

it('draws nothing for a position the article does not reach', function (Position $at): void {
    $document = ['type' => 'doc', 'content' => [
        docText('One'),
        docText('Two'),
    ]];
    $plan = PlanBuilder::for($document, new ArticleFacts('c', 'post', [], 'en', [], 2, 2), [
        new Insertion('ad', $at, '<aside data-test="ins">Ad</aside>'),
    ]);

    expect(app(DocumentRenderer::class)->html($document, new RenderContext(app(LinkResolver::class), insertions: $plan)))
        ->not->toContain('data-test="ins"');
})->with([
    'a paragraph past the last' => [Position::beforeParagraph(3)],
    'a paragraph counted from the end past the first' => [Position::afterParagraphFromEnd(3)],
    'a block the article lacks' => [Position::afterBlock('table')],
    'a short-paragraph minimum no paragraph meets' => [Position::afterParagraph(1, 50)],
]);
