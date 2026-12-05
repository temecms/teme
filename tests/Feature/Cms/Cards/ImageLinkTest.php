<?php

declare(strict_types=1);

use App\Domain\Cards\DocumentRenderer;
use App\Domain\Cards\Exceptions\InvalidDocumentException;
use App\Domain\Cards\References;
use App\Domain\Cards\Types\ImageCard;
use App\Domain\Contents\Models\ContentRevision;
use App\Domain\Feeds\FeedBody;
use App\Domain\Feeds\FeedUrls;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
    Storage::fake('media');
    Storage::fake('media-originals');
    $this->author = User::factory()->create()->assignRole('editor');
    $this->image = lkImage($this->author);
});

/**
 * An image card showing the library image, with these link attributes.
 *
 * @param  array<string, mixed>  $link
 *
 * @return array<string, mixed>
 */
function ilCard(string $mediaId, array $link): array
{
    return ['type' => 'image', 'attrs' => ['id' => str_repeat('A', 26), 'mediaId' => $mediaId, 'alt' => 'Boats', 'caption' => 'The quay', ...$link]];
}

it('wraps the image, inside its figure and outside its caption, in a link to an outside address with noopener', function (): void {
    $html = app(DocumentRenderer::class)->html(docWith(ilCard($this->image->id, ['href' => 'https://shop.example.com/boats'])));

    expect($html)->toStartWith('<figure class="card-image card-image--column"><a href="https://shop.example.com/boats" rel="noopener"><img ')
        ->toContain('</a><figcaption>The quay</figcaption></figure>');
});

it('tells search engines a sponsored link was paid for, and opens a new tab only when asked', function (): void {
    $html = app(DocumentRenderer::class)->html(docWith(ilCard($this->image->id, ['href' => 'https://shop.example.com/boats', 'sponsored' => true, 'newTab' => true])));

    expect($html)->toContain('<a href="https://shop.example.com/boats" target="_blank" rel="noopener sponsored nofollow"><img ');
});

it('draws a link by ID at its target’s address now, and follows a slug change (rule 9)', function (): void {
    $target = addrPublished($this->author, 'Night market');
    $document = docWith(ilCard($this->image->id, ['href' => "teme:content/{$target->id}", 'sponsored' => true]));

    expect(app(DocumentRenderer::class)->html($document))->toContain('<a href="/night-market/" rel="sponsored nofollow"><img ');

    addrRename($target, 'the-night-market', $this->author);

    expect(app(DocumentRenderer::class)->html($document))->toContain('<a href="/the-night-market/" rel="sponsored nofollow"><img ');
});

it('draws the image alone once its link leads nowhere: a draft, or something gone', function (): void {
    $draft = lifecycleDraft($this->author, 'Not yet');

    foreach ([$draft->id, str_repeat('z', 26)] as $id) {
        $html = app(DocumentRenderer::class)->html(docWith(ilCard($this->image->id, ['href' => "teme:content/{$id}"])));

        expect($html)->toStartWith('<figure class="card-image card-image--column"><img ')->not->toContain('<a ');
    }
});

it('draws a link absolute in a feed', function (): void {
    $target = addrPublished($this->author, 'Night market');

    expect(app(FeedBody::class)->html(docWith(ilCard($this->image->id, ['href' => "teme:content/{$target->id}"]))))
        ->toContain('<a href="'.app(FeedUrls::class)->absolute('/night-market/').'"><img ');
});

it('counts what a link by ID leads to among the document’s references', function (): void {
    $target = addrPublished($this->author, 'Night market');

    expect(References::contentIds(docWith(ilCard($this->image->id, ['href' => "teme:content/{$target->id}"]))))->toBe([$target->id]);
});

it('accepts a link by ID, a path on this site and a web address', function (string $href): void {
    docValidate(docWith(ilCard($this->image->id, ['href' => $href, 'newTab' => false, 'sponsored' => true])));
})->with([
    'a link by ID' => 'teme:content/01k5z9p2qh7n3x4c8v6b0m1t2a',
    'a path' => '/shop/',
    'a web address' => 'https://shop.example.com/boats?ref=teme',
])->throwsNoExceptions();

it('refuses an address that is not on the web', function (string $href): void {
    docValidate(docWith(ilCard($this->image->id, ['href' => $href])));
})->with([
    'email' => 'mailto:shop@example.com',
    'phone' => 'tel:+44100',
    'script' => 'javascript:alert(1)',
])->throws(InvalidDocumentException::class);

it('says when an image’s link or its sponsored tick changes', function (): void {
    $card = app(ImageCard::class);
    $before = ['mediaId' => $this->image->id];

    expect($card->describeChange($before, [...$before, 'href' => 'https://shop.example.com/']))->toBe('Image — link changed')
        ->and($card->describeChange([...$before, 'href' => 'https://shop.example.com/'], [...$before, 'href' => 'https://shop.example.com/', 'sponsored' => true]))->toBe('Image — marked sponsored');
});

it('stores a link to this site’s own address by its target’s ID, never the address (rule 9)', function (): void {
    $target = addrPublished($this->author, 'Night market');
    $content = lifecycleDraft($this->author, 'Boats for sale');

    docSave($content, $this->author, docWith(ilCard($this->image->id, ['href' => url('/night-market/'), 'sponsored' => true])));

    $stored = json_encode(ContentRevision::query()->findOrFail($content->refresh()->working_revision_id)->document);

    expect($stored)->toContain(json_encode("teme:content/{$target->id}"))
        ->not->toContain('night-market');
});
