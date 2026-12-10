<?php

declare(strict_types=1);

use App\Domain\Ai\Agent\RunTools;
use App\Domain\Ai\Agent\ToolOutcome;
use App\Domain\Ai\AiFailure;
use App\Domain\Ai\AiFailureType;
use App\Domain\Ai\AiOutcome;
use App\Domain\Ai\AiSettings;
use App\Domain\Ai\AiUsage;
use App\Domain\Ai\ModelChoices;
use App\Domain\Ai\Models\AiActivity;
use App\Domain\Ai\Plugins\PluginAiSection;
use App\Domain\Ai\Plugins\PluginAiStanding;
use App\Domain\Ai\Plugins\PluginAiTasks;
use App\Domain\Ai\Plugins\PluginSiteAiRuns;
use App\Domain\Ai\Queries\AiRunSteps;
use App\Domain\Contents\Models\ContentRevision;
use App\Domain\Plugins\Doors\PluginDoors;
use App\Domain\Plugins\PluginWords;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;
use Teme\Contracts\Ai\AiAsk;
use Teme\Contracts\Ai\AiRefused;
use Teme\Contracts\Ai\AiRun;
use Teme\Contracts\Ai\AiTurn;
use Teme\Contracts\Ai\SiteAiRuns;
use Tests\Fixtures\Ai\EchoTool;
use Tests\Fixtures\Ai\RunScript;
use Tests\Fixtures\Plugins\PluginFixtures;

require_once __DIR__.'/../Plugins/helpers.php';

// A plugin's run with tools through SiteAiRuns (issue 976): the rounds, the budgets, the record.

uses(RefreshDatabase::class);

/**
 * Scribe's tasks with one that needs tools.
 *
 * @return list<array<string, mixed>>
 */
function toolTasks(): array
{
    return [
        ['id' => 'article', 'label' => 'Write an article', 'needs' => ['text'], 'sends' => 'brief', 'maxOutputTokens' => 32000],
        ['id' => 'assist', 'label' => 'Assist', 'needs' => ['text', 'tools'], 'sends' => 'draft', 'maxOutputTokens' => 8000],
    ];
}

/**
 * The SiteAiRuns door scribe is given, for a queued job or not.
 */
function scribeRuns(bool $long = true): SiteAiRuns
{
    $door = app(PluginDoors::class)->for('tests/scribe', 'scribe', ['ai', 'jobs'], [], long: $long)[SiteAiRuns::class] ?? null;

    return $door instanceof SiteAiRuns ? $door : throw new RuntimeException('Scribe was given no SiteAiRuns door.');
}

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
    $this->admin = User::factory()->create()->assignRole('administrator');
    $this->fake = aiFake();
    $this->echo = new EchoTool;
    app()->instance('test.ai.tool.echo', $this->echo);
    app()->tag(['test.ai.tool.echo'], RunTools::TAG);
    scribeEnable(PluginFixtures::copy('scribe', ['contributes' => ['aiTasks' => toolTasks()]]));
    // Core's own tools have their own tests; here only the fixture's are on.
    cmSettings(['runs_model' => 'fake:fake-tools', 'runs_fallback' => '', 'tool_content_search' => false, 'tool_content_read' => false, 'tool_terms_list' => false, 'tool_content_propose_draft' => false, 'tool_content_propose_change' => false], AiSettings::KEY);
    scribeChoose('article', 'fake:fake-text');
    scribeRunAs($this->admin);

    $this->run = fn (array $changes = []): AiRun => new AiRun(...array_replace(['task' => 'assist', 'instructions' => 'Help the person with their site.', 'question' => 'What is new?'], $changes));
    $this->searching = fn (): RunScript => new RunScript([
        ['calls' => [['test.echo', ['text' => 'hello']]]],
        ['text' => 'Nothing is new.'],
    ]);
});

afterEach(fn () => PluginFixtures::forget());

it('runs the tools for the model in rounds and returns its final text', function (): void {
    $this->fake->run(($this->searching)());

    $answer = scribeRuns()->run(($this->run)(), (string) $this->admin->id);
    $row = AiActivity::query()->sole();

    expect($answer->text)->toBe('Nothing is new.')
        ->and($answer->stop)->toBe('finished')
        ->and($answer->rounds)->toBe(2)
        ->and($answer->runId)->toBe($row->id)
        ->and($answer->proposals)->toBe([])
        ->and($row->only(['outcome', 'plugin', 'task', 'rounds', 'stop']))->toEqual(['outcome' => AiOutcome::Answered, 'plugin' => 'scribe', 'task' => 'assist', 'rounds' => 2, 'stop' => 'finished'])
        // 100 + 100 in, 20 + 20 out, summed over the rounds.
        ->and([$row->input_tokens, $row->output_tokens])->toBe([200, 40])
        ->and(count($this->echo->ran))->toBe(1)
        ->and($this->echo->ran[0]->actingPersonId)->toBe((string) $this->admin->id)
        ->and($this->echo->ran[0]->plugin)->toBe('scribe')
        ->and($this->echo->ran[0]->runId)->toBe($row->id)
        ->and($this->echo->ran[0]->round)->toBe(1);
});

it('records each call as figures and never what it was given or answered', function (): void {
    $this->fake->run(new RunScript([
        ['calls' => [['test.echo', ['text' => 'a secret query']], ['test.echo', ['text' => 'refuse']]]],
        ['text' => 'Done.'],
    ]));

    $answer = scribeRuns()->run(($this->run)(['question' => 'A private question']), (string) $this->admin->id);
    $calls = DB::table('ai_tool_calls')->orderBy('position')->get();

    expect($calls->map(fn ($call): array => [$call->position, $call->round, $call->tool, $call->outcome, $call->refusal, $call->count])->all())->toBe([
        [1, 1, 'test.echo', 'answered', null, 1],
        [2, 1, 'test.echo', 'refused', 'not-allowed', null],
    ]);

    $stored = json_encode([DB::table('ai_activity')->get()->all(), $calls->all()], JSON_THROW_ON_ERROR);

    expect($stored)->not->toContain('secret')->not->toContain('private question')->not->toContain('echo:')->not->toContain('may not');
    expect($answer->rounds)->toBe(2);
});

it('stops at the most rounds the site allows, recording limit', function (): void {
    cmSettings(['max_rounds' => 2], AiSettings::KEY);
    $this->fake->run(new RunScript([
        ['calls' => [['test.echo', ['text' => 'one']]]],
        ['calls' => [['test.echo', ['text' => 'two']]]],
        ['text' => 'Never reached.'],
    ]));

    $answer = scribeRuns()->run(($this->run)(['maxRounds' => 20]), (string) $this->admin->id);

    expect($answer->stop)->toBe('limit')
        ->and($answer->rounds)->toBe(2)
        ->and(count($this->echo->ran))->toBe(1)
        ->and(AiActivity::query()->sole()->only(['rounds', 'stop']))->toBe(['rounds' => 2, 'stop' => 'limit']);
});

it('stops at the deadline, recording time and not the round limit', function (): void {
    app()->instance('test.ai.tool.echo', new EchoTool(answer: function (): ToolOutcome {
        // The run's time runs out while its first tool call is made.
        Carbon::setTestNow(now()->addSeconds(PluginSiteAiRuns::DEADLINE_SECONDS + 1));

        return ToolOutcome::answered('echo: one', count: 1);
    }));
    $this->fake->run(new RunScript([
        ['calls' => [['test.echo', ['text' => 'one']]]],
        ['text' => 'Never reached.'],
    ]));

    $answer = scribeRuns()->run(($this->run)(), (string) $this->admin->id);
    Carbon::setTestNow();

    expect($answer->stop)->toBe('time')
        ->and($answer->rounds)->toBe(1)
        ->and(AiActivity::query()->sole()->only(['rounds', 'stop']))->toBe(['rounds' => 1, 'stop' => 'time']);
});

it('lets the run ask for fewer rounds than the site allows', function (): void {
    $this->fake->run(new RunScript([
        ['calls' => [['test.echo', ['text' => 'one']]]],
        ['text' => 'Never reached.'],
    ]));

    $answer = scribeRuns()->run(($this->run)(['maxRounds' => 1]), (string) $this->admin->id);

    expect($answer->stop)->toBe('limit')->and($answer->rounds)->toBe(1)->and($this->echo->ran)->toBe([]);
});

it('records the most rounds the run was held to, and shows it after the site setting changes', function (): void {
    cmSettings(['max_rounds' => 6], AiSettings::KEY);
    $this->fake->run(new RunScript([
        ['calls' => [['test.echo', ['text' => 'one']]]],
        ['text' => 'Never reached.'],
    ]));

    scribeRuns()->run(($this->run)(['maxRounds' => 1]), (string) $this->admin->id);
    cmSettings(['max_rounds' => 12], AiSettings::KEY);

    $row = AiActivity::query()->sole();
    $shown = app(AiRunSteps::class)->of([DB::table('ai_activity')->where('id', $row->id)->first()], false);

    expect($row->max_rounds)->toBe(1)
        ->and($shown[$row->id]['max'])->toBe(1);
});

it('ends the run with budget when the site’s budget is reached after a round, keeping what was done', function (): void {
    // $1 a million input tokens and $2 a million output: this round costs 1,000,000 + 40,000 micro-dollars.
    cmSettings(['monthly_budget' => 1], AiSettings::KEY);
    $this->fake->run(new RunScript([
        ['calls' => [['test.echo', ['text' => 'one']]], 'usage' => new AiUsage(1_000_000, 20_000)],
        ['text' => 'Never reached.'],
    ]));

    $answer = scribeRuns()->run(($this->run)(), (string) $this->admin->id);

    expect($answer->stop)->toBe('budget')
        ->and($answer->rounds)->toBe(1)
        ->and(count($this->echo->ran))->toBe(1)
        ->and(DB::table('ai_tool_calls')->count())->toBe(1)
        ->and(AiActivity::query()->sole()->stop)->toBe('budget');
});

it('ends the run with budget when the plugin’s own budget is reached', function (): void {
    cmSettings([PluginAiSection::budgetKey('scribe') => 1], AiSettings::KEY);
    $this->fake->run(new RunScript([
        ['calls' => [['test.echo', ['text' => 'one']]], 'usage' => new AiUsage(1_000_000, 20_000)],
        ['text' => 'Never reached.'],
    ]));

    expect(scribeRuns()->run(($this->run)(), (string) $this->admin->id)->stop)->toBe('budget');
});

it('counts each round as one request toward the plugin’s hourly limit', function (): void {
    cmSettings([PluginAiSection::hourlyKey('scribe') => 2], AiSettings::KEY);
    $this->fake->run(new RunScript([
        ['calls' => [['test.echo', ['text' => 'one']]]],
        ['calls' => [['test.echo', ['text' => 'two']]]],
        ['text' => 'Never reached.'],
    ]));

    $answer = scribeRuns()->run(($this->run)(), (string) $this->admin->id);

    // Two rounds are taken, and the third would be the third request in the hour.
    expect($answer->stop)->toBe('budget')
        ->and($answer->rounds)->toBe(2)
        ->and(app(PluginAiStanding::class)->lastHour('scribe'))->toBe(2);
});

it('counts a request that is not a run as one', function (): void {
    $this->fake->answer(aiText('One.'));
    scribeDoor(long: true)->ask(new AiAsk('article', 'Write.', [], maxOutputTokens: 100), (string) $this->admin->id);

    expect(app(PluginAiStanding::class)->lastHour('scribe'))->toBe(1);
});

it('refuses a task that does not need tools, and refuses a task that does when it is asked', function (): void {
    expect(fn () => scribeRuns()->run(($this->run)(['task' => 'article']), (string) $this->admin->id))
        ->toThrow(AiRefused::class, 'doesn’t need tools');

    try {
        scribeDoor(long: true)->ask(new AiAsk('assist', 'Write.', [], maxOutputTokens: 100), (string) $this->admin->id);
        $this->fail('The door didn’t refuse.');
    } catch (AiRefused $refused) {
        expect($refused->reason)->toBe('needs-tools');
    }

    expect($this->fake->requests)->toBe([])->and(AiActivity::query()->count())->toBe(0);
});

it('refuses, sending and recording nothing, when it can’t run', function (Closure $arrange, string $reason): void {
    $door = $arrange->call($this);
    $this->fake->run(($this->searching)());

    try {
        $door->run(($this->run)(), (string) $this->admin->id);
        $this->fail('The door didn’t refuse.');
    } catch (AiRefused $refused) {
        expect($refused->reason)->toBe($reason);
    }

    expect($this->fake->requests)->toBe([])->and(AiActivity::query()->count())->toBe(0)->and(DB::table('ai_tool_calls')->count())->toBe(0);
})->with([
    'in a request' => [fn (): SiteAiRuns => scribeRuns(long: false), 'not-queued'],
    'without the right to use AI' => [function (): SiteAiRuns {
        $this->admin->syncRoles([]);
        $this->admin->syncPermissions([]);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return scribeRuns();
    }, 'no-permission'],
    'with no model chosen for runs' => [function (): SiteAiRuns {
        cmSettings(['runs_model' => ''], AiSettings::KEY);

        return scribeRuns();
    }, 'no-tools-model'],
    'with every tool switched off' => [function (): SiteAiRuns {
        cmSettings(['tool_test_echo' => false], AiSettings::KEY);

        return scribeRuns();
    }, 'tools-off'],
    'with an AI budget spent' => [function (): SiteAiRuns {
        cmSettings(['monthly_budget' => 1], AiSettings::KEY);
        DB::table('ai_monthly_spend')->insert(['month' => now()->startOfMonth()->toDateString(), 'cost_microunits' => 2_000_000, 'requests' => 1, 'unpriced_requests' => 0]);

        return scribeRuns();
    }, 'site-budget'],
]);

it('refuses inside a database transaction, sending and recording nothing', function (): void {
    $this->fake->run(($this->searching)());

    try {
        DB::transaction(fn () => scribeRuns()->run(($this->run)(), (string) $this->admin->id));
        $this->fail('The door didn’t refuse.');
    } catch (AiRefused $refused) {
        expect($refused->reason)->toBe('in-transaction');
    }

    expect($this->fake->requests)->toBe([])->and(AiActivity::query()->count())->toBe(0);
});

it('refuses a model for runs that can’t use tools', function (): void {
    expect(fn () => cmSettings(['runs_model' => 'fake:fake-text'], AiSettings::KEY))->not->toThrow(Throwable::class);

    $problems = app(ModelChoices::class)->problems(['runs_model' => 'fake:fake-text', 'runs_fallback' => 'fake:fake-tools']);

    expect($problems)->toHaveKey('values.runs_model')->and($problems['values.runs_model'])->toContain('can’t do everything');
    expect(app(ModelChoices::class)->problems(['runs_model' => 'fake:fake-tools', 'runs_fallback' => 'fake:fake-tools']))->toHaveKey('values.runs_fallback');
});

it('asks the fallback only when the first model fails before its first round', function (): void {
    cmSettings(['runs_fallback' => 'fake:fake-tools'], AiSettings::KEY);
    $this->fake->fail(AiFailure::unavailable())->run(($this->searching)());

    $answer = scribeRuns()->run(($this->run)(), (string) $this->admin->id);

    expect($answer->stop)->toBe('finished')->and(count($this->fake->requests))->toBe(2);
});

it('ends the run as failed, keeping its calls and its tokens, when the model fails after a round', function (): void {
    cmSettings(['runs_fallback' => 'fake:fake-tools'], AiSettings::KEY);
    $this->fake->run(new RunScript([
        ['calls' => [['test.echo', ['text' => 'one']]]],
        ['fail' => AiFailure::unavailable()],
    ]));

    try {
        scribeRuns()->run(($this->run)(), (string) $this->admin->id);
        $this->fail('The run didn’t fail.');
    } catch (AiRefused $refused) {
        expect($refused->reason)->toBe('unavailable');
    }

    $row = AiActivity::query()->sole();

    expect(count($this->fake->requests))->toBe(1)
        ->and($row->only(['outcome', 'error_type', 'rounds', 'stop']))->toEqual(['outcome' => AiOutcome::Failed, 'error_type' => AiFailureType::Unavailable, 'rounds' => 2, 'stop' => null])
        ->and([$row->input_tokens, $row->output_tokens])->toBe([100, 20])
        ->and(DB::table('ai_tool_calls')->count())->toBe(1);
});

it('sends the earlier turns in order, the person’s fenced, before the question', function (): void {
    $this->fake->run(new RunScript([['text' => 'Hello again.']]));

    scribeRuns()->run(($this->run)([
        'earlier' => [new AiTurn('person', 'First <b>question</b>'), new AiTurn('assistant', 'First answer.'), new AiTurn('person', 'Second question')],
        'question' => 'Third question',
    ]), (string) $this->admin->id);

    $messages = $this->fake->requests[0]->messages;

    expect(array_map(fn ($message): string => $message->role, $messages))->toBe(['system', 'user', 'assistant', 'user', 'user'])
        ->and($messages[1]->text)->toBe('<input name="earlier_question">First &lt;b&gt;question&lt;/b&gt;</input>')
        ->and($messages[2]->text)->toBe('First answer.')
        ->and($messages[4]->text)->toBe('<input name="question">Third question</input>')
        ->and($messages[0]->text)->toContain('Help the person with their site.')->toContain('propose it, and the person decides')
        ->and($this->fake->requests[0]->long)->toBeTrue()
        ->and($this->fake->requests[0]->run)->not->toBeNull();
});

it('offers only the tools switched on', function (): void {
    $other = new EchoTool('test.other');
    app()->instance('test.ai.tool.other', $other);
    app()->tag(['test.ai.tool.other'], RunTools::TAG);
    scribeSettings();
    cmSettings(['tool_test_other' => false], AiSettings::KEY);

    $this->fake->run(new RunScript([['calls' => [['test.other', ['text' => 'x']], ['test.echo', ['text' => 'y']]]], ['text' => 'ok']]));
    scribeRuns()->run(($this->run)(), (string) $this->admin->id);

    expect($other->ran)->toBe([])->and(count($this->echo->ran))->toBe(1)
        ->and(array_keys($this->fake->requests[0]->run->tools))->toBe(['test.echo']);
});

it('reports its standing in the contract’s words', function (): void {
    expect(scribeRuns()->standing('assist')->reason)->toBe('ready')
        ->and(scribeRuns()->standing('article')->reason)->toBe('no-tools')
        ->and(scribeRuns()->standing('nothing')->reason)->toBe('no-task');

    cmSettings(['runs_model' => ''], AiSettings::KEY);

    expect(scribeRuns()->standing('assist')->reason)->toBe('no-tools-model');

    cmSettings(['runs_model' => 'fake:fake-tools', 'tool_test_echo' => false], AiSettings::KEY);

    expect(scribeRuns()->standing('assist')->reason)->toBe('tools-off');
});

it('lets a task declare tools only with text', function (): void {
    expect(PluginAiTasks::errors([['id' => 'assist', 'label' => 'A', 'needs' => ['tools'], 'sends' => 'draft', 'maxOutputTokens' => 100]]))->not->toBe([])
        ->and(PluginAiTasks::errors([['id' => 'assist', 'label' => 'A', 'needs' => ['text', 'tools', 'web-search'], 'sends' => 'draft', 'maxOutputTokens' => 100]]))->not->toBe([])
        ->and(PluginAiTasks::errors([['id' => 'assist', 'label' => 'A', 'needs' => ['text', 'tools'], 'sends' => 'draft', 'maxOutputTokens' => 100]]))->toBe([]);
});

it('words the consent for a task that needs tools', function (): void {
    $task = app(PluginAiTasks::class)->declared('scribe', 'assist');

    expect(PluginWords::aiTask($task, 'Scribe'))->toBe('Let AI look through your site’s posts, pages and categories for the person using Scribe, and propose changes that person must approve.');
});

it('offers no SiteAiRuns door to a plugin with no task that needs tools', function (): void {
    $door = app(PluginDoors::class)->for('tests/scribe', 'scribe', ['ai', 'jobs'], [], long: true);
    expect($door)->toHaveKey(SiteAiRuns::class);

    PluginFixtures::forget();
    scribeEnable('scribe');

    expect(app(PluginDoors::class)->for('tests/scribe', 'scribe', ['ai', 'jobs'], [], long: true))->not->toHaveKey(SiteAiRuns::class);
});

it('stores what the run proposed with its record, naming each proposal in the answer, and refuses what the person may not do', function (): void {
    cmSettings(['tool_content_propose_change' => true, 'tool_content_propose_draft' => true], AiSettings::KEY);
    $author = User::factory()->create()->assignRole('author');
    $mine = aiDraft($author, 'Mine.');
    $theirs = aiDraft($this->admin, 'Theirs.');
    scribeRunAs($author);

    $this->fake->run(new RunScript([
        ['calls' => [
            ['content.propose_change', ['id' => $mine->id, 'title' => 'Better title']],
            ['content.propose_change', ['id' => $theirs->id, 'title' => 'Not allowed']],
            ['content.propose_draft', ['type' => 'post', 'title' => 'An idea', 'body' => 'Some words.']],
        ]],
        ['text' => 'I proposed two things.'],
    ]));

    $answer = scribeRuns()->run(($this->run)(), (string) $author->id);
    $proposals = DB::table('ai_proposals')->orderBy('created_at')->orderBy('kind')->get();
    $calls = DB::table('ai_tool_calls')->orderBy('position')->get();

    expect($answer->proposals)->toHaveCount(2)
        ->and($proposals->pluck('id')->sort()->values()->all())->toBe(collect($answer->proposals)->sort()->values()->all())
        ->and($proposals->pluck('user_id')->unique()->all())->toBe([$author->id])
        ->and($proposals->pluck('state')->unique()->all())->toBe(['waiting'])
        ->and($calls->map(fn ($call): array => [$call->tool, $call->outcome, $call->refusal])->all())->toBe([
            ['content.propose_change', 'proposed', null],
            ['content.propose_change', 'refused', 'not-allowed'],
            ['content.propose_draft', 'proposed', null],
        ])
        ->and($calls->whereNotNull('proposal_id')->pluck('proposal_id')->sort()->values()->all())->toBe(collect($answer->proposals)->sort()->values()->all())
        // Nothing reached the site until the person uses a proposal.
        ->and(ContentRevision::query()->where('content_id', $mine->id)->count())->toBe(2);
});

it('keeps what a run proposed when the model fails after a round', function (): void {
    cmSettings(['tool_content_propose_draft' => true], AiSettings::KEY);

    $this->fake->run(new RunScript([
        ['calls' => [['content.propose_draft', ['type' => 'post', 'title' => 'Kept', 'body' => 'Words.']]]],
        ['fail' => AiFailure::unavailable()],
    ]));

    try {
        scribeRuns()->run(($this->run)(), (string) $this->admin->id);
        $this->fail('The run didn’t fail.');
    } catch (AiRefused) {
        // The run failed, its proposal stayed.
    }

    expect(AiActivity::query()->sole()->outcome)->toBe(AiOutcome::Failed)
        ->and(DB::table('ai_proposals')->where('state', 'waiting')->count())->toBe(1);
});
