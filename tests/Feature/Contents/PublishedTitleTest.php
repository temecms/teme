<?php

declare(strict_types=1);

use App\Domain\Contents\Operations\Input\SchedulePublicationInput;
use App\Domain\Contents\Operations\SchedulePublication;
use App\Domain\Plugins\Doors\PluginDoors;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Teme\Contracts\Content\ContentWriter;
use Teme\Contracts\Content\NewItem;
use Teme\Contracts\Content\WriteRefused;
use Tests\Fixtures\Plugins\PluginFixtures;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
    $this->editor = User::factory()->create()->assignRole('editor');
});

afterEach(fn () => PluginFixtures::forget());

it('refuses to publish an item with no title, or only spaces, and leaves it a draft (issue 1217)', function (string $title): void {
    $draft = lifecycleDraft($this->editor, $title);

    expect(fn () => listsPublish($draft, $this->editor))->toThrow(ValidationException::class, 'Give it a title before you publish.');
    expect($draft->refresh()->status)->toBe('draft')
        ->and($draft->published_revision_id)->toBeNull();
})->with(['none' => [''], 'spaces' => ['   ']]);

it('refuses to schedule one, when the person is there to be told', function (): void {
    $draft = lifecycleDraft($this->editor, '');

    expect(fn () => app(SchedulePublication::class)->execute(new SchedulePublicationInput($draft->id, $draft->working_revision_id, 'publish', now()->addDay()->toIso8601String(), (string) $this->editor->id)))
        ->toThrow(ValidationException::class, 'Give it a title before you publish.');
});

it('tells the person in the list, and a plugin through its writer', function (): void {
    $draft = lifecycleDraft($this->editor, '');
    $this->actingAs($this->editor)->post(route('content.action', ['type' => 'posts', 'content' => $draft->id, 'action' => 'publish'], false))->assertSessionHasErrors(['title' => 'Give it a title before you publish.']);
    expect($draft->refresh()->status)->toBe('draft');

    PluginFixtures::use('writer');
    $writer = app(PluginDoors::class)->for('tests/writer', 'writer', ['content.write', 'content.publish'], [])[ContentWriter::class];
    $item = $writer->create(new NewItem('post', '', ['type' => 'doc', 'content' => []]), (string) $this->editor->id);

    expect(fn () => $writer->publish($item, (string) $this->editor->id))->toThrow(WriteRefused::class, 'Give it a title before you publish.');
});

it('still updates an item that is live without a title, so an old one is never locked', function (): void {
    $post = lifecycleDraft($this->editor, 'Harbour');
    listsPublish($post, $this->editor);
    DB::table('content_revisions')->where('content_id', $post->id)->update(['title' => '']);
    DB::table('contents')->where('id', $post->id)->update(['title' => '']);

    listsPublish($post->refresh(), $this->editor);

    expect($post->refresh()->status)->toBe('published');
});
