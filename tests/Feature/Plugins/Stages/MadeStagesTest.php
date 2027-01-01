<?php

/**
 * The stages a plugin makes while it runs, and the drafts it moves between
 * them, through EditorialStages (issue 2041).
 *
 * @package Teme
 * @since   next
 * @license MIT
 */

declare(strict_types=1);

use App\Domain\Hooks\Payloads;
use App\Domain\Plugins\Doors\PluginDoors;
use App\Domain\Plugins\Models\PluginRecord;
use App\Domain\Plugins\Operations\EnablePlugin;
use App\Domain\Plugins\Operations\Input\EnablePluginInput;
use App\Domain\Plugins\PluginRecords;
use App\Domain\Plugins\PluginRegistry;
use App\Domain\Support\Security\Elevation;
use App\Domain\Support\Security\OperatorElevation;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Teme\Contracts\Content\ContentReader;
use Teme\Contracts\Content\ContentStageChanged;
use Teme\Contracts\Content\EditorialStage;
use Teme\Contracts\Content\EditorialStages;
use Teme\Contracts\Content\QueueCounter;
use Teme\Contracts\Content\QueueQuery;
use Teme\Contracts\Content\WriteRefused;
use Tests\Fixtures\Plugins\PluginFixtures;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
    app()->instance(Elevation::class, new OperatorElevation);
    PluginFixtures::use('pitchdesk');
    $manifest = app(PluginRegistry::class)->find('tests/pitchdesk')->manifest;
    app(EnablePlugin::class)->execute(new EnablePluginInput('tests/pitchdesk', $manifest->version(), $manifest->capabilities(), [], [], null));

    $this->doors = fn (array $capabilities): array => app(PluginDoors::class)->for('tests/pitchdesk', 'pitchdesk', $capabilities, []);
    $this->stages = ($this->doors)(['content.statuses'])[EditorialStages::class];
    $this->editor = User::factory()->create()->assignRole('editor');
    $this->author = User::factory()->create()->assignRole('author');
    $this->draft = lifecycleDraft($this->author, 'Tide tables');
    $this->move = fn (?string $key, ?User $person = null) => $this->stages->move(Payloads::item($this->draft->refresh()), $key, (string) ($person ?? $this->editor)->id);
    $this->keys = fn (): array => array_map(fn (EditorialStage $stage): string => $stage->key, $this->stages->all());
});

afterEach(fn () => PluginFixtures::forget());

it('makes a stage, changes it and shows it wherever a declared one shows', function (): void {
    $this->stages->save(new EditorialStage('fact-check', 'Fact check', 'warn', 15));
    ($this->move)('fact-check');
    expect(($this->keys)())->toBe(['pitch', 'fact-check', 'assigned', 'later'])
        ->and($this->draft->refresh()->stage)->toBe('pitchdesk:fact-check');

    $this->stages->save(new EditorialStage('fact-check', ' With the lawyer ', 'info', 40));
    $page = $this->actingAs($this->editor)->get(route('content.index', ['type' => 'posts', 'tab' => 'drafts']))->assertOk()->inertiaProps();
    $editor = $this->actingAs($this->editor)->get(route('content.edit', ['content' => $this->draft->id]))->assertOk()->inertiaProps();

    expect($page['rows'][0]['stage'])->toMatchArray(['label' => 'With the lawyer', 'tone' => 'info', 'plugin' => 'Pitch desk', 'on' => true])
        ->and(array_map(fn (array $stage): array => [$stage['label'], $stage['count']], $page['stages']))->toBe([['Pitch', 0], ['Assigned', 0], ['Later', 0], ['With the lawyer', 1]])
        ->and($editor['stages']['current']['label'])->toBe('With the lawyer')
        ->and(array_column($editor['stages']['choices'], 'label'))->toContain('With the lawyer');
});

it('refuses a stage that breaks a manifest’s rules, and keeps nothing', function (EditorialStage $stage, string $why): void {
    expect(fn () => $this->stages->save($stage))->toThrow(WriteRefused::class, $why);
    expect(DB::table('plugin_stages')->count())->toBe(0);
})->with([
    'a key with capitals' => [new EditorialStage('Fact', 'Fact check'), 'lower-case'],
    'no label' => [new EditorialStage('fact', ' '), '1 to 40 characters'],
    'a long label' => [new EditorialStage('fact', str_repeat('a', 41)), '1 to 40 characters'],
    'another tone' => [new EditorialStage('fact', 'Fact', 'red'), 'tone'],
    'an order below none' => [new EditorialStage('fact', 'Fact', 'info', -1), 'order'],
    'a permission it doesn’t declare' => [new EditorialStage('fact', 'Fact', 'info', 1, 'publish'), 'permission'],
    'one its manifest declares' => [new EditorialStage('pitch', 'Mine'), 'manifest declares the stage pitch'],
]);

it('takes twelve stages in all, and still changes one of them', function (): void {
    foreach (range(1, 9) as $number) {
        $this->stages->save(new EditorialStage("made-{$number}", "Made {$number}"));
    }

    expect(fn () => $this->stages->save(new EditorialStage('made-10', 'Made 10')))->toThrow(WriteRefused::class, 'at most 12 stages');
    $this->stages->save(new EditorialStage('made-9', 'Renamed'));
    expect($this->stages->all())->toHaveCount(12);
});

it('removes a stage and sends its drafts where it was told', function (?string $to, ?string $stored): void {
    $heard = hkHear(ContentStageChanged::class);
    $this->stages->save(new EditorialStage('fact-check', 'Fact check'));
    ($this->move)('fact-check');
    $changed = $this->draft->refresh()->updated_at;
    expect($this->stages->drafts('fact-check'))->toBe(1);

    $this->travel(5)->minutes();
    $this->stages->remove('fact-check', $to);

    expect($this->draft->refresh()->stage)->toBe($stored)
        ->and($this->draft->updated_at->equalTo($changed))->toBeTrue()
        ->and(($this->keys)())->not->toContain('fact-check')
        ->and($heard)->toHaveCount(1);
})->with(['to none' => [null, null], 'to a declared one' => ['later', 'pitchdesk:later']]);

it('refuses to remove a stage it can’t, or to send drafts nowhere', function (string $key, ?string $to, string $why): void {
    $this->stages->save(new EditorialStage('fact-check', 'Fact check'));

    expect(fn () => $this->stages->remove($key, $to))->toThrow(WriteRefused::class, $why);
    expect(($this->keys)())->toContain('fact-check');
})->with([
    'a declared one' => ['pitch', null, 'manifest declares'],
    'one there isn’t' => ['nothing', null, 'no stage nothing'],
    'its drafts to itself' => ['fact-check', 'fact-check', 'another of the plugin’s stages'],
    'its drafts to one there isn’t' => ['fact-check', 'nothing', 'another of the plugin’s stages'],
]);

it('moves a draft as the person, held to what they may do', function (): void {
    $heard = hkHear(ContentStageChanged::class);
    $this->stages->save(new EditorialStage('fact-check', 'Fact check', permission: 'move'));

    expect(fn () => ($this->move)('fact-check', $this->author))->toThrow(WriteRefused::class)
        ->and(fn () => ($this->move)('later', User::factory()->create()->assignRole('contributor')))->toThrow(WriteRefused::class)
        ->and(fn () => ($this->move)('nothing'))->toThrow(WriteRefused::class)
        ->and($this->draft->refresh()->stage)->toBeNull();

    ($this->move)('fact-check');
    ($this->move)(null);

    expect($this->draft->refresh()->stage)->toBeNull()->and($heard)->toHaveCount(2)->and($heard[0]->to)->toBe('pitchdesk:fact-check');
});

it('keeps a made stage’s words while the plugin is off, and makes none then', function (): void {
    $this->stages->save(new EditorialStage('fact-check', 'Fact Check!'));
    ($this->move)('fact-check');
    PluginRecord::query()->where('code', 'pitchdesk')->update(['state' => PluginRecord::DISABLED]);
    app(PluginRecords::class)->changed();

    $row = $this->actingAs($this->editor)->get(route('content.index', ['type' => 'posts', 'tab' => 'drafts']))->assertOk()->inertiaProps()['rows'][0];

    expect($row['stage'])->toMatchArray(['label' => 'Fact Check!', 'on' => false])
        ->and(fn () => $this->stages->save(new EditorialStage('other', 'Other')))->toThrow(WriteRefused::class);
});

it('lists the queue by stage, and says each draft’s', function (): void {
    $plain = lifecycleDraft($this->author, 'A plain one');
    ($this->move)('later');
    $doors = ($this->doors)(['content.read']);
    $titles = fn (array $stages): array => array_map(fn ($queued): array => [$queued->item->title, $queued->stage], $doors[ContentReader::class]->queue(new QueueQuery(stages: $stages), (string) $this->editor->id)->items);
    // The person the plugin's work runs for.
    $this->actingAs($this->editor);

    expect($titles(['pitchdesk:later']))->toBe([['Tide tables', 'pitchdesk:later']])
        ->and($titles(['']))->toBe([['A plain one', null]])
        ->and($titles(['', 'pitchdesk:later']))->toHaveCount(2)
        ->and($titles(['pitchdesk:pitch']))->toBe([])
        ->and($doors[QueueCounter::class]->count(new QueueQuery(stages: ['pitchdesk:later']), (string) $this->editor->id))->toBe(1)
        ->and(fn () => $titles(array_fill(0, 13, 'pitchdesk:later')))->toThrow(InvalidArgumentException::class)
        ->and($plain->refresh()->stage)->toBeNull();
});

it('is given only with content.statuses', function (): void {
    expect(($this->doors)(['content.read', 'content.write']))->not->toHaveKey(EditorialStages::class);
});
