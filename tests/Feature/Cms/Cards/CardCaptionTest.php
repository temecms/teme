<?php

declare(strict_types=1);

use App\Domain\Cards\CardCaption;
use App\Domain\Cards\CardReference;
use App\Domain\Cards\DocumentRenderer;
use App\Domain\Cards\Exceptions\InvalidDocumentException;
use App\Domain\Cards\PlainText;
use App\Domain\Cards\References;
use App\Domain\Feeds\FeedBody;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
    $this->caption = fn (array ...$nodes): array => ['type' => 'doc', 'content' => [['type' => 'paragraph', 'content' => array_values($nodes)]]];
    $this->words = fn (string $text, array $marks = []): array => ['type' => 'text', 'text' => $text, ...($marks === [] ? [] : ['marks' => $marks])];
    $this->link = fn (string $href): array => ['type' => 'link', 'attrs' => ['href' => $href]];
    $this->snippet = fn (mixed $caption): array => ['type' => 'snippet', 'attrs' => ['id' => '01K9F0A0000000000000000SN1', 'language' => 'plain', 'code' => 'x', 'caption' => $caption]];
    $this->credit = fn (): array => ($this->caption)(
        ($this->words)('Photo by '),
        ($this->words)('cocoparisienne', [($this->link)('https://pixabay.com/users/cocoparisienne-127419/')]),
        ($this->words)(' on '),
        ($this->words)('Pixabay', [($this->link)('https://pixabay.com')]),
    );
});

it('draws a caption’s links, bold and italic, with no paragraph around them', function (): void {
    $html = app(DocumentRenderer::class)->html(docWith(($this->snippet)(($this->credit)())));

    expect($html)->toContain('<figcaption>Photo by <a href="https://pixabay.com/users/cocoparisienne-127419/" rel="noopener">cocoparisienne</a> on <a href="https://pixabay.com" rel="noopener">Pixabay</a></figcaption>')
        ->and(app(DocumentRenderer::class)->html(docWith(($this->snippet)(($this->caption)(($this->words)('Quiet', [['type' => 'bold']]), ($this->words)(' harbour', [['type' => 'italic']]))))))
        ->toContain('<figcaption><strong>Quiet</strong><em> harbour</em></figcaption>');
});

it('draws a link to an article on this site by its ID, at the article’s address', function (): void {
    $post = headPost(User::factory()->create()->assignRole('author'), 'Ferry fares');

    $html = app(DocumentRenderer::class)->html(docWith(($this->snippet)(($this->caption)(($this->words)('the fares', [($this->link)('teme:content/'.$post->id)])))));

    expect($html)->toContain('<figcaption><a href="/ferry-fares/">the fares</a></figcaption>');
});

it('draws only words, line breaks and the caption marks, whatever a draft stored', function (): void {
    $stored = ['type' => 'doc', 'content' => [
        ['type' => 'paragraph', 'content' => [
            ($this->words)('Kept', [['type' => 'bold'], ['type' => 'code']]),
            ['type' => 'image', 'attrs' => ['src' => 'https://example.com/x.png']],
            ($this->words)(' and linked', [($this->link)('javascript:alert(1)')]),
        ]],
        ['type' => 'heading', 'attrs' => ['level' => 2], 'content' => [($this->words)('Not drawn')]],
    ]];

    $html = app(DocumentRenderer::class)->html(docWith(($this->snippet)($stored)));

    expect($html)->toContain('<figcaption><strong>Kept</strong> and linked</figcaption>')
        ->and($html)->not->toContain('img')
        ->and($html)->not->toContain('javascript')
        ->and($html)->not->toContain('Not drawn');
});

it('keeps a plain caption as it was, escaped', function (): void {
    expect(app(DocumentRenderer::class)->html(docWith(($this->snippet)('Tide <tables>'))))->toContain('<figcaption>Tide &lt;tables&gt;</figcaption>')
        ->and(CardCaption::text('  Tide tables '))->toBe('Tide tables');
});

it('counts a caption’s words, records what it links to, and gives feeds its links', function (): void {
    $caption = ($this->caption)(($this->words)('See '), ($this->words)('the fares', [($this->link)('teme:content/01k9f0a0000000000000000c01')]));

    expect(PlainText::of(docWith(($this->snippet)(($this->credit)()))))->toBe('Photo by cocoparisienne on Pixabay')
        ->and(References::of(docWith(($this->snippet)($caption))))->toEqual([CardReference::linkTo('content', '01k9f0a0000000000000000c01')])
        ->and(app(FeedBody::class)->html(docWith(($this->snippet)(($this->credit)()))))->toContain('<a href="https://pixabay.com" rel="noopener">Pixabay</a>');
});

it('accepts a caption of plain words or of one line of marked words', function (mixed $caption): void {
    docValidate(docWith(($this->snippet)($caption)));

    expect(true)->toBeTrue();
})->with([
    'none' => [null],
    'words' => ['Tide tables'],
    'linked words' => [fn () => ($this->credit)()],
]);

it('refuses a caption that isn’t one line of bold, italic or linked words', function (Closure $caption): void {
    try {
        docValidate(docWith(($this->snippet)($caption())));
        $this->fail('The caption was accepted.');
    } catch (InvalidDocumentException $exception) {
        expect($exception->path)->toStartWith('content.0.attrs');
    }
})->with([
    'two paragraphs' => [fn (): array => ['type' => 'doc', 'content' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'A']]], ['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'B']]]]]],
    'a list' => [fn (): array => ['type' => 'doc', 'content' => [['type' => 'bulletList', 'content' => [['type' => 'listItem', 'content' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'A']]]]]]]]]],
    'a highlight' => [fn (): array => ['type' => 'doc', 'content' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'A', 'marks' => [['type' => 'highlight']]]]]]]],
    'a script address' => [fn (): array => ['type' => 'doc', 'content' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'A', 'marks' => [['type' => 'link', 'attrs' => ['href' => 'javascript:alert(1)']]]]]]]]],
    'too many words' => [fn (): string => str_repeat('a', CardCaption::MOST_CHARACTERS + 1)],
    'a number' => [fn (): int => 7],
]);
