<?php

declare(strict_types=1);

use App\Domain\Feeds\Feed;
use App\Domain\Feeds\FeedBuilder;
use App\Domain\Feeds\FeedImage;
use App\Domain\Feeds\FeedItem;
use App\Domain\Feeds\FeedSubject;
use App\Domain\Feeds\Rss2;
use App\Domain\Media\Models\Media;
use App\Domain\Media\StorageKeys;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

/** Makes the width a feed's lead picture uses, as the first reader's request for it does (issue 1012). */
function feedMakeLeadCopy(Media $media): void
{
    test()->get('/storage/media/'.StorageKeys::variant($media->id, 1, $media->name, 'w1280'))->assertOk();
}

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
    Storage::fake('media');
    Storage::fake('media-originals');
    $this->author = User::factory()->create()->assignRole('author');
    $this->site = fn (): Feed => app(FeedBuilder::class)->build(FeedSubject::site());
});

it('gives an item with a featured image an enclosure of its address, length in bytes and type, beside its media:content', function (): void {
    $media = pageImage($this->author, 1600, 900);
    pageArticle($this->author, 'With a picture', featured: $media);
    feedMakeLeadCopy($media);

    $feed = ($this->site)();
    $image = $feed->items[0]->image;
    $xml = feedParse((new Rss2)->render($feed));

    expect($image)->not->toBeNull()
        ->and($image?->length)->toBeGreaterThan(0)
        ->and($xml->evaluate('string(//item/enclosure/@url)'))->toBe($image?->url)
        ->and($xml->evaluate('string(//item/enclosure/@type)'))->toBe('image/webp')
        ->and((int) $xml->evaluate('string(//item/enclosure/@length)'))->toBe($image?->length)
        ->and($xml->evaluate('count(//item/media:content)'))->toBe(1.0);
});

it('gives an item without a featured image no enclosure and no picture at the top of its body', function (): void {
    pageArticle($this->author, 'Plain story');
    pageArticle($this->author, 'With a picture', featured: pageImage($this->author, 1600, 900));

    $feed = ($this->site)();
    $xml = feedParse((new Rss2)->render($feed));

    expect($feed->items[1]->image)->toBeNull()
        ->and($feed->items[1]->html)->not->toContain('<img')
        ->and($xml->evaluate('count(//item[title="Plain story"]/enclosure)'))->toBe(0.0)
        ->and($xml->evaluate('count(//item[title="Plain story"]/media:content)'))->toBe(0.0);
});

it('puts the featured image at the top of the full text, ahead of the body', function (): void {
    $media = pageImage($this->author, 1600, 900);
    pageArticle($this->author, 'With a picture', featured: $media);

    $item = ($this->site)()->items[0];

    expect($item->html)->toStartWith('<img src="'.$item->image?->url.'" alt="" width="1280" height="720">')
        ->and($item->html)->toContain('word');
});

it('does not repeat the featured image when the body already starts with it', function (): void {
    $media = pageImage($this->author, 1600, 900);
    pageArticleFromDocument($this->author, 'Same picture', [pageImageNode($media, (string) Str::ulid()), ['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'Body text']]]], $media);

    $item = ($this->site)()->items[0];

    expect($item->image)->not->toBeNull()
        ->and(substr_count((string) $item->html, '<img'))->toBe(1)
        ->and($item->html)->toStartWith('<figure>');
});

it('puts no picture in the body of an excerpt feed, but still gives the enclosure', function (): void {
    cmSettings(['feed_content' => 'excerpt'], 'reading');
    $media = pageImage($this->author, 1600, 900);
    pageArticle($this->author, 'With a picture', featured: $media);
    feedMakeLeadCopy($media);

    $feed = ($this->site)();
    $xml = feedParse((new Rss2)->render($feed));

    expect($feed->items[0]->html)->toBeNull()
        ->and($xml->evaluate('count(//item/content:encoded)'))->toBe(0.0)
        ->and($xml->evaluate('count(//item/enclosure)'))->toBe(1.0);
});

it('gives no enclosure for a picture whose size was not recorded, and keeps its media:content', function (): void {
    $image = new FeedImage('https://example.test/storage/picture.webp', 'image/webp', 1200, 675, 0);
    $item = new FeedItem('teme:content/1', 'No size', 'https://example.test/no-size/', null, CarbonImmutable::now(), [], 'Summary.', null, $image);
    $feed = new Feed('Site', 'https://example.test/', 'https://example.test/feed/', 'Site', 'en', null, [$item], 'noindex, follow');

    $xml = feedParse((new Rss2)->render($feed));

    expect($xml->evaluate('count(//item/enclosure)'))->toBe(0.0)
        ->and($xml->evaluate('count(//item/media:content)'))->toBe(1.0);
});
