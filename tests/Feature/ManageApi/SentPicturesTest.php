<?php

declare(strict_types=1);

use App\Domain\Contents\Models\Content;
use App\Domain\Contents\Models\ContentAutosave;
use App\Domain\Contents\Models\ContentRevision;
use App\Domain\Contents\Models\ScheduledPublication;
use App\Domain\Contents\Operations\Input\SaveDraftInput;
use App\Domain\Contents\Operations\SaveDraft;
use App\Domain\ManageApi\Jobs\CopySentPictures;
use App\Domain\ManageApi\Operations\Input\UndoChangeInput;
use App\Domain\ManageApi\Operations\UndoChange;
use App\Domain\Media\Models\Media;
use App\Domain\Media\PictureHosts;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Sleep;
use Illuminate\Testing\TestResponse;
use Illuminate\Validation\ValidationException;
use Tests\Feature\ManageApi\ManageApiFixture;

uses(RefreshDatabase::class);

// An outside writing tool sends an article whose pictures are at addresses of
// its own servers: Teme copies each into the library once the article is
// saved, and shows its own (issue 587).

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
    Storage::fake('media');
    Storage::fake('media-originals');
    Queue::fake();
    Sleep::fake();
    dlServe(['pictures.example' => ['93.184.216.34'], 'cdn.example' => ['93.184.216.34']], [
        'pictures.example/boats.jpg' => fn () => Http::response(dlJpeg(), 200, ['Content-Type' => 'image/jpeg']),
        'pictures.example/dock.jpg' => fn () => Http::response(dlJpeg(500, 400), 200, ['Content-Type' => 'image/jpeg']),
        'pictures.example/gone.jpg' => fn () => Http::response('', 404),
    ]);

    $this->admin = User::factory()->create()->assignRole('administrator');
    $this->editor = User::factory()->create()->assignRole('editor');
    ManageApiFixture::on();
    $this->key = ManageApiFixture::key($this->editor, ['content.read', 'content.write', 'content.change', 'content.publish', 'media.write']);
    $this->picture = fn (string $name, string $alt = 'Boats at dawn'): string => '<figure><img src="https://pictures.example/'.$name.'" alt="'.$alt.'"><figcaption>The harbour</figcaption></figure>';
    $this->send = fn (string $html, array $with = [], ?string $key = null): TestResponse => $this->postJson('/api/manage/v1/items', ['type' => 'post', 'title' => 'Harbour lights', 'html' => '<p>The boats are back.</p>'.$html, ...$with], ManageApiFixture::headers($key ?? $this->key));
    $this->copy = function (): void {
        foreach (Queue::pushed(CopySentPictures::class) as $job) {
            app()->call([$job, 'handle']);
        }
    };
    $this->images = fn (?string $revision): array => array_values(array_map(fn (array $node): array => $node['attrs'], array_filter((array) ContentRevision::query()->findOrFail($revision)->document['content'], fn (array $node): bool => $node['type'] === 'image')));
});

it('copies an article’s pictures into the library and shows those, with their words', function (): void {
    $id = ($this->send)(($this->picture)('boats.jpg'))->assertCreated()->json('data.id');
    $sent = Content::query()->findOrFail($id);
    expect(($this->images)($sent->working_revision_id)[0]['source'])->toBe('https://pictures.example/boats.jpg');

    ($this->copy)();
    $media = Media::query()->sole();
    $now = Content::query()->findOrFail($id);
    $image = ($this->images)($now->working_revision_id)[0];

    expect($media->source_url)->toBe('https://pictures.example/boats.jpg')
        ->and($media->uploaded_by)->toBe($this->editor->id)
        ->and($now->working_revision_id)->not->toBe($sent->working_revision_id)
        ->and($image['mediaId'])->toBe((string) $media->id)
        ->and($image['source'])->toBeNull()
        ->and($image['alt'])->toBe('Boats at dawn')
        ->and($image['caption'])->toBe('The harbour')
        ->and(DB::table('media_usages')->where('content_id', $id)->where('media_id', $media->id)->exists())->toBeTrue()
        ->and($now->status)->toBe('draft');
});

it('shows a live article’s pictures from the library too, and leaves a newer draft the newest', function (): void {
    $id = ($this->send)(($this->picture)('boats.jpg'), ['status' => 'published'])->assertCreated()->json('data.id');
    $live = Content::query()->findOrFail($id);
    $this->patchJson('/api/manage/v1/items/'.$id, ['based_on' => $live->working_revision_id, 'title' => 'Harbour lights again'], ManageApiFixture::headers($this->key))->assertOk();
    $changed = Content::query()->findOrFail($id)->updated_at;

    $this->travel(5)->minutes();
    ($this->copy)();
    $now = Content::query()->findOrFail($id);

    expect($now->status)->toBe('published')
        ->and($now->published_revision_id)->not->toBe($now->working_revision_id)
        ->and(($this->images)($now->published_revision_id)[0]['mediaId'])->not->toBeNull()
        ->and(($this->images)($now->working_revision_id)[0]['mediaId'])->not->toBeNull()
        ->and(ContentRevision::query()->findOrFail($now->published_revision_id)->title)->toBe('Harbour lights')
        ->and(ContentRevision::query()->findOrFail($now->working_revision_id)->title)->toBe('Harbour lights again')
        ->and($now->updated_at->equalTo($changed))->toBeTrue()
        ->and((string) ContentRevision::query()->where('content_id', $id)->orderByDesc('id')->value('id'))->toBe((string) $now->working_revision_id);
});

it('keeps an article’s time to go live', function (): void {
    $id = ($this->send)(($this->picture)('boats.jpg'), ['status' => 'scheduled', 'publish_at' => now()->addDay()->format('Y-m-d\TH:i:s\Z')])->assertCreated()->json('data.id');

    ($this->copy)();
    $waiting = ScheduledPublication::query()->where('content_id', $id)->whereNull('cancelled_at')->sole();

    expect($waiting->revision_id)->toBe(Content::query()->findOrFail($id)->working_revision_id);
});

it('copies a picture an app adds later', function (): void {
    $id = ($this->send)('')->assertCreated()->json('data.id');
    Queue::assertNotPushed(CopySentPictures::class);
    $this->patchJson('/api/manage/v1/items/'.$id, ['based_on' => Content::query()->findOrFail($id)->working_revision_id, 'html' => ($this->picture)('dock.jpg')], ManageApiFixture::headers($this->key))->assertOk();

    ($this->copy)();
    expect(($this->images)(Content::query()->findOrFail($id)->working_revision_id)[0]['mediaId'])->toBe((string) Media::query()->sole()->id);
});

it('keeps where a picture links, and every link in the words, when it copies the picture', function (): void {
    $id = ($this->send)('<figure><a href="https://partner.example/tours" target="_blank" rel="sponsored"><img src="https://pictures.example/boats.jpg" alt="Boats"></a></figure><p>By <a href="https://partner.example/">our partner</a>.</p>')->assertCreated()->json('data.id');

    ($this->copy)();
    $revision = Content::query()->findOrFail($id)->working_revision_id;
    $image = ($this->images)($revision)[0];

    expect($image['mediaId'])->toBe((string) Media::query()->sole()->id)
        ->and($image['href'])->toBe('https://partner.example/tours')
        ->and($image['newTab'])->toBeTrue()
        ->and($image['sponsored'])->toBeTrue()
        ->and(json_encode(ContentRevision::query()->findOrFail($revision)->document, JSON_UNESCAPED_SLASHES))->toContain('"href":"https://partner.example/"');
});

it('leaves a picture it can’t fetch as it was, and copies the others', function (): void {
    $id = ($this->send)(($this->picture)('gone.jpg').($this->picture)('boats.jpg'))->assertCreated()->json('data.id');

    ($this->copy)();
    [$gone, $boats] = ($this->images)(Content::query()->findOrFail($id)->working_revision_id);

    expect($gone['source'])->toBe('https://pictures.example/gone.jpg')->and($gone['mediaId'])->toBeNull()
        ->and($boats['mediaId'])->not->toBeNull();
});

it('makes no revision when nothing could be fetched', function (): void {
    ($this->send)(($this->picture)('gone.jpg'))->assertCreated();
    ($this->copy)();

    expect(ContentRevision::query()->count())->toBe(1);
});

it('leaves the pictures of a site the owner named where they are', function (): void {
    cmSettings([PictureHosts::SETTING => "https://www.other.example/\ncdn.example"], 'media');
    $writer = ManageApiFixture::key($this->editor, ['content.write'], name: 'Writer');

    ($this->send)('<p><img src="https://img.cdn.example/a.jpg" alt="A"></p>', [], $writer)->assertCreated();
    Queue::assertNotPushed(CopySentPictures::class);
    expect(app(PictureHosts::class)->all())->toBe(['other.example', 'cdn.example'])
        ->and(app(PictureHosts::class)->without(['https://notcdn.example/a.jpg', 'https://CDN.example/a.jpg']))->toBe(['https://notcdn.example/a.jpg']);
});

it('refuses the pictures of a token, or a person, who may not add media', function (string $who): void {
    $person = $who === 'person' ? User::factory()->create()->assignRole('contributor') : $this->editor;
    $key = ManageApiFixture::key($person, $who === 'person' ? ['content.write', 'media.write'] : ['content.write'], name: 'Writer');

    ($this->send)(($this->picture)('boats.jpg'), [], $key)->assertStatus(422)->assertJsonPath('errors.0.parameter', 'body');
    expect(Content::query()->count())->toBe(0);
    ($this->send)('', [], $key)->assertCreated();
})->with(['token', 'person']);

it('still refuses a picture of another site in a person’s own save', function (): void {
    $id = ($this->send)('')->assertCreated()->json('data.id');
    $document = ['type' => 'doc', 'content' => [['type' => 'image', 'attrs' => ['id' => '01jc0000000000000000000000', 'source' => 'https://pictures.example/boats.jpg']]]];

    expect(fn () => app(SaveDraft::class)->execute(new SaveDraftInput($id, 'Mine', $document, [], Content::query()->findOrFail($id)->working_revision_id, (string) $this->editor->id)))->toThrow(ValidationException::class);
});

it('waits while somebody has unsaved work on the article', function (): void {
    $id = ($this->send)(($this->picture)('boats.jpg'))->assertCreated()->json('data.id');
    $revision = Content::query()->findOrFail($id)->working_revision_id;
    ContentAutosave::query()->create(['content_id' => $id, 'user_id' => $this->editor->id, 'based_on_revision_id' => $revision, 'title' => 'Mine', 'document' => ['type' => 'doc', 'content' => []], 'fields' => [], 'terms' => [], 'saved_at' => now()]);

    ($this->copy)();
    expect(Content::query()->findOrFail($id)->working_revision_id)->toBe($revision);
    $again = Queue::pushed(CopySentPictures::class)->last();
    expect($again->waited)->toBe(1)->and($again->delay)->not->toBeNull();

    ContentAutosave::query()->delete();
    app()->call([$again, 'handle']);
    expect(($this->images)(Content::query()->findOrFail($id)->working_revision_id)[0]['mediaId'])->not->toBeNull();
    // Fetched once: what it has is handed on.
    Http::assertSentCount(1);
});

it('leaves what the app did undoable', function (): void {
    $id = ($this->send)(($this->picture)('boats.jpg'))->assertCreated()->json('data.id');
    $this->patchJson('/api/manage/v1/items/'.$id, ['based_on' => Content::query()->findOrFail($id)->working_revision_id, 'title' => 'Later'], ManageApiFixture::headers($this->key))->assertOk();
    ($this->copy)();
    $undo = fn (): string => app(UndoChange::class)->execute(new UndoChangeInput((string) DB::table('api_changes')->whereNull('undone_at')->orderByDesc('created_at')->orderByDesc('id')->value('id'), (string) $this->admin->id));

    $undo();
    expect(Content::query()->findOrFail($id)->title)->toBe('Harbour lights');

    // Back to a revision from before the copying: its pictures are the library's again.
    app()->call([Queue::pushed(CopySentPictures::class)->last(), 'handle']);
    expect(($this->images)(Content::query()->findOrFail($id)->working_revision_id)[0]['mediaId'])->toBe((string) Media::query()->sole()->id);
});
