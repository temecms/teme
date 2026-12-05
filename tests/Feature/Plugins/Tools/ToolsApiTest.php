<?php

declare(strict_types=1);

use App\Domain\Plugins\LoadedPlugins;
use App\Domain\Plugins\Operations\EnablePlugin;
use App\Domain\Plugins\Operations\Input\EnablePluginInput;
use App\Domain\Plugins\PluginLoader;
use App\Domain\Support\Security\Elevation;
use App\Domain\Support\Security\OperatorElevation;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Teme\Contracts\Tools\ToolCall;
use Teme\Contracts\Tools\ToolPreview;
use Teme\Contracts\Tools\ToolRefused;
use Teme\Contracts\Tools\ToolResult;
use Tests\Feature\ManageApi\ManageApiFixture;
use Tests\Fixtures\Plugins\PluginFixtures;
use Tests\Fixtures\Plugins\Spares\Spares;
use Tests\Fixtures\Plugins\Toolbox\Toolbox;

require_once __DIR__.'/Toolbox.php';
require_once dirname(__DIR__, 3).'/Fixtures/plugins/spares/src/Spares.php';

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
    ['faults' => $this->faults] = toolboxEnabled();
    ManageApiFixture::on();
    $this->editor = User::factory()->create()->assignRole('editor');
    $this->secret = ManageApiFixture::key($this->editor, ['site.read', 'tools.run'], name: 'Assistant');
    $this->headers = ManageApiFixture::headers($this->secret);
});

afterEach(function (): void {
    Toolbox::reset();
    PluginFixtures::forget();
});

it('lists the tools the key and its person may call, with their schemas', function (): void {
    $response = $this->getJson('/api/manage/v1/tools', $this->headers)->assertOk();
    $tools = collect($response->json('data'))->keyBy('tool');

    expect($tools->keys()->all())->toEqualCanonicalizing(['count-notes', 'add-note', 'draft-post'])
        ->and($tools['add-note'])->toMatchArray([
            'plugin' => 'toolbox',
            'plugin_label' => 'Toolbox',
            'label' => 'Add a note',
            'description' => 'Adds one note to the toolbox.',
            'effect' => 'write',
            'destructive' => false,
        ])
        ->and($tools['add-note']['input']['additionalProperties'])->toBeFalse()
        ->and($tools['add-note']['input']['required'])->toBe(['text'])
        ->and($tools['count-notes']['output']['additionalProperties'])->toBeFalse();
});

it('lists the administrators’ tools to an administrator, and none to a key without tools.run', function (): void {
    $admin = User::factory()->create()->assignRole('administrator');
    $adminKey = ManageApiFixture::key($admin, ['site.read', 'tools.run'], name: 'Admin');
    $readOnly = ManageApiFixture::key($this->editor, ['site.read'], name: 'Reader');

    expect(collect($this->getJson('/api/manage/v1/tools', ManageApiFixture::headers($adminKey))->json('data'))->pluck('tool'))->toContain('clear-notes')
        ->and($this->getJson('/api/manage/v1/tools', ManageApiFixture::headers($readOnly))->assertOk()->json('data'))->toBe([]);
});

it('previews, then runs with the token, and writes once', function (): void {
    $preview = $this->postJson('/api/manage/v1/tools/toolbox/add-note/preview', ['input' => ['text' => 'Rope']], $this->headers)
        ->assertOk()
        ->assertJsonPath('data.summary', 'Adds one note.')
        ->assertJsonPath('data.changes', [['kind' => 'create', 'what' => 'A note: Rope', 'subject_id' => null]]);

    expect(DB::table('toolbox_notes')->count())->toBe(0)
        ->and($preview->json('data.token'))->toBeString()
        ->and($preview->json('data.expires_at'))->toBeString();

    $this->postJson('/api/manage/v1/tools/toolbox/add-note/run', ['input' => ['text' => 'Rope'], 'token' => $preview->json('data.token'), 'reason' => 'Asked for it'], $this->headers)
        ->assertOk()
        ->assertJsonPath('data.summary', 'Added a note.')
        ->assertJsonPath('data.changes', 1);

    expect(DB::table('toolbox_notes')->pluck('text')->all())->toBe(['Rope']);

    $this->postJson('/api/manage/v1/tools/toolbox/add-note/run', ['input' => ['text' => 'Rope'], 'token' => $preview->json('data.token')], $this->headers)
        ->assertStatus(409)
        ->assertJsonPath('code', 'preview_needed');

    expect(DB::table('toolbox_notes')->count())->toBe(1);
});

it('runs a read tool without a token', function (): void {
    $this->postJson('/api/manage/v1/tools/toolbox/count-notes/run', ['input' => []], $this->headers)
        ->assertOk()
        ->assertJsonPath('data.output.count', 0);
});

it('answers each refusal as the API answers it, writing nothing', function (string $tool, array $body, ?string $key, int $status, string $code): void {
    $headers = match ($key) {
        null => $this->headers,
        'no tools.run' => ManageApiFixture::headers(ManageApiFixture::key($this->editor, ['site.read'], name: 'Reader')),
        'author' => ManageApiFixture::headers(ManageApiFixture::key(User::factory()->create()->assignRole('author'), ['site.read', 'tools.run'], name: 'Author')),
    };

    $this->postJson('/api/manage/v1/tools/toolbox/'.$tool.'/run', $body, $headers)
        ->assertStatus($status)
        ->assertJsonPath('code', $code);

    expect(DB::table('toolbox_notes')->count())->toBe(0);
})->with([
    'a key without tools.run' => ['add-note', ['input' => ['text' => 'Rope'], 'token' => 'x'], 'no tools.run', 403, 'forbidden'],
    'a person without the permission' => ['add-note', ['input' => ['text' => 'Rope'], 'token' => 'x'], 'author', 404, 'not_found'],
    'an administrators’ tool' => ['clear-notes', ['input' => [], 'token' => 'x'], null, 404, 'not_found'],
    'a tool it doesn’t offer' => ['sharpen', ['input' => []], null, 404, 'not_found'],
    'no token' => ['add-note', ['input' => ['text' => 'Rope']], null, 409, 'preview_needed'],
    'a token never given' => ['add-note', ['input' => ['text' => 'Rope'], 'token' => str_repeat('a', 64)], null, 409, 'preview_needed'],
]);

it('refuses input that isn’t what the tool asks for, naming the field', function (array $body, string $field): void {
    $this->postJson('/api/manage/v1/tools/toolbox/add-note/preview', $body, $this->headers)
        ->assertStatus(422)
        ->assertJsonPath('code', 'invalid_parameter')
        ->assertJsonPath('errors.0.parameter', $field);
})->with([
    'input a list' => [['input' => ['Rope']], 'input'],
    'a reason that isn’t text' => [['input' => ['text' => 'Rope'], 'reason' => ['a']], 'reason'],
    'a missing field' => [['input' => []], 'input.text'],
    'a field it doesn’t ask for' => [['input' => ['text' => 'Rope', 'size' => 3]], 'input.size'],
    'too many tags' => [['input' => ['text' => 'Rope', 'tags' => ['a', 'b', 'c', 'd']]], 'input.tags'],
]);

it('answers a changed preview, the plugin’s refusal and a fault as the API answers them', function (): void {
    $token = fn (): string => $this->postJson('/api/manage/v1/tools/toolbox/add-note/preview', ['input' => ['text' => 'Rope']], $this->headers)->json('data.token');
    $run = fn (string $token) => $this->postJson('/api/manage/v1/tools/toolbox/add-note/run', ['input' => ['text' => 'Rope'], 'token' => $token], $this->headers);

    $given = $token();
    Toolbox::$previews['add-note'] = fn (ToolCall $call) => new ToolPreview('Adds two notes.');
    $run($given)->assertStatus(409)->assertJsonPath('code', 'changed_since_preview');

    Toolbox::$previews = [];
    Toolbox::$runs['add-note'] = fn (ToolCall $call): ToolResult => throw new ToolRefused('The toolbox is full.');
    $run($token())->assertStatus(422)->assertJsonPath('code', 'tool_refused')->assertJsonPath('detail', 'The toolbox is full.');

    Toolbox::$runs['add-note'] = fn (ToolCall $call): ToolResult => throw new RuntimeException('Broken.');
    $run($token())->assertStatus(422)->assertJsonPath('code', 'tool_failed')->assertJsonPath('detail', 'Toolbox couldn’t do this. Nothing was changed.');

    expect(DB::table('toolbox_notes')->count())->toBe(0);
});

it('refuses a token used with another key, another plugin or another tool, and runs nothing', function (string $other): void {
    PluginFixtures::use('toolbox', 'spares');
    app()->instance(Elevation::class, new OperatorElevation);
    app(EnablePlugin::class)->execute(new EnablePluginInput('tests/spares', '1.0.0', ['tools'], [], [], null));
    app()->forgetInstance(Elevation::class);
    app()->instance(LoadedPlugins::class, new LoadedPlugins);
    app(PluginLoader::class)->load();
    Spares::$calls = [];

    $token = $this->postJson('/api/manage/v1/tools/toolbox/add-note/preview', ['input' => ['text' => 'Rope']], $this->headers)->assertOk()->json('data.token');

    [$address, $input, $headers] = match ($other) {
        'key' => ['toolbox/add-note', ['text' => 'Rope'], ManageApiFixture::headers(ManageApiFixture::key($this->editor, ['site.read', 'tools.run'], name: 'Other'))],
        'plugin' => ['spares/add-note', ['text' => 'Rope'], $this->headers],
        'tool' => ['toolbox/draft-post', ['title' => 'Rope'], $this->headers],
    };

    $this->postJson('/api/manage/v1/tools/'.$address.'/run', ['input' => $input, 'token' => $token], $headers)
        ->assertStatus(409)
        ->assertJsonPath('code', 'preview_needed');

    expect(DB::table('toolbox_notes')->count())->toBe(0)
        ->and(array_filter(Toolbox::$calls, fn (array $call): bool => $call[0] === 'run'))->toBe([])
        ->and(Spares::$calls)->toBe([]);
})->with(['key', 'plugin', 'tool']);

it('answers a tool the person may not run exactly as one that doesn’t exist', function (): void {
    $forbidden = $this->postJson('/api/manage/v1/tools/toolbox/clear-notes/preview', ['input' => []], $this->headers)->assertStatus(404);
    $missing = $this->postJson('/api/manage/v1/tools/toolbox/sharpen/preview', ['input' => []], $this->headers)->assertStatus(404);

    $alike = fn (array $problem): array => json_decode(str_replace(['clear-notes', 'sharpen'], 'TOOL', (string) json_encode($problem)), true);

    expect($alike($forbidden->json()))->toEqual($alike($missing->json()));
});

it('asks the plugin for its tools once a request', function (): void {
    Toolbox::$asked = 0;

    $this->postJson('/api/manage/v1/tools/toolbox/add-note/preview', ['input' => ['text' => 'Rope']], $this->headers)->assertOk();

    expect(Toolbox::$asked)->toBe(1);
});

it('answers a plugin whose tools() fails with a problem, and records the fault', function (): void {
    Toolbox::$failing = new RuntimeException('Broken.');

    $this->postJson('/api/manage/v1/tools/toolbox/add-note/preview', ['input' => ['text' => 'Rope']], $this->headers)
        ->assertStatus(422)
        ->assertHeader('Content-Type', 'application/problem+json')
        ->assertJsonPath('code', 'tool_failed')
        ->assertJsonPath('detail', 'Toolbox couldn’t do this. Nothing was changed.');

    expect($this->faults->seen)->toHaveCount(1)
        ->and($this->faults->seen[0][0])->toBe('plugin:toolbox')
        ->and($this->faults->seen[0][3]->getMessage())->toBe('Broken.');
});
