<?php

declare(strict_types=1);

use App\Domain\Ai\AiFailure;
use App\Domain\Ai\AiFailureType;
use App\Domain\Ai\AiOutcome;
use App\Domain\Ai\AiResult;
use App\Domain\Ai\AiSettings;
use App\Domain\Ai\AiUsage;
use App\Domain\Ai\Models\AiActivity;
use App\Domain\Ai\Plugins\PluginAiSection;
use App\Domain\Ai\Plugins\PluginAiTasks;
use App\Domain\Ai\Queries\AiSpend;
use App\Domain\Plugins\Manifest;
use App\Domain\Plugins\PluginRegistry;
use App\Domain\Plugins\PluginWords;
use App\Domain\Settings\SettingsRegistry;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Teme\Contracts\Ai\AiAsk;
use Teme\Contracts\Ai\AiRefused;
use Teme\Contracts\Ai\AiSource;
use Tests\Fixtures\Plugins\PluginFixtures;

require_once __DIR__.'/helpers.php';

// Web search through the site's AI (issue 862): a task that needs web-search, asked inside a long job.

uses(RefreshDatabase::class);

/**
 * Scribe's tasks with a third that searches the web, at most 3 times a request.
 *
 * @return list<array<string, mixed>>
 */
function searchingTasks(): array
{
    return [
        ['id' => 'article', 'label' => 'Write an article', 'needs' => ['text'], 'sends' => 'brief', 'maxOutputTokens' => 32000],
        ['id' => 'titles', 'label' => 'Suggest titles', 'needs' => ['text', 'structured-output'], 'sends' => 'draft', 'maxOutputTokens' => 2000],
        ['id' => 'research', 'label' => 'Research a topic', 'needs' => ['text', 'web-search'], 'sends' => 'draft', 'maxOutputTokens' => 8000, 'maxSearches' => 3],
    ];
}

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
    $this->admin = User::factory()->create()->assignRole('administrator');
    $this->fake = aiFake();
    scribeEnable(PluginFixtures::copy('scribe', ['contributes' => ['aiTasks' => searchingTasks()]]));
    scribeChoose('research', 'fake:fake-search');
    scribeChoose('article', 'fake:fake-text');
    scribeRunAs($this->admin);

    $this->ask = fn (array $changes = []): AiAsk => new AiAsk(...array_replace([
        'task' => 'research',
        'instructions' => 'Find what is new about the topic.',
        'inputs' => ['topic' => 'Harbour ferries'],
        'maxOutputTokens' => 1000,
    ], $changes));

    $this->counts = fn (): array => [AiActivity::query()->count(), DB::table('ai_monthly_spend')->sum('requests'), DB::table('ai_plugin_monthly_spend')->sum('requests')];
});

afterEach(fn () => PluginFixtures::forget());

it('lets the service search, returns its sources, and counts each search in the cost and the budgets', function (): void {
    $this->fake->answer(new AiResult('fake-search-2026-12', new AiUsage(1_000, 50, searches: 2), 900, text: 'Ferries run hourly.', sources: [
        new AiSource('https://example.org/ferries', 'Ferry times', 'Ferries run every hour.'),
    ]));

    $answer = scribeDoor(long: true)->ask(($this->ask)(), (string) $this->admin->id);
    $sent = $this->fake->requests[0];
    $row = AiActivity::query()->sole();

    // 1,000 in and 50 out is 1,100 micro-dollars; two searches at $10 a thousand add 20,000.
    expect($answer->text)->toBe('Ferries run hourly.')
        ->and($answer->searches)->toBe(2)
        ->and($answer->sources)->toEqual([new AiSource('https://example.org/ferries', 'Ferry times', 'Ferries run every hour.')])
        ->and($answer->costMicrodollars)->toBe(21_100)
        ->and($sent->maxSearches)->toBe(3)
        ->and($sent->long)->toBeTrue()
        ->and($row->searches)->toBe(2)
        ->and($row->cost_microunits)->toBe(21_100)
        ->and(app(AiSpend::class)->month()->costMicrounits)->toBe(21_100)
        ->and((int) DB::table('ai_plugin_monthly_spend')->where('plugin', 'scribe')->value('cost_microunits'))->toBe(21_100);
});

it('keeps how many searches ran and never what they looked for', function (): void {
    $this->fake->answer(new AiResult('fake-search', new AiUsage(10, 5, searches: 1), 900, text: 'Answer.', sources: [new AiSource('https://example.org/secret-query', 'Harbour ferries timetable', 'Harbour ferries')]));

    scribeDoor(long: true)->ask(($this->ask)(), (string) $this->admin->id);

    $stored = json_encode(DB::table('ai_activity')->get()->all(), JSON_THROW_ON_ERROR);

    expect($stored)->not->toContain('Harbour')
        ->and($stored)->not->toContain('example.org')
        ->and(DB::table('ai_activity')->value('searches'))->toBe(1);
});

it('asks for fewer searches when the ask says so, and none for an ask of 0', function (): void {
    $this->fake->answer(aiText('One.'), aiText('Two.'));

    scribeDoor(long: true)->ask(($this->ask)(['maxSearches' => 1]), (string) $this->admin->id);
    scribeDoor(long: true)->ask(($this->ask)(['maxSearches' => 0]), (string) $this->admin->id);

    expect(array_map(fn ($request): int => $request->maxSearches, $this->fake->requests))->toBe([1, 0]);
});

it('skips a fallback that can’t search', function (): void {
    scribeChoose('research', 'fake:fake-search', 'fake:fake-text');
    $this->fake->fail(AiFailure::rateLimited());

    expect(fn () => scribeDoor(long: true)->ask(($this->ask)(), (string) $this->admin->id))
        ->toThrow(AiRefused::class, 'The AI service is busy and asked Teme to wait.');

    expect(array_map(fn ($request): string => $request->model, $this->fake->requests))->toBe(['fake-search']);
});

it('refuses with search-off when the service has web search switched off, and records it as failed', function (): void {
    $this->fake->fail(AiFailure::searchOff());

    try {
        scribeDoor(long: true)->ask(($this->ask)(), (string) $this->admin->id);
        $this->fail('The door didn’t refuse.');
    } catch (AiRefused $refused) {
        expect([$refused->reason, $refused->getMessage()])->toBe(['search-off', 'The AI service has web search switched off for this site’s account.']);
    }

    expect(AiActivity::query()->sole()->only(['outcome', 'error_type']))->toEqual(['outcome' => AiOutcome::Failed, 'error_type' => AiFailureType::SearchOff]);
});

it('refuses a search, sending and recording nothing, whatever stands in the way', function (Closure $arrange, string $reason, string $sentence): void {
    $long = $arrange->call($this) ?? true;
    $before = ($this->counts)();
    $this->fake->answer(aiText('Never sent.'));

    try {
        scribeDoor(long: $long)->ask(($this->ask)($this->changes ?? []), (string) $this->admin->id);
        $this->fail('The door didn’t refuse.');
    } catch (AiRefused $refused) {
        expect([$refused->reason, $refused->getMessage()])->toBe([$reason, $sentence]);
    }

    expect($this->fake->requests)->toBe([])
        ->and(($this->counts)())->toEqual($before);
})->with([
    'a model that can’t search' => [fn () => scribeChoose('research', 'fake:fake-text'), 'model-lacks', 'The model chosen for Research a topic can’t be used for it now. An administrator can choose another in Settings › AI.'],
    'the plugin’s web search switched off' => [fn () => cmSettings([PluginAiSection::searchKey('scribe') => false], AiSettings::KEY), 'no-search', 'Web search is switched off for this plugin in Settings › AI.'],
    'searches for a task without web-search' => [function (): void {
        $this->changes = ['task' => 'article', 'maxSearches' => 2];
    }, 'no-search', 'Write an article doesn’t need web-search, so it can’t search the web.'],
    'more searches than the task declares' => [function (): void {
        $this->changes = ['maxSearches' => 4];
    }, 'no-search', 'Research a topic searches the web at most 3 times a request.'],
    'a search outside a long job' => [fn () => false, 'no-search', 'A request that searches the web runs only inside a long job.'],
]);

it('declares web-search with its maxSearches, 5 when left out, and refuses maxSearches elsewhere', function (): void {
    $tasks = searchingTasks();
    unset($tasks[2]['maxSearches']);

    expect(PluginAiTasks::errors(searchingTasks()))->toBe([])
        ->and(PluginAiTasks::errors([[...$tasks[0], 'maxSearches' => 2]]))->toBe(['Only an AI task that needs web-search can have maxSearches.'])
        ->and(PluginAiTasks::errors([[...$tasks[2], 'maxSearches' => 21]]))->toBe(['An AI task’s maxSearches must be a whole number from 1 to 20.'])
        ->and(PluginAiTasks::of(new Manifest(['contributes' => ['aiTasks' => $tasks]]))[2]->maxSearches)->toBe(PluginAiTasks::SEARCHES)
        ->and(PluginAiTasks::of(new Manifest(['contributes' => ['aiTasks' => $tasks]]))[0]->maxSearches)->toBe(0);
});

it('asks again when an update adds web-search to a task', function (): void {
    $manifest = app(PluginRegistry::class)->find('tests/scribe')?->manifest ?? throw new RuntimeException('No scribe.');
    $agreed = ['article' => ['sends' => 'brief', 'needs' => ['text']], 'titles' => ['sends' => 'draft', 'needs' => ['text', 'structured-output']], 'research' => ['sends' => 'draft', 'needs' => ['text']]];

    expect(PluginAiTasks::added($agreed, $manifest))->toBe(['research'])
        ->and(PluginAiTasks::consentOf($manifest)['research'])->toBe(['sends' => 'draft', 'needs' => ['text', 'web-search']]);
});

it('says in the consent that the service picks its search words from what the task sends', function (): void {
    $manifest = app(PluginRegistry::class)->find('tests/scribe')?->manifest ?? throw new RuntimeException('No scribe.');
    [$article, , $research] = PluginAiTasks::of($manifest);

    expect(PluginWords::aiTask($research))->toBe('Research a topic: sends an item’s unpublished text, and lets the AI service search the web. The service picks its search words from what the task sends, so a search may quote a draft.')
        ->and(PluginWords::aiTask($article))->toBe('Write an article: sends only what the plugin writes itself');
});

it('offers the web search switch on Settings › AI only for a plugin with a task that searches', function (): void {
    $group = app(SettingsRegistry::class)->find(AiSettings::KEY);

    expect($group?->setting(PluginAiSection::searchKey('scribe'))?->label)->toBe('Web search for Scribe')
        ->and(app(PluginAiSection::class)->search('scribe'))->toBeTrue();

    scribeEnable();

    expect(app(SettingsRegistry::class)->find(AiSettings::KEY)?->setting(PluginAiSection::searchKey('scribe')))->toBeNull();
});
