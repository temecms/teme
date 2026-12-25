<?php

declare(strict_types=1);

use App\Domain\Support\Queries\Cursor;
use App\Domain\Taxonomy\Operations\CreateTerm;
use App\Domain\Taxonomy\Operations\Input\SaveTermInput;
use App\Domain\Taxonomy\Queries\TermList;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
    Storage::fake('media');
    Storage::fake('media-originals');
    $this->admin = User::factory()->create()->assignRole('administrator');
});

/** Links nobody was given: no cursor at all, one of the wrong shape, words or a day that isn't one for the time, and a NUL. */
dataset('edited cursors', [
    'not a cursor' => ['zzz!'],
    'the wrong shape' => [Cursor::encode(['one'])],
    'words for the time' => [Cursor::encode(['yesterday-ish', '01k9f1e1d0000000000000aa01'])],
    'a day that isn’t one' => [Cursor::encode(['2026-02-31 10:00:00+00', '01k9f1e1d0000000000000aa01'])],
    'a number for the time' => [Cursor::encode([7, 8])],
    'a NUL' => [Cursor::encode(["a\0b", "c\0d"])],
]);

it('answers a list’s edited paging link with its first page, never an error (issue 63)', function (string $edited): void {
    $content = lifecycleDraft($this->admin, 'Harbour festival');
    $image = mediaUpload($this->admin, mediaJpeg(400, 300), 'harbour.jpg');
    $edited = urlencode($edited);

    foreach (['before', 'after'] as $way) {
        foreach (['', '&sort=published&tab=published', '&tab=trash', '&sort=author', '&sort=title'] as $view) {
            $this->actingAs($this->admin)->get("/admin/posts?{$way}={$edited}{$view}")->assertOk();
        }

        $this->actingAs($this->admin)->get("/admin/media?{$way}={$edited}")->assertOk();
        $this->actingAs($this->admin)->get("/admin/media?tab=trash&{$way}={$edited}")->assertOk();
        $this->actingAs($this->admin)->getJson(route('media.picker', [], false)."?{$way}={$edited}")->assertOk()->assertJsonPath('rows.0.id', $image->id);
    }

    $this->actingAs($this->admin)->getJson(route('content.revisions.index', ['content' => $content->id], false)."?after={$edited}")->assertOk()->assertJsonCount(1, 'rows');
})->with('edited cursors');

it('shows the first terms, not the last, for an edited link back (issue 63)', function (string $edited): void {
    foreach (range(1, 51) as $n) {
        app(CreateTerm::class)->execute(new SaveTermInput('tag', sprintf('Tag %03d', $n), null, null, null, (string) $this->admin->id));
    }

    expect(app(TermList::class)->page('tag', null, null, $edited)['rows'][0]['name'])->toBe('Tag 001');
})->with(['not a cursor' => ['zzz!'], 'the wrong shape' => [Cursor::encode(['one'])]]);
