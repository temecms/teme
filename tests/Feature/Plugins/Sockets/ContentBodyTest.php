<?php

declare(strict_types=1);

use App\Domain\Contents\Models\Content;
use App\Domain\Contents\Operations\ChangeVisibility;
use App\Domain\Contents\Operations\Input\ChangeVisibilityInput;
use App\Domain\Contents\Operations\Input\SaveDraftInput;
use App\Domain\Contents\Operations\SaveDraft;
use App\Domain\Hooks\Payloads;
use App\Domain\Plugins\Doors\PluginDoors;
use App\Domain\Plugins\Seo\SeoDeclarations;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Teme\Contracts\Content\ContentReader;
use Teme\Contracts\Content\ItemBody;
use Teme\Contracts\Content\ItemBodyReader;
use Teme\Contracts\Content\ItemCardReader;
use Teme\Contracts\Content\ItemQuery;
use Teme\Contracts\Content\ItemRef;
use Teme\Contracts\Content\ReadRefused;
use Tests\Fixtures\Plugins\PluginFixtures;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
    PluginFixtures::use('librarian');

    $this->reader = fn (): ItemBodyReader => app(PluginDoors::class)
        ->for('tests/librarian', 'librarian', ['content.read'], [])[ItemBodyReader::class];
});

afterEach(function (): void {
    PluginFixtures::forget();
});

/**
 * Saves a new working copy over a live item, as an editor's draft.
 */
function bodyDraftOver(Content $live, User $author, string $text): void
{
    $live->refresh();

    app(SaveDraft::class)->execute(new SaveDraftInput(
        $live->id,
        'Live title',
        ['type' => 'doc', 'content' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => $text]]]]],
        [],
        $live->working_revision_id,
        (string) $author->id,
    ));
}

it('gives a published item’s body from its published revision, not a later draft', function (): void {
    $author = User::factory()->create()->assignRole('editor');
    $item = pageArticle($author, 'Live harbour', words: 3);
    bodyDraftOver($item, $author, 'Unpublished text that must not leak');

    $body = ($this->reader)()->body($item->id);

    expect($body)->toBeInstanceOf(ItemBody::class)
        ->and($body->item->id)->toBe($item->id)
        ->and($body->item->title)->toBe('Live harbour')
        ->and($body->item->status)->toBe('published')
        ->and($body->revisionId)->toBe((string) $item->refresh()->published_revision_id)
        ->and(json_encode($body->document))->toContain('word word word')
        ->and(json_encode($body->document))->not->toContain('must not leak')
        ->and($body->fields)->toBeArray();
});

it('refuses a body a draft, private, protected, scheduled, trashed or missing item has', function (Closure $item, string $words): void {
    $author = User::factory()->create()->assignRole('editor');
    $id = $item($author);

    expect(fn () => ($this->reader)()->body($id))->toThrow(ReadRefused::class, $words);
})->with([
    'a draft' => [
        fn (User $author): string => lifecycleDraft($author, 'Not ready')->id,
        'Only a published public item has a body to read.',
    ],
    'a private item' => [
        function (User $author): string {
            $item = pageArticle($author, 'Private harbour');
            app(ChangeVisibility::class)->execute(new ChangeVisibilityInput($item->id, 'private', null, (string) $author->id));

            return $item->id;
        },
        'Only a published public item has a body to read.',
    ],
    'a password-protected item' => [
        function (User $author): string {
            $item = pageArticle($author, 'Protected harbour');
            app(ChangeVisibility::class)->execute(new ChangeVisibilityInput($item->id, 'protected', 'harbour-secret', (string) $author->id));

            return $item->id;
        },
        'Only a published public item has a body to read.',
    ],
    'a trashed item' => [
        function (User $author): string {
            $item = pageArticle($author, 'Gone harbour');
            pageTrash($item, $author);

            return $item->id;
        },
        'Only a published public item has a body to read.',
    ],
    'a scheduled item' => [
        function (User $author): string {
            $item = lifecycleDraft($author, 'Later harbour');
            schedFor($item, $author, now()->addDay()->toIso8601String());

            return $item->id;
        },
        'Only a published public item has a body to read.',
    ],
    'a missing item' => [
        fn (): string => '01ARZ3NDEKTSV4RRFFQ69G5FAV',
        'Only a published public item has a body to read.',
    ],
]);

it('refuses a body whose fields are too large to read in one piece, with the document', function (): void {
    $author = User::factory()->create()->assignRole('editor');
    $item = pageArticle($author, 'Heavy fields', words: 1);
    DB::table('content_revisions')
        ->where('id', $item->published_revision_id)
        ->update(['fields' => json_encode(['x' => str_repeat('y', 1_100_000)])]);

    expect(fn () => ($this->reader)()->body($item->id))->toThrow(ReadRefused::class, 'That item is too large to read in one piece.');
});

it('refuses a body too large to read in one piece', function (): void {
    $author = User::factory()->create()->assignRole('editor');
    $item = pageArticle($author, 'Long harbour', words: 1);
    DB::table('content_revisions')
        ->where('id', $item->published_revision_id)
        ->update(['document' => json_encode(['type' => 'doc', 'content' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => str_repeat('x', 1_100_000)]]]]])]);

    expect(fn () => ($this->reader)()->body($item->id))->toThrow(ReadRefused::class, 'That item is too large to read in one piece.');
});

it('gives the plugin its own published values, never another plugin’s or a draft’s (issue 1153)', function (): void {
    $author = User::factory()->create()->assignRole('editor');
    $item = pageArticle($author, 'Live harbour');
    $save = fn (string $revision, string $phrase): int => DB::table('content_revisions')->where('id', $revision)->update(['fields' => json_encode([
        SeoDeclarations::fieldsKey('librarian') => ['phrases' => [$phrase]],
        SeoDeclarations::fieldsKey('other') => ['secret' => 'theirs'],
    ])]);
    bodyDraftOver($item, $author, 'A later draft');
    $item->refresh();
    $save($item->published_revision_id, 'harbour');
    $save($item->working_revision_id, 'unpublished');

    $body = ($this->reader)()->body($item->id);

    expect($body->own)->toBe(['phrases' => ['harbour']])
        ->and(json_encode([$body->own, $body->fields]))->not->toContain('theirs');
});

it('says when an item was first published, on its body, card and list, and nothing for a draft (issue 1221)', function (): void {
    $author = User::factory()->create()->assignRole('editor');
    $item = pageArticle($author, 'Live harbour');
    DB::table('contents')->where('id', $item->id)->update(['published_at' => '2024-03-05 10:00:00+00']);
    $draft = lifecycleDraft($author, 'Not ready');
    $offered = app(PluginDoors::class)->for('tests/librarian', 'librarian', ['content.read'], []);
    $when = fn (ItemRef $ref): ?string => $ref->publishedAt;

    expect($when($offered[ItemBodyReader::class]->body($item->id)->item))->toBe('2024-03-05T10:00:00+00:00')
        ->and($when($offered[ItemCardReader::class]->card($item->id)->item))->toBe('2024-03-05T10:00:00+00:00')
        ->and($when($offered[ContentReader::class]->published(new ItemQuery)->items[0]))->toBe('2024-03-05T10:00:00+00:00')
        ->and($when(Payloads::item($draft)))->toBeNull();
});
