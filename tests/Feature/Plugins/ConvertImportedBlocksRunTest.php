<?php

declare(strict_types=1);

use App\Domain\Cards\Types\ImportedBlockCard;
use App\Domain\Contents\Models\Content;
use App\Domain\Contents\Models\ContentRevision;
use App\Domain\Contents\Operations\Input\PublishRevisionInput;
use App\Domain\Contents\Operations\Input\SaveDraftInput;
use App\Domain\Contents\Operations\PublishRevision;
use App\Domain\Contents\Operations\SaveDraft;
use App\Domain\Hooks\ListenerFaults;
use App\Domain\Jobs\Operations\CancelJob;
use App\Domain\Jobs\Operations\FinishJob;
use App\Domain\Jobs\Operations\Input\CancelJobInput;
use App\Domain\Jobs\Operations\ReportJobProgress;
use App\Domain\Plugins\ImportedBlocks\ImportedConverters;
use App\Domain\Plugins\ImportedBlocks\Jobs\ConvertImportedBlocksBatch;
use App\Domain\Plugins\ImportedBlocks\Models\ImportedBlockConversion;
use App\Domain\Plugins\ImportedBlocks\Queries\ImportedBlockConversionCards;
use App\Domain\Plugins\ImportedBlocks\Queries\ImportedBlockHolders;
use App\Domain\Plugins\LoadedPlugins;
use App\Domain\Plugins\Operations\ConvertImportedBlocks;
use App\Domain\Plugins\Operations\EnablePlugin;
use App\Domain\Plugins\Operations\Input\ConvertImportedBlocksInput;
use App\Domain\Plugins\Operations\Input\EnablePluginInput;
use App\Domain\Plugins\Operations\Input\ResumeImportedBlockConversionInput;
use App\Domain\Plugins\Operations\RecordImportedBlockConversionStep;
use App\Domain\Plugins\Operations\ResumeImportedBlockConversion;
use App\Domain\Plugins\PluginLoader;
use App\Domain\Plugins\PluginRegistry;
use App\Domain\Support\Security\Elevation;
use App\Domain\Support\Security\JobActor;
use App\Domain\Support\Security\OperatorElevation;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Validation\ValidationException;
use Tests\Fixtures\Convert\WordPressContent;
use Tests\Fixtures\Plugins\Adplacr\Adplacr;
use Tests\Fixtures\Plugins\PluginFixtures;

uses(RefreshDatabase::class);

/*
 * Converting the imported blocks of a whole site with the plugin that takes
 * them over (issue 970): at import time, and later in bulk as a run with its
 * own job.
 */

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
    app()->instance(Elevation::class, new OperatorElevation);
    $this->admin = User::factory()->create()->assignRole('administrator');
    $this->editor = User::factory()->create()->assignRole('editor');

    $this->enable = function (): void {
        PluginFixtures::use('adplacr');
        $manifest = app(PluginRegistry::class)->all()['tests/adplacr']->manifest;
        app(EnablePlugin::class)->execute(new EnablePluginInput('tests/adplacr', $manifest->version(), $manifest->capabilities(), $manifest->hosts(), [], null));
        app()->instance(LoadedPlugins::class, new LoadedPlugins);
        app()->forgetScopedInstances();
        app()->instance(Elevation::class, new OperatorElevation);
        app(PluginLoader::class)->load();
        Adplacr::$asked = 0;
    };
    /** An article holding one imported ad_inserter shortcode for each of the settings given. */
    $this->article = function (string $title, array ...$settings): Content {
        $content = lifecycleDraft($this->editor, $title);
        $nodes = array_map(fn (array $one): array => ImportedBlockCard::node('shortcode', 'ad_inserter', $one, '[ad_inserter]'), $settings);
        app(SaveDraft::class)->execute(new SaveDraftInput($content->id, $title, ['type' => 'doc', 'content' => $nodes], [], $content->working_revision_id, (string) $this->editor->id));

        return $content->refresh();
    };
    $this->run = fn (): string => app(ConvertImportedBlocks::class)->execute(new ConvertImportedBlocksInput('adplacr', 'shortcode', 'ad_inserter', (string) $this->admin->id));
    $this->revisions = fn (Content $content): int => ContentRevision::query()->where('content_id', $content->id)->count();
    $this->kinds = fn (Content $content): array => array_column((array) ContentRevision::query()->find($content->refresh()->working_revision_id)->document['content'], 'type');
    $this->faults = new class implements ListenerFaults
    {
        /** @var list<array{owner: string, id: string, hook: string, message: string}> */
        public array $faults = [];

        public function record(string $owner, string $id, string $hook, Throwable $failure): void
        {
            $this->faults[] = ['owner' => $owner, 'id' => $id, 'hook' => $hook, 'message' => $failure->getMessage()];
        }
    };
    app()->instance(ListenerFaults::class, $this->faults);
});

afterEach(fn () => PluginFixtures::forget());

it('counts the blocks the current revisions hold, for each name', function (): void {
    ($this->article)('One', ['block' => '1'], ['block' => '2']);
    ($this->article)('Two', ['block' => '3']);

    expect(ImportedBlockHolders::blocks('shortcode', 'ad_inserter'))->toBe(3)
        ->and(ImportedBlockHolders::counts())->toBe([['kind' => 'shortcode', 'name' => 'ad_inserter', 'count' => 3]])
        ->and(ImportedBlockHolders::ids('shortcode', 'ad_inserter', null, 10))->toHaveCount(2);
});

it('writes nothing when the person may not manage plugins, or the plugin is off', function (): void {
    ($this->enable)();
    $post = ($this->article)('One', ['block' => '1']);
    Queue::fake();
    $before = ($this->revisions)($post);

    expect(fn () => app(ConvertImportedBlocks::class)->execute(new ConvertImportedBlocksInput('adplacr', 'shortcode', 'ad_inserter', (string) $this->editor->id)))
        ->toThrow(AuthorizationException::class)
        ->and(fn () => app(ConvertImportedBlocks::class)->execute(new ConvertImportedBlocksInput('nothing', 'shortcode', 'ad_inserter', (string) $this->admin->id)))
        ->toThrow(ValidationException::class);

    expect(ImportedBlockConversion::query()->count())->toBe(0)
        ->and(DB::table('tracked_jobs')->count())->toBe(0)
        ->and(($this->revisions)($post))->toBe($before);
    Queue::assertNothingPushed();
});

it('runs from the command line as an administrator only, however their email is typed (issue 1631)', function (): void {
    ($this->enable)();
    ($this->article)('One', ['block' => '1']);
    $this->admin->forceFill(['email' => 'ada@example.com'])->save();
    Queue::fake();
    $as = fn (string $email) => $this->artisan('teme:import:convert-blocks', ['plugin' => 'adplacr', 'kind' => 'shortcode', 'name' => 'ad_inserter', '--as' => $email]);

    $as((string) $this->editor->email)->expectsOutputToContain('No administrator has the email '.$this->editor->email)->assertFailed();
    expect(ImportedBlockConversion::query()->count())->toBe(0);

    $as(' Ada@Example.com ')->assertSuccessful();
    expect(ImportedBlockConversion::query()->count())->toBe(1);
});

it('converts the blocks across articles with the plugin, keeping what was there in History', function (): void {
    ($this->enable)();
    $one = ($this->article)('One', ['block' => '1'], ['block' => '2']);
    $two = ($this->article)('Two', ['block' => '3']);
    $untouched = lifecycleDraft($this->editor, 'None');
    $before = ($this->revisions)($one);

    $run = ImportedBlockConversion::query()->findOrFail(($this->run)());

    expect($run->state)->toBe('finished')
        ->and([$run->total, $run->done, $run->failed])->toBe([3, 3, 0])
        ->and(($this->kinds)($one))->toBe(['plugin-card', 'plugin-card'])
        ->and(($this->kinds)($two))->toBe(['plugin-card'])
        ->and(($this->revisions)($one))->toBe($before + 1)
        ->and(ImportedBlockHolders::blocks('shortcode', 'ad_inserter'))->toBe(0)
        ->and(ContentRevision::query()->where('content_id', $one->id)->orderByDesc('created_at')->orderByDesc('id')->skip(1)->first()->document['content'][0]['type'])->toBe('imported-block');
});

it('keeps a published article published with the new revision', function (): void {
    ($this->enable)();
    $post = ($this->article)('Live', ['block' => '1']);
    app(PublishRevision::class)->execute(new PublishRevisionInput($post->id, $post->working_revision_id, (string) $this->admin->id));

    ($this->run)();
    $post->refresh();

    expect($post->status)->toBe('published')
        ->and($post->published_revision_id)->toBe($post->working_revision_id)
        ->and(ContentRevision::query()->find($post->published_revision_id)->document['content'][0]['type'])->toBe('plugin-card');
});

it('leaves a published article wholly as it was when publishing the conversion fails (issue 1596)', function (): void {
    ($this->enable)();
    $post = ($this->article)('Live', ['block' => '1']);
    app(PublishRevision::class)->execute(new PublishRevisionInput($post->id, $post->working_revision_id, (string) $this->admin->id));
    $before = ($this->revisions)($post);
    app()->bind(PublishRevision::class, fn () => throw new RuntimeException('The database went away.'));

    $run = ImportedBlockConversion::query()->findOrFail(($this->run)());
    $post->refresh();

    expect([$run->done, $run->failed])->toBe([1, 1])
        ->and(($this->revisions)($post))->toBe($before)
        ->and($post->published_revision_id)->toBe($post->working_revision_id)
        ->and(($this->kinds)($post))->toBe(['imported-block']);
});

it('leaves a block the plugin refuses as it was, and counts it as failed', function (): void {
    ($this->enable)();
    $post = ($this->article)('Odd', ['skip' => '1'], ['boom' => '1']);
    $before = ($this->revisions)($post);

    $run = ImportedBlockConversion::query()->findOrFail(($this->run)());

    expect($run->state)->toBe('finished')
        ->and([$run->done, $run->failed])->toBe([2, 2])
        ->and(($this->revisions)($post))->toBe($before)
        ->and(($this->kinds)($post))->toBe(['imported-block', 'imported-block']);
});

it('stops on request, and carries on from where it stopped', function (): void {
    ($this->enable)();
    $posts = [($this->article)('A', ['block' => '1']), ($this->article)('B', ['block' => '2'])];

    Queue::fake();
    $runId = ($this->run)();
    $run = ImportedBlockConversion::query()->findOrFail($runId);
    app(CancelJob::class)->execute(new CancelJobInput((string) $run->tracked_job_id, (string) $this->admin->id));
    Queue::assertPushed(ConvertImportedBlocksBatch::class);

    (new ConvertImportedBlocksBatch($runId, JobActor::person((string) $this->admin->id)))
        ->handle(app(RecordImportedBlockConversionStep::class), app(ReportJobProgress::class), app(FinishJob::class), app(ImportedConverters::class));

    expect($run->refresh()->state)->toBe('stopped')
        ->and(($this->kinds)($posts[0]))->toBe(['imported-block']);

    Queue::fake([]);
    app()->forgetInstance(Queue::class);
    app(ResumeImportedBlockConversion::class)->execute(new ResumeImportedBlockConversionInput($runId, (string) $this->admin->id));
    Queue::assertPushed(ConvertImportedBlocksBatch::class);
});

it('writes nothing to Resume when the person may not manage plugins', function (): void {
    ($this->enable)();
    ($this->article)('A', ['block' => '1']);
    Queue::fake();
    $runId = ($this->run)();

    expect(fn () => app(ResumeImportedBlockConversion::class)->execute(new ResumeImportedBlockConversionInput($runId, (string) $this->editor->id)))
        ->toThrow(AuthorizationException::class);
});

it('turns a block into the plugin’s card as it is imported, and says so', function (): void {
    ($this->enable)();

    $conversion = WordPressContent::convert([wpBlock('acme/ad', "\n", ['block' => '7'])]);
    $types = array_column($conversion->document['content'], 'type');

    expect($types)->toBe(['plugin-card'])
        ->and($conversion->document['content'][0]['attrs']['card'])->toBe('adplacr:slot')
        ->and($conversion->document['content'][0]['attrs']['values'])->toBe(['ad' => 'slot-7', 'label' => 'Sponsored'])
        ->and(array_column(WordPressContent::said($conversion), 0))->toBe(['imported-block.converted']);
});

it('keeps the placeholder at import when the plugin refuses, and says so', function (): void {
    ($this->enable)();

    $conversion = WordPressContent::convert([wpBlock('acme/ad', "\n", ['skip' => '1']), wpBlock('acme/ad', "\n", ['boom' => '1'])]);

    expect(array_column($conversion->document['content'], 'type'))->toBe(['imported-block', 'imported-block'])
        ->and(array_column(WordPressContent::said($conversion), 0))->toBe(['imported-block.not-converted']);
});

it('keeps the placeholder at import while the plugin is off', function (): void {
    $conversion = WordPressContent::convert([wpBlock('acme/ad', "\n", ['block' => '7'])]);

    expect(array_column($conversion->document['content'], 'type'))->toBe(['imported-block'])
        ->and(array_column(WordPressContent::said($conversion), 0))->toBe(['imported-block.kept']);
});

it('shows the waiting blocks on the plugin screen with how a run goes, and starts, stops and resumes it', function (): void {
    ($this->enable)();
    ($this->article)('One', ['block' => '1'], ['block' => '2']);
    Queue::fake();

    $this->actingAs($this->admin)->get(route('plugins.index'))->assertInertia(fn ($page) => $page
        ->where('importedBlocks.0.name', 'ad_inserter')
        ->where('importedBlocks.0.count', 2)
        ->where('importedBlocks.0.pluginLabel', 'AdPlacr')
        ->where('importedBlocks.0.run', null)
        ->where('importedBlocks.0.canChange', true));

    $this->actingAs($this->admin)->withSession(scConfirmed())
        ->post(route('plugins.imported-blocks.convert', ['code' => 'adplacr']), ['kind' => 'shortcode', 'name' => 'ad_inserter'])
        ->assertRedirect();

    $run = ImportedBlockConversion::query()->firstOrFail();

    $this->actingAs($this->admin)->get(route('plugins.index'))->assertInertia(fn ($page) => $page
        ->where('importedBlocks.0.run.state', 'running')
        ->where('importedBlocks.0.run.total', 2));

    $this->actingAs($this->admin)->post(route('plugins.imported-blocks.stop', ['code' => 'adplacr']), ['kind' => 'shortcode', 'name' => 'ad_inserter'])->assertRedirect();

    $this->actingAs($this->admin)->get(route('plugins.index'))->assertInertia(fn ($page) => $page->where('importedBlocks.0.run.state', 'stopped'));

    $this->actingAs($this->admin)->post(route('plugins.imported-blocks.resume', ['code' => 'adplacr']), ['kind' => 'shortcode', 'name' => 'ad_inserter'])->assertRedirect();
    expect($run->refresh()->state)->toBe('running');
});

it('keeps the plugin screen’s conversion routes from anyone who may not manage plugins', function (): void {
    ($this->enable)();
    ($this->article)('One', ['block' => '1']);

    $this->actingAs($this->editor)->withSession(scConfirmed())
        ->post(route('plugins.imported-blocks.convert', ['code' => 'adplacr']), ['kind' => 'shortcode', 'name' => 'ad_inserter'])
        ->assertForbidden();

    expect(ImportedBlockConversion::query()->count())->toBe(0);
});

it('ends its job when the plugin is turned off, so Carry on works once it is back (issue 1593)', function (): void {
    ($this->enable)();
    ($this->article)('A', ['block' => '1']);
    Queue::fake();
    $runId = ($this->run)();
    // The plugin is off: a process that starts now loads nothing of it.
    DB::table('plugins')->update(['state' => 'disabled']);
    app()->instance(LoadedPlugins::class, new LoadedPlugins);
    app()->forgetScopedInstances();
    app()->instance(Elevation::class, new OperatorElevation);

    (new ConvertImportedBlocksBatch($runId, JobActor::person((string) $this->admin->id)))
        ->handle(app(RecordImportedBlockConversionStep::class), app(ReportJobProgress::class), app(FinishJob::class), app(ImportedConverters::class));

    $run = ImportedBlockConversion::query()->findOrFail($runId);
    expect($run->state)->toBe('stopped')
        ->and(DB::table('tracked_jobs')->where('id', $run->tracked_job_id)->value('state'))->toBe('failed');

    app(ResumeImportedBlockConversion::class)->execute(new ResumeImportedBlockConversionInput($runId, (string) $this->admin->id));
    expect($run->refresh()->state)->toBe('running');
});

it('counts blocks, and calls them blocks, when a run gives up (issue 1597)', function (): void {
    ($this->enable)();
    ($this->article)('A', ['block' => '1'], ['block' => '2']);
    Queue::fake();
    $runId = ($this->run)();

    (new ConvertImportedBlocksBatch($runId, JobActor::person((string) $this->admin->id)))->failed(new RuntimeException('No room.'));

    expect(DB::table('tracked_jobs')->where('id', ImportedBlockConversion::query()->findOrFail($runId)->tracked_job_id)->value('message'))->toBe('Stopped after 0 of 2 blocks: No room.');
});

it('reads the articles only for a row that needs its count (issue 1495)', function (): void {
    ($this->article)('A', ['block' => '1'], ['block' => '2']);
    $reads = function (): array {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $rows = app(ImportedBlockConversionCards::class)->for($this->admin);
        DB::disableQueryLog();

        return [array_column($rows, 'count'), count(array_filter(DB::getQueryLog(), fn (array $query): bool => str_contains($query['query'], 'jsonb_path_query')))];
    };

    // No plugin takes blocks over.
    expect($reads())->toBe([[], 0]);

    // One does, and nothing runs yet.
    ($this->enable)();
    expect($reads())->toBe([[2], 1]);

    // Its run is going, and the screen asks every few seconds: the plugin's other block is counted once.
    Queue::fake();
    ($this->run)();
    expect($reads())->toBe([[2], 1])
        ->and($reads())->toBe([[2], 0]);
});
