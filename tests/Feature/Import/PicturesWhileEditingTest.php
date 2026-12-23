<?php

declare(strict_types=1);

use App\Domain\Contents\ImportedContents;
use App\Domain\Contents\Models\ContentRevision;
use App\Domain\Contents\Operations\CompleteImportedContent;
use App\Domain\Contents\Operations\Input\CompleteImportedContentInput;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

// An import that brings an article's pictures while someone has it open is no
// one's change: their save goes on, with the pictures in (issue 1361).
beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
    Storage::fake('media');
    Storage::fake('media-originals');
    $this->admin = User::factory()->create()->assignRole('administrator');
    $this->media = mediaUpload($this->admin, mediaJpeg(), 'harbour.jpg');
    $this->picture = ['id' => (string) Str::ulid(), 'mediaId' => null, 'source' => 'https://old.example.com/harbour.jpg', 'alt' => 'The harbour'];
    $this->article = lifecycleDraft($this->admin, 'Harbour news');
    docSave($this->article, $this->admin, docWith(docText('The ferry runs.')));
    $this->open = (string) $this->article->refresh()->working_revision_id;
    // Only an import may leave a picture on the old site: written as one would have.
    ContentRevision::query()->whereKey($this->open)->update(['document' => json_encode(docWith(docText('The ferry runs.'), ['type' => 'image', 'attrs' => $this->picture]))]);

    // What the import does once the file has come: the same words, the picture from here.
    $this->arrive = function (string $words = 'The ferry runs.'): void {
        app(CompleteImportedContent::class)->execute(new CompleteImportedContentInput(
            (string) $this->article->id,
            ImportedContents::fingerprint($this->article->refresh()),
            docWith(docText($words), ['type' => 'image', 'attrs' => [...$this->picture, 'mediaId' => $this->media->id, 'source' => null]]),
            (array) ContentRevision::query()->find($this->article->working_revision_id)?->fields,
            (string) $this->admin->id,
        ));
    };
    $this->type = fn (string $basedOn, array $picture): mixed => $this->actingAs($this->admin)->postJson(route('content.autosave', $this->article->id), [
        'title' => 'Harbour news', 'document' => docWith(docText('The ferry runs at dawn.'), ['type' => 'image', 'attrs' => $picture]), 'fields' => [], 'terms' => [], 'based_on_revision_id' => $basedOn,
    ]);
});

it('hands the editor the pictures that arrived, instead of saying someone changed the article', function (): void {
    ($this->arrive)();

    ($this->type)($this->open, $this->picture)->assertOk()
        ->assertJsonPath('stale', true)
        ->assertJsonPath('changedBy', null)
        ->assertJsonPath('workingRevisionId', (string) $this->article->refresh()->working_revision_id)
        ->assertJsonPath('arrived.cards', [$this->picture['id'] => ['source' => null, 'mediaId' => $this->media->id]])
        ->assertJsonPath('arrived.fields', []);

    // Sent again on top of them, it is kept.
    ($this->type)((string) $this->article->working_revision_id, [...$this->picture, 'source' => null, 'mediaId' => $this->media->id])->assertOk()->assertJsonPath('stale', false);
});

it('still stops a save when the import brought other words, or a person saved', function (string $who): void {
    if ($who === 'the import') {
        ($this->arrive)('The ferry stopped.');
    } else {
        docSave($this->article, $this->admin, docWith(docText('A person wrote this.')));
    }

    ($this->type)($this->open, $this->picture)->assertOk()->assertJsonPath('stale', true)->assertJsonPath('arrived', null)->assertJsonPath('changedBy', $this->admin->name);
})->with(['the import', 'a person']);
