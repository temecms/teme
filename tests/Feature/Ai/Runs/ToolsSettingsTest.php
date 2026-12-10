<?php

declare(strict_types=1);

use App\Domain\Ai\Agent\RunTools;
use App\Domain\Ai\Agent\ToolKind;
use App\Domain\Ai\AiSettings;
use App\Domain\Ai\ModelChoices;
use App\Domain\Ai\Plugins\PluginSiteAiRuns;
use App\Domain\Ai\Queries\AiSettingsScreen;
use App\Domain\Settings\Queries\FindSettings;
use App\Domain\Settings\SettingsRegistry;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Fixtures\Ai\EchoTool;

// Settings › AI for runs with tools (issue 976): the model for runs, the tools section, the most rounds.

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
    $this->admin = User::factory()->create()->assignRole('administrator');
    $this->fake = aiFake();
    $this->reads = new EchoTool('test.reads', ToolKind::Reads);
    $this->proposes = new EchoTool('test.proposes', ToolKind::Proposes);
    app()->instance('test.ai.tool.reads', $this->reads);
    app()->instance('test.ai.tool.proposes', $this->proposes);
    app()->tag(['test.ai.tool.reads', 'test.ai.tool.proposes'], RunTools::TAG);
    app(SettingsRegistry::class)->replace(app(AiSettings::class)->group());
    $this->data = fn (): array => app(AiSettingsScreen::class)->data($this->admin);
    $this->save = fn (array $values) => $this->actingAs($this->admin)->withSession(scConfirmed())
        ->from('/admin/settings/ai')
        ->put('/admin/settings/ai', ['values' => $values, 'expected_version' => 0]);
});

it('draws the tools section between the plugins and the limits, each tool as a switch on until switched off', function (): void {
    $data = ($this->data)();
    $keys = array_column($data['sections'], 'key');
    $tools = collect($data['sections'])->firstWhere('key', 'tools');

    expect(array_search('tools', $keys, true))->toBe(array_search('limits', $keys, true) - 1)
        ->and($tools['kind'])->toBe('tools')
        ->and($tools['label'])->toBe('Tools the assistant may use')
        ->and(array_column($tools['tools'], 'kind', 'id'))->toBe([
            'content.search' => 'reads', 'content.read' => 'reads', 'terms.list' => 'reads',
            'content.propose_draft' => 'proposes', 'content.propose_change' => 'proposes',
            'test.reads' => 'reads', 'test.proposes' => 'proposes',
        ])
        ->and(collect($tools['tools'])->firstWhere('id', 'test.reads')['field'])->toBe('tool_test_reads')
        ->and(collect($tools['tools'])->firstWhere('id', 'test.reads')['description'])->toBe('Gives back what it is given.')
        ->and($tools['roundsField'])->toBe('max_rounds')
        ->and(array_column($tools['fields'], 'key'))->toBe(['tool_content_search', 'tool_content_read', 'tool_terms_list', 'tool_content_propose_draft', 'tool_content_propose_change', 'tool_test_reads', 'tool_test_proposes', 'max_rounds'])
        ->and($data['values']['tool_test_reads'])->toBeTrue()
        ->and($data['values']['max_rounds'])->toBe(8)
        ->and($data['activityUrl'])->toBe(route('tools.ai-activity.index'));
});

it('offers only the models that can use tools for runs, with a row beside the tasks', function (): void {
    $models = collect(($this->data)()['sections'])->firstWhere('key', 'models');
    $runs = $models['runs'];

    expect($runs['key'])->toBe('runs')
        ->and($runs['modelField'])->toBe('runs_model')
        ->and($runs['fallbackField'])->toBe('runs_fallback')
        ->and($runs['status'])->toBe('Off: no model is chosen.')
        ->and(array_column($runs['options'], 'value'))->toContain('fake:fake-tools')
        ->and(array_column($runs['options'], 'value'))->not->toContain('fake:fake-text')
        ->and(array_column($runs['options'], 'value'))->toContain('anthropic:claude-sonnet-5-5')
        ->and(array_column($runs['options'], 'value'))->not->toContain('anthropic:claude-haiku-4-5-embeddings')
        ->and(array_column($runs['options'], 'value'))->not->toContain('voyageai:voyage-4');
});

it('saves the model for runs, the switches and the most rounds', function (): void {
    ($this->save)(['runs_model' => 'fake:fake-tools', 'tool_test_reads' => false, 'max_rounds' => 12])
        ->assertSessionHasNoErrors()->assertRedirect('/admin/settings/ai');

    expect(app(RunTools::class)->enabled())->toHaveKeys(['test.proposes'])->not->toHaveKey('test.reads')
        ->and(PluginSiteAiRuns::mostRounds())->toBe(12)
        ->and(collect(($this->data)()['sections'])->firstWhere('key', 'models')['runs']['status'])->toBe('On');
});

it('keeps the most rounds between 1 and 20', function (int $rounds): void {
    ($this->save)(['max_rounds' => $rounds])->assertSessionHasErrors('values.max_rounds');

    expect(PluginSiteAiRuns::mostRounds())->toBe(8);
})->with([0, 21]);

it('refuses a model for runs that can’t use tools, and a fallback that is the same model', function (): void {
    ($this->save)(['runs_model' => 'fake:fake-text'])->assertSessionHasErrors('values.runs_model');
    ($this->save)(['runs_model' => 'fake:fake-tools', 'runs_fallback' => 'fake:fake-tools'])->assertSessionHasErrors('values.runs_fallback');
    ($this->save)(['runs_fallback' => 'fake:fake-tools'])->assertSessionHasErrors('values.runs_fallback');

    expect(app(ModelChoices::class)->forStem('runs'))->toBeNull();
});

it('lets Find a setting find the tools and the most rounds', function (): void {
    $found = fn (string $query): array => array_column(app(FindSettings::class)->run($query, $this->admin)['settings'], 'key');

    expect($found('tools'))->toContain('ai.runs_model')
        ->and($found('most rounds'))->toContain('ai.max_rounds');
});

it('lets an administrator alone save the section', function (): void {
    $editor = User::factory()->create()->assignRole('editor');

    $this->actingAs($editor)->withSession(scConfirmed())->put('/admin/settings/ai', ['values' => ['max_rounds' => 3], 'expected_version' => 0])->assertForbidden();

    expect(PluginSiteAiRuns::mostRounds())->toBe(8);
});
