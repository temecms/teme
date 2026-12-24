<?php

declare(strict_types=1);

use App\Domain\Comments\Models\Comment;
use App\Domain\Contents\Models\Content;
use App\Domain\Contents\Models\ContentRevision;
use App\Domain\Hooks\HookDispatcher;
use App\Domain\Taxonomy\Models\Term;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\AssertionFailedError;
use Teme\Contracts\Comments\CommentStatusChanged;
use Teme\Contracts\Content\ContentDeleted;
use Teme\Contracts\Content\ContentRestored;
use Teme\Contracts\Content\ContentScheduled;
use Teme\Contracts\Content\ItemRef;
use Teme\Contracts\Media\MediaStored;
use Teme\Testing\InteractsWithTeme;
use Teme\Testing\SentRequest;
use Tests\Fixtures\Plugins\PluginFixtures;

uses(RefreshDatabase::class, InteractsWithTeme::class);

beforeEach(fn () => config(['teme.version' => PluginFixtures::TEME]));

afterEach(fn () => PluginFixtures::forget());

it('publishes through the Operations, a running plugin hears it, and the item has its address', function (): void {
    $this->plugin(PluginFixtures::path('contributor'))->enable();
    $outbound = $this->outbound();

    $item = $this->publish('Hello world');

    expect($item)->toBeInstanceOf(ItemRef::class)
        ->and($item->status)->toBe('published')
        ->and($item->url)->toEndWith('/hello-world/');

    $outbound->assertSent(fn (SentRequest $sent): bool => $sent->url === 'https://api.example.com/published' && $sent->json()['id'] === $item->id);
});

it('writes a draft with no address', function (): void {
    $item = $this->draft('Not yet', 'page');

    expect($item->type)->toBe('page')
        ->and($item->status)->toBe('draft')
        ->and($item->url)->toBeNull();
});

it('unpublishes and trashes an item, which then has no address', function (): void {
    $item = $this->publish('Short lived');

    expect($this->unpublish($item)->url)->toBeNull()
        ->and($this->trash($item)->url)->toBeNull()
        ->and(Content::withTrashed()->findOrFail($item->id)->trashed())->toBeTrue();
});

it('refuses a contributor who publishes, as the admin would', function (): void {
    $contributor = $this->person('contributor');
    $item = $this->draft('Mine', by: $contributor);

    expect(fn () => $this->publish($item, by: $contributor))->toThrow(AssertionFailedError::class, 'Publishing "Mine" was refused');
});

it('publishes with a category, tags, an author, a picture, headings and comments, all through Operations', function (): void {
    $author = $this->person('editor');

    $item = $this->publish('Rich post', options: [
        'author' => $author,
        'category' => 'Travel',
        'tags' => ['Coast', 'Winter'],
        'body' => ['Opening words.', 'Under the first heading.'],
        'headings' => ['First heading'],
        'image' => true,
        'comments' => ['A first comment.', 'A second comment.'],
    ]);

    $content = Content::query()->findOrFail($item->id);
    $document = json_encode(ContentRevision::query()->findOrFail($content->published_revision_id)->document);

    expect($item->status)->toBe('published')
        ->and($content->author_id)->toBe($author->id)
        ->and($document)->toContain('First heading')->toContain('Under the first heading.')
        ->and(Term::query()->whereIn('name', ['Travel', 'Coast', 'Winter'])->count())->toBe(3)
        ->and(Comment::query()->where('content_id', $item->id)->where('status', 'approved')->count())->toBe(2);

    $this->fetch('/rich-post/')->assertOk()->assertSee('First heading')->assertSee('A first comment.')->assertSee('Travel');
});

it('publishes a picture of the given file as the featured image', function (): void {
    $item = $this->publish('Pictured post', options: ['image' => mediaJpeg(800, 600)]);

    expect(DB::table('media_usages')->where('content_id', $item->id)->count())->toBeGreaterThan(0);
});

it('reuses a category the site already has', function (): void {
    $this->publish('One', options: ['category' => 'News']);
    $this->publish('Two', options: ['category' => 'News']);

    expect(Term::query()->where('name', 'News')->count())->toBe(1);
});

it('keeps the body it was given: the published revision reads back with every paragraph and heading (issue 857)', function (): void {
    $item = $this->publish('Body kept', options: [
        'body' => ['First paragraph.', 'Second paragraph.'],
        'headings' => ['A heading'],
    ]);

    $content = Content::query()->findOrFail($item->id);
    $revision = ContentRevision::query()->findOrFail($content->published_revision_id);
    $document = json_encode($revision->document);

    expect($revision->document['content'] ?? [])->not->toBeEmpty()
        ->and($document)->toContain('First paragraph.')->toContain('Second paragraph.')->toContain('A heading');

    $this->fetch('/body-kept/')->assertOk()->assertSee('First paragraph.')->assertSee('Second paragraph.');
});

it('publishes an article holding a plugin’s card, checked as the editor checks it, and the plugin draws it (issue 1141)', function (): void {
    $this->plugin(PluginFixtures::path('cardbox'))->enable();

    $item = $this->publish('A review', options: ['body' => ['Intro.'], 'cards' => [['card' => 'cardbox:slot', 'values' => ['label' => 'Our pick']]]]);

    $this->fetch((string) parse_url((string) $item->url, PHP_URL_PATH))->assertOk()
        ->assertSeeInOrder(['Intro.', 'data-plugin-card="cardbox:slot"', 'Our pick'], false);

    expect(fn () => $this->publish('Wrong', options: ['cards' => [['card' => 'cardbox:slot', 'values' => ['nothing' => 'like it']]]]))->toThrow(AssertionFailedError::class);
});

it('schedules, restores and deletes an item, uploads a file and leaves a comment, each heard as on a site', function (): void {
    Storage::fake('media');
    Storage::fake('media-originals');
    $heard = [];

    foreach ([ContentScheduled::class, ContentRestored::class, ContentDeleted::class, MediaStored::class, CommentStatusChanged::class] as $hook) {
        app(HookDispatcher::class)->subscriber('core')->on($hook, function () use (&$heard, $hook): void {
            $heard[class_basename($hook)] = ($heard[class_basename($hook)] ?? 0) + 1;
        });
    }

    expect($this->schedule($this->draft('Later'), now()->addDay())->status)->toBe('scheduled');

    $item = $this->publish('Harbour news');
    $this->trash($item);
    expect($this->restore($item)->status)->toBe('published');

    $first = $this->upload('Ferry.png');
    $second = $this->upload();
    expect($first->filename)->toBe('Ferry.png')->and($second->id)->not->toBe($first->id);

    $comment = $this->comment($item, 'Lovely piece.');
    $approved = $heard['CommentStatusChanged'];
    $this->moderate($comment, 'spam');
    expect($heard['CommentStatusChanged'])->toBe($approved + 1);

    $this->deleteForGood($item);
    expect(Content::withTrashed()->find($item->id))->toBeNull()
        ->and(array_diff_key($heard, ['CommentStatusChanged' => true]))->toBe(['ContentScheduled' => 1, 'ContentRestored' => 1, 'MediaStored' => 2, 'ContentDeleted' => 1]);
});
