<?php

declare(strict_types=1);

use App\Domain\Contents\Models\Content;
use App\Domain\ManageApi\Operations\Input\UndoChangeInput;
use App\Domain\ManageApi\Operations\UndoChange;
use App\Domain\People\Credits;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\Feature\ManageApi\ManageApiFixture;
use Tests\Fixtures\Languages\Languages;

uses(RefreshDatabase::class);

// What an outside writing tool sends with an article beside its words: its
// language, the article it translates, and everyone it credits (issue 592).

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
    $this->admin = User::factory()->create(['name' => 'Ada Admin'])->assignRole('administrator');
    $this->editor = User::factory()->create(['name' => 'Eda Editor'])->assignRole('editor');
    $this->obi = User::factory()->create(['name' => 'Obi Writer'])->assignRole('author');
    $this->uche = User::factory()->create(['name' => 'Uche Writer'])->assignRole('author');
    ManageApiFixture::on();
    $this->key = ManageApiFixture::key($this->editor, ['site.read', 'content.read', 'content.write', 'content.change', 'content.publish']);
    $this->create = fn (array $with = [], ?string $key = null): TestResponse => $this->postJson('/api/manage/v1/items', ['type' => 'post', 'title' => 'Harbour lights', 'html' => '<p>The boats are back.</p>', ...$with], ManageApiFixture::headers($key ?? $this->key));
    $this->read = fn (string $id, ?string $key = null): TestResponse => $this->getJson('/api/manage/v1/items/'.$id, ManageApiFixture::headers($key ?? $this->key))->assertOk();
    $this->credited = fn (string $id): array => app(Credits::class)->bylines($id);
});

it('writes an item in the language named, linked to the item it translates', function (): void {
    Languages::set(['fr'], []);
    $english = ($this->create)()->assertCreated()->json('data.id');
    $french = ($this->create)(['title' => 'Les lumières du port', 'language' => 'fr', 'translation_of' => $english])->assertCreated()->json('data.id');

    ($this->read)($french)->assertJsonPath('data.language', 'fr')->assertJsonPath('data.translations', [['id' => $english, 'language' => 'en']]);
    ($this->read)($english)->assertJsonPath('data.language', 'en')->assertJsonPath('data.translations', [['id' => $french, 'language' => 'fr']]);
});

it('leaves out a translation the key’s person may not see', function (): void {
    Languages::set(['fr'], []);
    $english = ($this->create)(['status' => 'published'])->assertCreated()->json('data.id');
    ($this->create)(['language' => 'fr', 'translation_of' => $english])->assertCreated();
    $others = ManageApiFixture::key($this->obi, ['content.read'], name: 'Reader');

    ($this->read)($english, $others)->assertJsonPath('data.translations', []);
});

it('refuses a language or an original it can’t use, and keeps no draft', function (array $with, string $field): void {
    Languages::set(['fr'], []);
    $english = ($this->create)()->assertCreated()->json('data.id');
    $with = array_map(fn (mixed $value): mixed => $value === 'THE ENGLISH' ? $english : $value, $with);

    ($this->create)($with)->assertStatus(422)->assertJsonPath('errors.0.parameter', $field);
    expect(DB::table('contents')->count())->toBe(1);
})->with([
    'a language the site hasn’t' => [['language' => 'xx'], 'language'],
    'no text' => [['language' => 7], 'language'],
    'no such item' => [['language' => 'fr', 'translation_of' => '01jc0000000000000000000000'], 'translation_of'],
    'one version of a language already' => [['translation_of' => 'THE ENGLISH'], 'translation_of'],
    'an item of another type' => [['type' => 'page', 'language' => 'fr', 'translation_of' => 'THE ENGLISH'], 'translation_of'],
]);

it('credits everyone named, in order, and the item stays the key’s person’s', function (): void {
    $id = ($this->create)(['authors' => [$this->uche->id, $this->obi->id]])->assertCreated()->json('data.id');

    expect((int) Content::query()->findOrFail($id)->author_id)->toBe($this->editor->id);
    ($this->read)($id)->assertJsonPath('data.authors', [['id' => $this->uche->id, 'name' => 'Uche Writer'], ['id' => $this->obi->id, 'name' => 'Obi Writer']])
        ->assertJsonPath('data.author.id', $this->editor->id);
});

it('says who is credited when nobody was named: its owner', function (): void {
    $id = ($this->create)()->assertCreated()->json('data.id');

    ($this->read)($id)->assertJsonPath('data.authors', [['id' => $this->editor->id, 'name' => 'Eda Editor']]);
});

it('refuses authors it can’t credit, and keeps no draft', function (mixed $authors, array $with = []): void {
    ($this->create)(['authors' => $authors, ...$with])->assertStatus(422)->assertJsonPath('errors.0.parameter', 'authors');

    expect(DB::table('contents')->count())->toBe(0);
})->with([
    'words' => ['Obi'],
    'names' => [['Obi Writer']],
    'nobody by that ID' => [[999_999]],
    'beside author' => [[1], ['author' => 1]],
]);

it('refuses the same person twice, and keeps no draft', function (): void {
    ($this->create)(['authors' => [$this->obi->id, $this->obi->id]])->assertStatus(422)->assertJsonPath('errors.0.parameter', 'authors');

    expect(DB::table('contents')->count())->toBe(0);
});

it('lets a writer’s key credit no other account', function (): void {
    $key = ManageApiFixture::key($this->obi, ['content.write'], name: 'Obi’s tool');

    ($this->create)(['authors' => [$this->uche->id]], $key)->assertStatus(422)->assertJsonPath('errors.0.parameter', 'authors');
    expect(DB::table('contents')->count())->toBe(0);
});

it('changes who an item credits, gives it back to its owner, and undoes it', function (): void {
    $id = ($this->create)(['authors' => [$this->obi->id]])->assertCreated()->json('data.id');
    $change = fn (array $authors): TestResponse => $this->patchJson('/api/manage/v1/items/'.$id, ['based_on' => ($this->read)($id)->json('data.revision'), 'authors' => $authors], ManageApiFixture::headers($this->key));
    $undo = fn (): string => app(UndoChange::class)->execute(new UndoChangeInput((string) DB::table('api_changes')->orderByDesc('created_at')->orderByDesc('id')->value('id'), (string) $this->admin->id));

    $change([$this->uche->id, $this->obi->id])->assertOk();
    expect(($this->credited)($id))->toBe(["user:{$this->uche->id}", "user:{$this->obi->id}"])
        ->and($undo())->toBe('Changed the author of “Harbour lights”')
        ->and(($this->credited)($id))->toBe(["user:{$this->obi->id}"]);

    $change([])->assertOk();
    expect(($this->credited)($id))->toBe([]);
});

it('needs content.publish to change who a live item credits', function (): void {
    $id = ($this->create)(['status' => 'published'])->assertCreated()->json('data.id');
    $key = ManageApiFixture::key($this->editor, ['content.read', 'content.change'], name: 'Drafts only');

    $this->patchJson('/api/manage/v1/items/'.$id, ['based_on' => ($this->read)($id)->json('data.revision'), 'authors' => [$this->obi->id]], ManageApiFixture::headers($key))->assertForbidden();
    expect(($this->credited)($id))->toBe([]);
});
