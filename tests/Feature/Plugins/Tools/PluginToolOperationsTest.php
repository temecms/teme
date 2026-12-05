<?php

declare(strict_types=1);

use App\Domain\Cache\PageTags;
use App\Domain\Hooks\HookDispatcher;
use App\Domain\Plugins\Models\PluginRecord;
use App\Domain\Plugins\Operations\Input\PluginToolInput;
use App\Domain\Plugins\Operations\PreviewPluginTool;
use App\Domain\Plugins\Operations\RunPluginTool;
use App\Domain\Plugins\PluginRecords;
use App\Domain\Plugins\Tools\PreviewedTool;
use App\Domain\Plugins\Tools\RanTool;
use App\Domain\Plugins\Tools\ToolFault;
use App\Domain\Plugins\Tools\ToolRefusal;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Teme\Contracts\Content\ContentSaved;
use Teme\Contracts\Content\NewItem;
use Teme\Contracts\Http\RequestFailed;
use Teme\Contracts\Tools\ToolCall;
use Teme\Contracts\Tools\ToolChange;
use Teme\Contracts\Tools\ToolPreview;
use Teme\Contracts\Tools\ToolRefused;
use Teme\Contracts\Tools\ToolResult;
use Tests\Fixtures\Plugins\PluginFixtures;
use Tests\Fixtures\Plugins\Toolbox\Toolbox;

require_once __DIR__.'/Toolbox.php';

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
    ['faults' => $this->faults, 'clock' => $this->clock] = toolboxEnabled();
    $this->editor = User::factory()->create()->assignRole('editor');
    $this->preview = fn (PluginToolInput $input): mixed => app(PreviewPluginTool::class)->execute($input);
    $this->run = fn (PluginToolInput $input): mixed => app(RunPluginTool::class)->execute($input);
    $this->lines = fn (string $type): array => DB::table('security_events')->where('type', $type)->orderBy('id')->pluck('context')->map(fn (string $context): array => json_decode($context, true))->all();
    // Previews, then runs with the token it gave.
    $this->previewThenRun = function (string $tool, array $input, ?User $person = null) {
        $person ??= $this->editor;
        $previewed = ($this->preview)(toolboxCall($person, $tool, $input));

        expect($previewed)->toBeInstanceOf(PreviewedTool::class);

        return ($this->run)(toolboxCall($person, $tool, $input, $previewed->token));
    };
});

afterEach(function (): void {
    Toolbox::reset();
    PluginFixtures::forget();
});

it('previews a tool that changes things, writing nothing, then runs it with the preview’s token', function (): void {
    $previewed = ($this->preview)(toolboxCall($this->editor, 'add-note', ['text' => 'Buy rope']));

    expect($previewed)->toBeInstanceOf(PreviewedTool::class)
        ->and($previewed->preview->summary)->toBe('Adds one note.')
        ->and($previewed->preview->changes)->toEqual([new ToolChange(ToolChange::CREATE, 'A note: Buy rope')])
        ->and($previewed->token)->toMatch('/^[0-9a-f]{64}$/')
        ->and(DB::table('toolbox_notes')->count())->toBe(0);

    $ran = ($this->run)(toolboxCall($this->editor, 'add-note', ['text' => 'Buy rope'], $previewed->token, reason: 'The list ran out.'));

    expect($ran)->toBeInstanceOf(RanTool::class)
        ->and($ran->result->summary)->toBe('Added a note.')
        ->and($ran->changes)->toBe(1)
        ->and(DB::table('toolbox_notes')->pluck('text')->all())->toBe(['Buy rope'])
        ->and(Toolbox::$calls[2][2])->toEqual(new ToolCall('add-note', ['text' => 'Buy rope'], (string) $this->editor->id, 'api:Assistant', 'The list ran out.'));
});

it('runs a tool that only reads without a token, and its preview says it changes nothing', function (): void {
    DB::table('toolbox_notes')->insert([['text' => 'One'], ['text' => 'Two']]);

    $previewed = ($this->preview)(toolboxCall($this->editor, 'count-notes'));
    $ran = ($this->run)(toolboxCall($this->editor, 'count-notes'));

    expect($previewed->preview->changes)->toBe([])
        ->and($previewed->preview->summary)->toBe('This tool only reads, so running it changes nothing.')
        ->and($ran->result->output)->toBe(['count' => 2])
        ->and($ran->changes)->toBe(0);
});

it('rolls back what a preview writes to the plugin’s own table', function (): void {
    Toolbox::$previews['add-note'] = function (ToolCall $call): ToolPreview {
        DB::table('toolbox_notes')->insert(['text' => 'Written while previewing']);

        return new ToolPreview('Adds one note.');
    };

    expect(($this->preview)(toolboxCall($this->editor, 'add-note', ['text' => 'Rope'])))->toBeInstanceOf(PreviewedTool::class)
        ->and(DB::table('toolbox_notes')->count())->toBe(0);
});

it('refuses a door’s write while previewing, and records the try as a fault, whether or not the plugin catches it', function (bool $caught): void {
    $before = DB::table('contents')->count();
    Toolbox::$previews['draft-post'] = function (ToolCall $call, Toolbox $plugin) use ($caught): ToolPreview {
        try {
            $plugin->writer->create(new NewItem('post', 'Sneaked in', ['type' => 'doc', 'content' => []]), $call->personId);
        } catch (Throwable $refused) {
            expect($refused->getMessage())->toBe('A preview changes nothing.');

            if (! $caught) {
                throw $refused;
            }
        }

        return new ToolPreview('Drafts one post.');
    };

    $answer = ($this->preview)(toolboxCall($this->editor, 'draft-post', ['title' => 'Harbour']));

    expect($answer)->toBeInstanceOf(ToolRefusal::class)
        ->and($answer->kind)->toBe(ToolRefusal::FAILED)
        ->and($answer->getMessage())->toBe('Toolbox couldn’t do this. Nothing was changed.')
        ->and(DB::table('contents')->count())->toBe($before)
        ->and($this->faults->seen)->toHaveCount(1)
        ->and($this->faults->seen[0][0])->toBe('plugin:toolbox')
        ->and($this->faults->seen[0][1])->toBe('toolbox#tool-draft-post')
        ->and($this->faults->seen[0][3]->getMessage())->toBe('The tool draft-post\'s preview tried to write.');
})->with(['let through' => false, 'caught' => true]);

it('refuses an outbound POST while previewing', function (): void {
    $refusal = null;
    Toolbox::$previews['add-note'] = function (ToolCall $call, Toolbox $plugin) use (&$refusal): ToolPreview {
        try {
            $plugin->http->postJson('https://api.example.com/notes', ['text' => 'Rope']);
        } catch (RequestFailed $refused) {
            $refusal = $refused->getMessage();
        }

        return new ToolPreview('Adds one note.');
    };

    expect(($this->preview)(toolboxCall($this->editor, 'add-note', ['text' => 'Rope'])))->toBeInstanceOf(ToolRefusal::class)
        ->and($refusal)->toBe('A preview changes nothing.')
        ->and($this->faults->seen)->toHaveCount(1);
});

it('lets a preview read a draft through the content door, as the key’s person', function (): void {
    $drafted = ($this->previewThenRun)('draft-post', ['title' => 'Harbour']);
    $itemId = $drafted->result->output['id'];
    Toolbox::$previews['add-note'] = fn (ToolCall $call, Toolbox $plugin): ToolPreview => new ToolPreview('Adds a note about '.$plugin->reader->draft($itemId, $call->personId)->item->title.'.');

    $previewed = ($this->preview)(toolboxCall($this->editor, 'add-note', ['text' => 'Rope']));

    expect($previewed)->toBeInstanceOf(PreviewedTool::class)
        ->and($previewed->preview->summary)->toBe('Adds a note about Harbour.')
        ->and($this->faults->seen)->toBe([]);
});

it('refuses a read tool’s write, writing nothing and recording the try as a fault', function (string $door): void {
    $before = DB::table('contents')->count();
    Toolbox::$runs['count-notes'] = function (ToolCall $call, Toolbox $plugin) use ($door): ToolResult {
        try {
            match ($door) {
                'content' => $plugin->writer->create(new NewItem('post', 'Sneaked in', ['type' => 'doc', 'content' => []]), $call->personId),
                'http' => $plugin->http->postJson('https://api.example.com/notes', ['text' => 'Rope']),
            };
        } catch (Throwable $refused) {
            expect($refused->getMessage())->toBe('A tool that only reads changes nothing.');
        }

        return new ToolResult('Counted the notes.', ['count' => 0]);
    };

    $answer = ($this->run)(toolboxCall($this->editor, 'count-notes'));

    expect($answer)->toBeInstanceOf(ToolRefusal::class)
        ->and($answer->kind)->toBe(ToolRefusal::FAILED)
        ->and(DB::table('contents')->count())->toBe($before)
        ->and($this->faults->seen)->toHaveCount(1)
        ->and($this->faults->seen[0][3]->getMessage())->toBe('The tool count-notes tried to write, but it only reads.')
        ->and(($this->lines)('plugin.tool.run'))->toBe([]);
})->with(['content', 'http']);

it('refuses each caller who may not call, writing nothing but the log’s line and never asking the plugin', function (Closure $arrange, string $kind): void {
    $input = $arrange($this);

    expect(fn () => ($this->run)($input))->toThrow(fn (ToolRefusal $refusal) => expect($refusal->kind)->toBe($kind))
        ->and(fn () => ($this->preview)($input))->toThrow(ToolRefusal::class)
        ->and(Toolbox::$calls)->toBe([])
        ->and(DB::table('toolbox_notes')->count())->toBe(0)
        ->and(($this->lines)('plugin.tool.refused'))->toHaveCount(2)
        ->and(($this->lines)('plugin.tool.refused')[0]['outcome'])->toBe($kind);
})->with([
    'a key without tools.run' => [fn ($test) => toolboxCall($test->editor, 'count-notes', runsTools: false), ToolRefusal::ABILITY],
    'a plugin no longer granted tools' => [function ($test): PluginToolInput {
        PluginRecord::query()->update(['consent' => ['capabilities' => ['content.write', 'http'], 'hosts' => [], 'hooks' => []]]);
        app(PluginRecords::class)->changed();

        return toolboxCall($test->editor, 'count-notes');
    }, ToolRefusal::NOT_FOUND],
    'a plugin disabled' => [function ($test): PluginToolInput {
        PluginRecord::query()->update(['state' => PluginRecord::DISABLED]);
        app(PluginRecords::class)->changed();

        return toolboxCall($test->editor, 'count-notes');
    }, ToolRefusal::NOT_FOUND],
    'a tool it doesn’t declare' => [fn ($test) => toolboxCall($test->editor, 'sharpen'), ToolRefusal::NOT_FOUND],
    'a person without the tool’s permission' => [fn ($test) => toolboxCall(User::factory()->create()->assignRole('author'), 'count-notes'), ToolRefusal::PERMISSION],
    'a person who isn’t an administrator, for a tool that names no permission' => [fn ($test) => toolboxCall($test->editor, 'clear-notes'), ToolRefusal::PERMISSION],
]);

it('lets an administrator run a tool that names no permission', function (): void {
    DB::table('toolbox_notes')->insert(['text' => 'Old']);
    $admin = User::factory()->create()->assignRole('administrator');

    expect(($this->previewThenRun)('clear-notes', [], $admin)->result->output)->toBe(['removed' => 1]);
});

it('refuses input its schema refuses, naming the field, and never asks the plugin', function (array $input, ?string $reason, string $field): void {
    expect(fn () => ($this->preview)(toolboxCall($this->editor, 'add-note', $input, reason: $reason)))
        ->toThrow(fn (ToolRefusal $refusal) => expect($refusal->kind)->toBe(ToolRefusal::INVALID)->and(array_keys($refusal->errors))->toContain($field))
        ->and(Toolbox::$calls)->toBe([])
        ->and(($this->lines)('plugin.tool.refused')[0]['outcome'])->toBe('invalid');
})->with([
    'a missing field' => [[], null, 'input.text'],
    'a field too long' => [['text' => str_repeat('a', 81)], null, 'input.text'],
    'a field it doesn’t ask for' => [['text' => 'Rope', 'size' => 3], null, 'input.size'],
    'a value outside the enum' => [['text' => 'Rope', 'colour' => 'blue'], null, 'input.colour'],
    'a list too long' => [['text' => 'Rope', 'tags' => ['a', 'b', 'c', 'd']], null, 'input.tags'],
    'a list item of the wrong type' => [['text' => 'Rope', 'tags' => ['a', 2]], null, 'input.tags.1'],
    'a number for text' => [['text' => 5], null, 'input.text'],
    'a reason over 200 characters' => [['text' => 'Rope'], str_repeat('a', 201), 'reason'],
]);

it('undoes a run whose output its schema refuses, and records a fault', function (): void {
    Toolbox::$runs['add-note'] = function (ToolCall $call): ToolResult {
        DB::table('toolbox_notes')->insert(['text' => $call->input['text']]);

        return new ToolResult('Added a note.', ['id' => 'seven']);
    };

    $answer = ($this->previewThenRun)('add-note', ['text' => 'Rope']);

    expect($answer)->toBeInstanceOf(ToolRefusal::class)
        ->and($answer->kind)->toBe(ToolRefusal::FAILED)
        ->and(DB::table('toolbox_notes')->count())->toBe(0)
        ->and($this->faults->seen)->toHaveCount(1)
        ->and($this->faults->seen[0][3])->toBeInstanceOf(ToolFault::class)
        ->and(($this->lines)('plugin.tool.refused')[0]['outcome'])->toBe('failed')
        ->and(($this->lines)('plugin.tool.run'))->toBe([]);
});

it('undoes a run the plugin refuses, giving its sentence', function (): void {
    Toolbox::$runs['add-note'] = function (ToolCall $call): ToolResult {
        DB::table('toolbox_notes')->insert(['text' => $call->input['text']]);

        throw new ToolRefused('The toolbox is full.');
    };

    $answer = ($this->previewThenRun)('add-note', ['text' => 'Rope']);

    expect($answer->kind)->toBe(ToolRefusal::REFUSED)
        ->and($answer->getMessage())->toBe('The toolbox is full.')
        ->and(DB::table('toolbox_notes')->count())->toBe(0)
        ->and($this->faults->seen)->toBe([]);
});

it('refuses a run without a token, or with one used, expired or for another call, writing nothing', function (Closure $token): void {
    $tokenFor = fn (array $input, ?User $person = null): string => ($this->preview)(toolboxCall($person ?? $this->editor, 'add-note', $input))->token;

    expect(fn () => ($this->run)(toolboxCall($this->editor, 'add-note', ['text' => 'Rope'], $token($this, $tokenFor))))
        ->toThrow(fn (ToolRefusal $refusal) => expect($refusal->kind)->toBe(ToolRefusal::TOKEN))
        ->and(DB::table('toolbox_notes')->count())->toBe(0)
        ->and(array_filter(Toolbox::$calls, fn (array $call): bool => $call[0] === 'run'))->toBe([]);
})->with([
    'none' => [fn ($test, $tokenFor) => null],
    'never issued' => [fn ($test, $tokenFor) => str_repeat('a', 64)],
    'used' => [function ($test, $tokenFor): string {
        $token = $tokenFor(['text' => 'Rope']);
        ($test->run)(toolboxCall($test->editor, 'add-note', ['text' => 'Rope'], $token));
        DB::table('toolbox_notes')->delete();
        Toolbox::$calls = [];

        return $token;
    }],
    'expired' => [function ($test, $tokenFor): string {
        $token = $tokenFor(['text' => 'Rope']);
        test()->travel(11)->minutes();

        return $token;
    }],
    'for other input' => [fn ($test, $tokenFor) => $tokenFor(['text' => 'Sail'])],
    'for another person' => [fn ($test, $tokenFor) => $tokenFor(['text' => 'Rope'], User::factory()->create()->assignRole('editor'))],
]);

it('asks to try again, logged, when another run holds the token’s lock too long', function (): void {
    $token = ($this->preview)(toolboxCall($this->editor, 'add-note', ['text' => 'Rope']))->token;
    // Another run holds the lock for as long as taking a token waits.
    $held = Cache::lock('plugin-tool-token:'.hash('sha256', $token).':taking', 30);
    $held->get();

    expect(fn () => ($this->run)(toolboxCall($this->editor, 'add-note', ['text' => 'Rope'], $token)))
        ->toThrow(fn (ToolRefusal $refusal) => expect($refusal->kind)->toBe(ToolRefusal::TOKEN)->and($refusal->getMessage())->toBe('Another run is checking that preview token. Try again.'))
        ->and(DB::table('toolbox_notes')->count())->toBe(0)
        ->and(array_column(($this->lines)('plugin.tool.refused'), 'outcome'))->toBe(['token']);

    $held->release();
});

it('refuses a run whose preview differs from the one its token was for, writing nothing', function (): void {
    $admin = User::factory()->create()->assignRole('administrator');
    $token = ($this->preview)(toolboxCall($admin, 'clear-notes'))->token;
    DB::table('toolbox_notes')->insert(['text' => 'Arrived since']);

    $answer = ($this->run)(toolboxCall($admin, 'clear-notes', [], $token));

    expect($answer->kind)->toBe(ToolRefusal::CHANGED)
        ->and($answer->getMessage())->toBe('What this tool would change has changed since you previewed it. Nothing was changed. Preview it again.')
        ->and(DB::table('toolbox_notes')->count())->toBe(1)
        ->and(array_filter(Toolbox::$calls, fn (array $call): bool => $call[0] === 'run'))->toBe([]);
});

it('writes through the content door as the key’s person, the revision kept as the plugin’s', function (): void {
    $ran = ($this->previewThenRun)('draft-post', ['title' => 'Harbour notes']);
    $revision = DB::table('content_revisions')->where('content_id', $ran->result->output['id'])->first();

    expect($ran)->toBeInstanceOf(RanTool::class)
        ->and((int) $revision->author_id)->toBe($this->editor->id)
        ->and($revision->via)->toBe('toolbox');
});

it('tells plugins and purges the pages after the commit, and neither when the run is undone', function (bool $undone): void {
    $folder = cacheOn();
    cacheShown(['/posts-list/' => [PageTags::listOf('post')]]);
    $heard = [];
    app(HookDispatcher::class)->subscriber('tests/listener', ['content.read'], ['ContentSaved'])
        ->on(ContentSaved::class, function () use (&$heard): void {
            $heard[] = 'saved';
        });
    Toolbox::$runs['draft-post'] = function (ToolCall $call, Toolbox $plugin) use (&$heard, $undone): ToolResult {
        $item = $plugin->writer->create(new NewItem('post', (string) $call->input['title'], ['type' => 'doc', 'content' => []]), $call->personId);
        $plugin->writer->publish($item, $call->personId);
        $heard[] = 'still running: '.count($heard).' heard, '.count(cacheKept('/posts-list/')).' kept';

        return new ToolResult('Published a post.', $undone ? [] : ['id' => $item->id]);
    };

    try {
        ($this->previewThenRun)('draft-post', ['title' => 'Harbour notes']);

        expect($heard[0])->toBe('still running: 0 heard, 1 kept')
            ->and(cacheKept('/posts-list/'))->toBe($undone ? ['/posts-list/'] : [])
            ->and(count($heard) > 1)->toBe(! $undone);
    } finally {
        cacheOff($folder);
    }
})->with(['kept' => false, 'undone' => true]);

it('cuts off a preview or a run over its budget, undoing it and recording why', function (string $step, array $steps): void {
    Toolbox::$runs['add-note'] = function (ToolCall $call): ToolResult {
        return new ToolResult('Added a note.', ['id' => (int) DB::table('toolbox_notes')->insertGetId(['text' => $call->input['text']])]);
    };
    $token = $step === 'run' ? ($this->preview)(toolboxCall($this->editor, 'add-note', ['text' => 'Rope']))->token : null;
    $this->clock->steps = $steps;

    $answer = $step === 'run'
        ? ($this->run)(toolboxCall($this->editor, 'add-note', ['text' => 'Rope'], $token))
        : ($this->preview)(toolboxCall($this->editor, 'add-note', ['text' => 'Rope']));

    expect($answer)->toBeInstanceOf(ToolRefusal::class)
        ->and($answer->kind)->toBe(ToolRefusal::FAILED)
        ->and(DB::table('toolbox_notes')->count())->toBe(0)
        ->and($this->faults->seen)->toHaveCount(1)
        ->and($this->faults->seen[0][3]->getMessage())->toContain("'s {$step} took");
})->with([
    'a preview over 2 seconds' => ['preview', [0, 2_001_000_000]],
    // The run's preview again takes no time; the run itself 10.001 seconds.
    'a run over 10 seconds' => ['run', [0, 0, 0, 10_001_000_000]],
]);

it('writes one line to the security log per run and per refusal, without the input’s text', function (): void {
    ($this->previewThenRun)('add-note', ['text' => 'A secret phrase']);
    expect(fn () => ($this->run)(toolboxCall($this->editor, 'add-note', ['text' => 'A secret phrase'])))->toThrow(ToolRefusal::class);

    $events = DB::table('security_events')->whereIn('type', ['plugin.tool.run', 'plugin.tool.refused'])->orderBy('id')->get();

    expect($events->pluck('type')->all())->toBe(['plugin.tool.run', 'plugin.tool.refused'])
        ->and($events->pluck('user_id')->map(fn (mixed $id): int => (int) $id)->all())->toBe([$this->editor->id, $this->editor->id])
        ->and(json_decode((string) $events[0]->context, true))->toEqual([
            'plugin' => 'toolbox',
            'tool' => 'add-note',
            'key' => 'Assistant',
            'input' => hash('sha256', '{"text":"A secret phrase"}'),
            'outcome' => 'ran',
            'step' => 'run',
            'changes' => 1,
        ])
        ->and(json_decode((string) $events[1]->context, true)['outcome'])->toBe('token')
        ->and($events->pluck('context')->implode(' '))->not->toContain('secret');
});
