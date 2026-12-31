<?php

declare(strict_types=1);

use App\Domain\Api\Llms\MarkdownDocument;
use App\Domain\Cards\DocumentRenderer;
use App\Domain\Feeds\FeedBody;
use App\Domain\Media\Models\Media;
use App\Domain\Media\Operations\Input\UpdateMediaDetailsInput;
use App\Domain\Media\Operations\UpdateMediaDetails;
use App\Domain\Site\LeadImage;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
    Storage::fake('media');
    Storage::fake('media-originals');
    $this->author = User::factory()->create()->assignRole('author');

    // An image the library credits, through the real Operation.
    $this->credited = function (string $credit): Media {
        $media = pageImage($this->author, 800, 600);
        app(UpdateMediaDetails::class)->execute(new UpdateMediaDetailsInput($media->id, (string) $this->author->id, $media->title, $media->alt, $media->caption, $credit));

        return $media->refresh();
    };
});

it('gives the editor each image\'s credit with the media it opens on', function (): void {
    $featured = ($this->credited)('Photo: Ada Okafor');
    $content = lifecycleDraft($this->author, 'Harbour festival');
    docSave($content, $this->author, docWith(docText('Three days of music.')), refsFeatured($featured));

    $this->actingAs($this->author)->get("/admin/content/{$content->id}/edit")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where("session.media.{$featured->id}.credit", 'Photo: Ada Okafor'));
});

it('gives an image chosen later its credit through the card media the editor asks for, and null for one with none', function (): void {
    $credited = ($this->credited)('Photo: Ada Okafor');
    $plain = pageImage($this->author, 640, 480);

    $this->actingAs($this->author)
        ->getJson('/admin/content/card-media?'.http_build_query(['ids' => [$credited->id, $plain->id]]))
        ->assertOk()
        ->assertJsonPath("{$credited->id}.credit", 'Photo: Ada Okafor')
        ->assertJson([$plain->id => ['credit' => null]]);
});

it('shows readers the library\'s credit under an image that has none of its own, escaped, and its own where it has one (issue 2013)', function (string $library, ?string $own, string $caption): void {
    $media = ($this->credited)($library);
    $html = app(DocumentRenderer::class)->html(docWith(['type' => 'image', 'attrs' => ['id' => str_repeat('A', 26), 'mediaId' => $media->id, 'credit' => $own]]));

    expect(str_contains($html, '<figcaption>') ? Str::between($html, '<figcaption>', '</figcaption>') : '')->toBe($caption);
})->with([
    'the library\'s' => ['Photo: Ada & Obi', null, '<span class="credit">Photo: Ada &amp; Obi</span>'],
    'an empty one is none' => ['Photo: Ada Okafor', ' ', '<span class="credit">Photo: Ada Okafor</span>'],
    'its own' => ['Photo: Ada Okafor', 'Harbour Trust', '<span class="credit">Harbour Trust</span>'],
    'neither' => ['', null, ''],
]);

it('gives feeds, the Markdown of an article and the editor the credit readers see (issue 2013)', function (?string $own, bool $hidden, string $shown): void {
    $media = ($this->credited)('Photo: Ada Okafor');
    $attrs = ['id' => str_repeat('A', 26), 'mediaId' => $media->id, 'credit' => $own, 'hideCredit' => $hidden];
    $document = docWith(['type' => 'image', 'attrs' => $attrs]);
    docValidate($document);

    $page = app(DocumentRenderer::class)->html($document);
    $feed = app(FeedBody::class)->html($document);
    $markdown = MarkdownDocument::of($document);

    if ($shown === '') {
        expect($page)->not->toContain('<figcaption>')
            ->and($feed)->not->toContain('<figcaption>')
            ->and($markdown)->toStartWith('![')->toEndWith(')')->not->toContain("\n");
    } else {
        expect($page)->toContain("<span class=\"credit\">{$shown}</span>")
            ->and($feed)->toContain("<small>{$shown}</small>")
            ->and($markdown)->toEndWith("\n\n{$shown}");
    }

    expect(guardCall('components/editor/cards/image-credit.ts', 'imageCredit', [[$attrs, ['credit' => 'Photo: Ada Okafor']]]))->toBe([$shown]);
})->with([
    'the library\'s' => [null, false, 'Photo: Ada Okafor'],
    'its own' => ['Harbour Trust', false, 'Harbour Trust'],
    'the library\'s hidden' => [null, true, ''],
    'its own hidden' => ['Harbour Trust', true, ''],
]);

it('gives a theme the lead picture\'s credit as the image card shows it (issue 2013)', function (array $card, ?string $credit): void {
    $media = ($this->credited)('Photo: Ada Okafor');
    $content = lifecycleDraft($this->author, 'Harbour festival');
    $document = docWith(['type' => 'image', 'attrs' => ['id' => str_repeat('A', 26), 'mediaId' => $media->id, ...$card]]);

    expect(app(LeadImage::class)->for($content, $document, true)['ref']?->credit)->toBe($credit);
})->with([
    'the library\'s' => [[], 'Photo: Ada Okafor'],
    'its own' => [['credit' => 'Harbour Trust'], 'Harbour Trust'],
    'hidden' => [['hideCredit' => true], null],
]);

it('changes the credit on a published page when it is changed in Media', function (): void {
    $media = ($this->credited)('Photo: Ada Okafor');
    headPost($this->author, 'Harbour festival', nodes: [['type' => 'image', 'attrs' => ['id' => str_repeat('A', 26), 'mediaId' => $media->id]]]);

    expect((string) addrGet('/harbour-festival/')->getContent())->toContain('<span class="credit">Photo: Ada Okafor</span>');

    app(UpdateMediaDetails::class)->execute(new UpdateMediaDetailsInput($media->id, (string) $this->author->id, $media->title, $media->alt, $media->caption, 'Photo: Obi Eze'));
    app()->forgetScopedInstances();

    expect((string) addrGet('/harbour-festival/')->getContent())->toContain('<span class="credit">Photo: Obi Eze</span>')->not->toContain('Ada Okafor');
});

it('gives the editor each image\'s licence beside its credit, and null where there is none (I-236)', function (?string $credit, ?string $licence): void {
    $media = pageImage($this->author, 800, 600);
    app(UpdateMediaDetails::class)->execute(new UpdateMediaDetailsInput($media->id, (string) $this->author->id, $media->title, $media->alt, $media->caption, $credit, licence: $licence));
    $content = lifecycleDraft($this->author, 'Harbour festival');
    docSave($content, $this->author, docWith(docText('Three days of music.')), refsFeatured($media));

    $this->actingAs($this->author)->get("/admin/content/{$content->id}/edit")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where("session.media.{$media->id}.credit", $credit)
            ->where("session.media.{$media->id}.licence", $licence));

    $this->actingAs($this->author)
        ->getJson('/admin/content/card-media?'.http_build_query(['ids' => [$media->id]]))
        ->assertOk()
        ->assertJson([$media->id => ['credit' => $credit, 'licence' => $licence]]);
})->with([
    'a credit and a licence' => ['Photo: Ada Okafor', 'CC BY 4.0'],
    'a licence alone' => [null, 'CC BY 4.0'],
    'neither' => [null, null],
]);
