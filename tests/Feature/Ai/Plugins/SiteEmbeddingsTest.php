<?php

declare(strict_types=1);

use App\Domain\Ai\AiFailure;
use App\Domain\Ai\AiOutcome;
use App\Domain\Ai\AiSettings;
use App\Domain\Ai\AiVectors;
use App\Domain\Ai\Models\AiActivity;
use App\Domain\Ai\Plugins\PluginAiSection;
use App\Domain\Ai\Queries\AiSpend;
use App\Domain\Ai\UsageLimits;
use App\Domain\Plugins\Doors\PluginDoors;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Teme\Contracts\Ai\AiEmbed;
use Teme\Contracts\Ai\AiRefused;
use Teme\Contracts\Ai\SiteEmbeddings;
use Tests\Fixtures\Plugins\PluginFixtures;

require_once __DIR__.'/helpers.php';

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
    $this->admin = User::factory()->create()->assignRole('administrator');
    $this->fake = aiFake();

    // Scribe, with a third task that makes embeddings.
    scribeEnable(PluginFixtures::copy('scribe', ['contributes' => ['aiTasks' => [
        ['id' => 'article', 'label' => 'Write an article', 'needs' => ['text'], 'sends' => 'brief', 'maxOutputTokens' => 32000],
        ['id' => 'titles', 'label' => 'Suggest titles', 'needs' => ['text', 'structured-output'], 'sends' => 'draft', 'maxOutputTokens' => 2000],
        ['id' => 'similar', 'label' => 'Find similar articles', 'needs' => ['embeddings'], 'sends' => 'published', 'maxOutputTokens' => 1],
    ]]]));
    scribeChoose('article', 'fake:fake-text');
    scribeChoose('similar', 'fake:fake-embed', 'fake:fake-text');
    scribeRunAs($this->admin);

    $this->door = function (): SiteEmbeddings {
        $door = app(PluginDoors::class)->for('tests/scribe', 'scribe', ['ai', 'jobs'], [])[SiteEmbeddings::class] ?? null;

        return $door instanceof SiteEmbeddings ? $door : throw new RuntimeException('Scribe was given no SiteEmbeddings door.');
    };

    // What is recorded and spent now, so a refusal can be shown to add nothing.
    $this->counts = fn (): array => [AiActivity::query()->count(), (int) DB::table('ai_monthly_spend')->sum('requests'), (int) DB::table('ai_plugin_monthly_spend')->sum('requests')];
});

afterEach(fn () => PluginFixtures::forget());

it('turns a plugin’s texts into vectors through its task’s model, recorded under the plugin without the texts (issue 948)', function (): void {
    $this->fake->vectors(new AiVectors([[0.1, 0.2, 0.3], [0.3, 0.2, 0.1]], 40, 5));

    $made = ($this->door)()->embed(new AiEmbed('similar', ['Ferries to the islands', 'A secret harbour']), (string) $this->admin->id);
    $row = AiActivity::query()->sole();

    expect($made->vectors)->toBe([[0.1, 0.2, 0.3], [0.3, 0.2, 0.1]])
        ->and([$made->provider, $made->model, $made->dimensions, $made->inputTokens, $made->activityId])->toBe(['fake', 'fake-embed', 3, 40, $row->id])
        ->and($this->fake->embedded)->toBe([['Ferries to the islands', 'A secret harbour']])
        ->and($row->only(['plugin', 'task', 'user_id', 'outcome']))->toEqual(['plugin' => 'scribe', 'task' => 'similar', 'user_id' => $this->admin->id, 'outcome' => AiOutcome::Answered])
        ->and((string) json_encode(DB::table('ai_activity')->get()))->not->toContain('Ferries')
        ->and((int) DB::table('ai_plugin_monthly_spend')->where('plugin', 'scribe')->value('requests'))->toBe(1);
});

it('sends a plugin’s search query as a query, and its texts as documents unless it says otherwise (issue 948)', function (): void {
    $this->fake->vectors(new AiVectors([[0.1, 0.2, 0.3]], 4, 5), new AiVectors([[0.1, 0.2, 0.3]], 4, 5));

    ($this->door)()->embed(new AiEmbed('similar', ['ferries near me'], AiEmbed::QUERY), (string) $this->admin->id);
    ($this->door)()->embed(new AiEmbed('similar', ['An article about ferries']), (string) $this->admin->id);

    expect($this->fake->inputTypes)->toBe(['query', 'document']);
});

it('never asks the task’s fallback when its model fails, and throws core’s words (issue 948)', function (): void {
    $this->fake->vectors(AiFailure::unavailable());
    $this->fake->answer(aiText('Never sent.'));

    try {
        ($this->door)()->embed(new AiEmbed('similar', ['One']), (string) $this->admin->id);
        $this->fail('The door didn’t refuse.');
    } catch (AiRefused $refused) {
        expect([$refused->reason, $refused->getMessage()])->toBe(['unavailable', 'The AI service couldn’t be reached.']);
    }

    expect($this->fake->embedded)->toHaveCount(1)
        ->and($this->fake->requests)->toBe([])
        ->and(AiActivity::query()->sole()->only(['outcome', 'plugin']))->toEqual(['outcome' => AiOutcome::Failed, 'plugin' => 'scribe']);
});

it('refuses, sending and recording nothing, whatever stands in the way (issue 948)', function (Closure $arrange, string $reason, string $sentence): void {
    $task = 'similar';
    $person = $arrange->call($this) ?? (string) $this->admin->id;
    $task = $this->task ?? $task;
    $before = ($this->counts)();
    $this->fake->vectors(new AiVectors([[0.1, 0.2, 0.3]], 1, 1));

    try {
        ($this->door)()->embed(new AiEmbed($task, ['One']), $person);
        $this->fail('The door didn’t refuse.');
    } catch (AiRefused $refused) {
        expect([$refused->reason, $refused->getMessage()])->toBe([$reason, $sentence]);
    }

    expect($this->fake->embedded)->toBe([])
        ->and(($this->counts)())->toBe($before);
})->with([
    'no person' => [fn () => '', 'no-person', 'A plugin writes on behalf of a person, and none was named.'],
    'the operator’s job' => [function () {
        scribeRunAs(null);

        return null;
    }, 'no-person', 'A plugin writes only for the person who started this work.'],
    'a person who may not use AI' => [function () {
        $contributor = User::factory()->create()->assignRole('contributor');
        scribeRunAs($contributor);

        return (string) $contributor->id;
    }, 'no-permission', 'The person this work runs for may not use AI.'],
    'an undeclared task' => [function (): void {
        $this->task = 'poems';
    }, 'no-task', 'This plugin doesn’t declare the AI task poems.'],
    'a task that doesn’t need embeddings' => [function (): void {
        $this->task = 'article';
    }, 'no-embeddings', 'Write an article doesn’t need embeddings, so it can’t make them.'],
    'AI off' => [fn () => config(['teme.ai.enabled' => false]), 'ai-off', 'AI is switched off on this site.'],
    'the plugin switched off' => [fn () => cmSettings([PluginAiSection::onKey('scribe') => false], AiSettings::KEY), 'plugin-off', 'AI is switched off for this plugin in Settings › AI.'],
    'no model' => [fn () => scribeChoose('similar', ''), 'no-model', 'Find similar articles is off until an administrator chooses its model in Settings › AI.'],
    'a model whose dimensions aren’t known' => [function (): void {
        aiKey('openai_key', 'sk-test');
        cmSettings(['openai_other_model' => 'text-embedding-4', 'openai_other_abilities' => ['embeddings']], AiSettings::KEY);
        scribeChoose('similar', 'openai:text-embedding-4');
    }, 'model-lacks', 'The model chosen for Find similar articles can’t be used for it now. An administrator can choose another in Settings › AI.'],
    'the site’s budget reached' => [function (): void {
        cmSettings([UsageLimits::BUDGET => 1], AiSettings::KEY);
        DB::table('ai_monthly_spend')->insert(['month' => AiSpend::monthOf(now()), 'cost_microunits' => 1_000_000, 'requests' => 1, 'unpriced_requests' => 0]);
    }, 'site-budget', 'The site’s AI budget for this month is spent.'],
]);

it('refuses inside a database transaction, sending and recording nothing (issue 948)', function (): void {
    $this->fake->vectors(new AiVectors([[0.1, 0.2, 0.3]], 1, 1));

    try {
        DB::transaction(fn () => ($this->door)()->embed(new AiEmbed('similar', ['One']), (string) $this->admin->id));
        $this->fail('The door didn’t refuse.');
    } catch (AiRefused $refused) {
        expect([$refused->reason, $refused->getMessage()])->toBe(['in-transaction', 'A plugin asks AI only outside a database transaction.']);
    }

    expect($this->fake->embedded)->toBe([])
        ->and(($this->counts)())->toBe([0, 0, 0]);
});

it('offers no door to a plugin without ai, or one that declares no task (issue 948)', function (): void {
    $doors = app(PluginDoors::class);

    expect($doors->for('tests/scribe', 'scribe', ['jobs'], []))->not->toHaveKey(SiteEmbeddings::class)
        ->and($doors->for('tests/jobs', 'jobs', ['ai', 'jobs'], []))->not->toHaveKey(SiteEmbeddings::class)
        ->and($doors->for('tests/scribe', 'scribe', ['ai', 'jobs'], []))->toHaveKey(SiteEmbeddings::class);
});
