<?php

/**
 * The links between published items, as a plugin reads them (issue 1189).
 *
 * @package Teme
 * @since   next
 * @license MIT
 */

declare(strict_types=1);

use App\Domain\Contents\Models\Content;
use App\Domain\Contents\Operations\ChangeVisibility;
use App\Domain\Contents\Operations\Input\ChangeVisibilityInput;
use App\Domain\Plugins\Doors\PluginDoors;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Teme\Contracts\Content\ItemLinksReader;
use Tests\Fixtures\Plugins\PluginFixtures;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
    PluginFixtures::use('librarian');
    $this->editor = User::factory()->create()->assignRole('editor');
    $this->links = app(PluginDoors::class)->for('tests/librarian', 'librarian', ['content.read'], [])[ItemLinksReader::class];
    $this->linking = fn (string $title, Content ...$to): Content => pageArticleFromDocument($this->editor, $title, array_map(
        fn (Content $item): array => ['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'there', 'marks' => [['type' => 'link', 'attrs' => ['href' => 'teme:content/'.$item->id]]]]]],
        $to,
    ));
});

afterEach(fn () => PluginFixtures::forget());

it('answers which items link to which, each once, and how many each way', function (): void {
    $harbour = pageArticle($this->editor, 'Harbour');
    $ferries = pageArticle($this->editor, 'Ferries');
    $guide = ($this->linking)('Guide', $harbour, $harbour, $ferries);
    $news = ($this->linking)('News', $harbour);
    $sorted = fn (Content ...$items): array => collect($items)->pluck('id')->sort()->values()->all();

    expect($this->links->linksFrom($guide->id))->toBe($sorted($harbour, $ferries))
        ->and($this->links->linksTo($harbour->id))->toBe($sorted($guide, $news))
        ->and($this->links->linksTo($guide->id))->toBe([]);

    $counts = $this->links->counts([$harbour->id, $guide->id, '01arz3ndektsv4rrffq69g5fav']);

    expect(array_keys($counts))->toEqualCanonicalizing([$harbour->id, $guide->id])
        ->and([$counts[$harbour->id]->out, $counts[$harbour->id]->in])->toBe([0, 2])
        ->and([$counts[$guide->id]->out, $counts[$guide->id]->in])->toBe([2, 0]);
});

it('reads on a page at a time', function (): void {
    $harbour = pageArticle($this->editor, 'Harbour');
    $ids = collect(range(1, 3))->map(fn (int $n): string => ($this->linking)("Story {$n}", $harbour)->id)->sort()->values()->all();

    $first = $this->links->linksTo($harbour->id, limit: 2);

    expect($first)->toBe([$ids[0], $ids[1]])
        ->and($this->links->linksTo($harbour->id, $first[1], 2))->toBe([$ids[2]])
        ->and(fn () => $this->links->linksTo($harbour->id, limit: 501))->toThrow(InvalidArgumentException::class)
        ->and(fn () => $this->links->counts(array_fill(0, 501, $harbour->id)))->toThrow(InvalidArgumentException::class);
});

it('never tells of a draft, a private item or a link only a draft holds', function (): void {
    $harbour = pageArticle($this->editor, 'Harbour');
    $secret = pageArticle($this->editor, 'Secret');
    $guide = ($this->linking)('Guide', $harbour, $secret);
    $private = ($this->linking)('Private guide', $harbour);
    $draft = lifecycleDraft($this->editor, 'Draft guide');
    docSave($draft, $this->editor, docWith(['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'there', 'marks' => [['type' => 'link', 'attrs' => ['href' => 'teme:content/'.$harbour->id]]]]]]));

    foreach ([$secret, $private] as $item) {
        app(ChangeVisibility::class)->execute(new ChangeVisibilityInput($item->id, 'private', null, (string) $this->editor->id));
    }

    expect($this->links->linksTo($harbour->id))->toBe([$guide->id])
        ->and($this->links->linksFrom($guide->id))->toBe([$harbour->id])
        ->and($this->links->linksFrom($private->id))->toBe([])
        ->and($this->links->linksTo($secret->id))->toBe([])
        ->and($this->links->counts([$secret->id, $draft->id]))->toBe([])
        ->and($this->links->counts([$guide->id])[$guide->id]->out)->toBe(1);
});
