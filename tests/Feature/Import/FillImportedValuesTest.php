<?php

declare(strict_types=1);

use App\Domain\Contents\Models\Content;
use App\Domain\Contents\Operations\Input\PublishRevisionInput;
use App\Domain\Contents\Operations\Input\SaveDraftInput;
use App\Domain\Contents\Operations\PublishRevision;
use App\Domain\Contents\Operations\SaveDraft;
use App\Domain\Import\ImportRunKind;
use App\Domain\Import\Models\ImportMapEntry;
use App\Domain\Import\Phases\ImportContext;
use App\Domain\Import\PluginData\RunScope;
use App\Domain\Import\Queries\ImportMap;
use App\Domain\Support\Security\JobActor;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Teme\Contracts\Content\WriteRefused;
use Tests\Fixtures\Plugins\PluginFixtures;

uses(RefreshDatabase::class);

require_once dirname(__DIR__).'/Plugins/Seo/Seokit.php';

// ImportScope::fillOwn(): a plugin's own values on an imported post, put on
// it as it stands, so 1,000 posts don't all gain unpublished changes (issue 1219).

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
    importFake();
    seokitEnabled();
    $this->admin = User::factory()->create()->assignRole('administrator');
    $this->source = importSource();
    $this->scope = new RunScope(new ImportContext('run', $this->source->id, ImportRunKind::Full, JobActor::person($this->admin->id), null, 0, []), app(ImportMap::class), 'seokit');
    $this->brought = function (int $sourceId, Content $content): void {
        ImportMapEntry::query()->create([
            'source_id' => $this->source->id, 'object_type' => 'post', 'object_id' => (string) $sourceId, 'teme_type' => 'content', 'teme_id' => $content->id,
            'status' => 'imported', 'outcome' => 'created', 'source_hash' => str_repeat('0', 64), 'facts' => [], 'imported_at' => now(),
        ]);
    };
    $this->published = function (): Content {
        $post = lifecycleDraft($this->admin, 'Ferry fares');
        app(PublishRevision::class)->execute(new PublishRevisionInput($post->id, (string) $post->working_revision_id, (string) $this->admin->id));

        return $post->refresh();
    };
    $this->own = fn (?string $revisionId): array => json_decode((string) DB::table('content_revisions')->where('id', $revisionId)->value('fields'), true)['plugin_seokit'] ?? [];
});

afterEach(fn () => PluginFixtures::forget());

it('fills the values in on a published post with no new revision, so it has no unpublished changes', function (): void {
    $post = ($this->published)();
    ($this->brought)(42, $post);
    $revisions = DB::table('content_revisions')->where('content_id', $post->id)->count();

    expect($this->scope->fillOwn(42, ['focus' => ' ferry fares ']))->toBeTrue();

    $post->refresh();

    expect(DB::table('content_revisions')->where('content_id', $post->id)->count())->toBe($revisions)
        ->and($post->working_revision_id)->toBe($post->published_revision_id)
        ->and($post->status)->toBe('published')
        ->and(($this->own)($post->published_revision_id))->toBe(['focus' => 'ferry fares'])
        // Asked again, as a catch-up does, there is nothing left to fill.
        ->and($this->scope->fillOwn(42, ['focus' => 'ferry fares']))->toBeFalse();
});

it('fills in both the draft and the published version, and leaves what a person typed since', function (): void {
    $post = ($this->published)();
    ($this->brought)(42, $post);
    $draft = app(SaveDraft::class)->execute(new SaveDraftInput(contentId: $post->id, title: 'Ferry fares, later', document: ['type' => 'doc', 'content' => []], fields: [], expectedRevisionId: (string) $post->working_revision_id, actorId: (string) $this->admin->id))->refresh();
    DB::table('content_revisions')->where('id', $draft->working_revision_id)->update(['fields' => json_encode(['plugin_seokit' => ['focus' => 'typed here']])]);

    expect($this->scope->fillOwn(42, ['focus' => 'from wordpress']))->toBeTrue();

    $post->refresh();

    expect(($this->own)($post->working_revision_id))->toBe(['focus' => 'typed here'])
        ->and(($this->own)($post->published_revision_id))->toBe(['focus' => 'from wordpress']);
});

it('refuses a post the import didn’t bring, a type the plugin keeps nothing on, and a value that doesn’t fit', function (): void {
    $post = ($this->published)();
    $page = Content::factory()->create(['type' => 'page']);
    ($this->brought)(42, $post);
    ($this->brought)(43, $page);

    expect(fn () => $this->scope->fillOwn(7, ['focus' => 'x']))->toThrow(WriteRefused::class, 'The import didn’t bring that post.')
        ->and(fn () => $this->scope->fillOwn(43, ['focus' => 'x']))->toThrow(WriteRefused::class, 'keeps no values of its own')
        ->and(fn () => $this->scope->fillOwn(42, ['focus' => str_repeat('x', 500)]))->toThrow(WriteRefused::class, 'doesn’t take that value')
        ->and(fn () => $this->scope->fillOwn(42, ['nothing' => 'x']))->toThrow(WriteRefused::class, 'has no field')
        ->and(($this->own)($post->refresh()->published_revision_id))->toBe([]);
});
