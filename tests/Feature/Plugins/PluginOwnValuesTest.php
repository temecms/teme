<?php

declare(strict_types=1);

use App\Domain\Contents\Models\Content;
use App\Domain\Contents\Models\ContentRevision;
use App\Domain\Hooks\HookDispatcher;
use App\Domain\Plugins\Doors\CurrentJobActor;
use App\Domain\Plugins\Doors\PluginDoors;
use App\Domain\Plugins\Models\PluginRecord;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Teme\Contracts\Content\ContentReader;
use Teme\Contracts\Content\ContentSaved;
use Teme\Contracts\Content\ContentWriter;
use Teme\Contracts\Content\ItemChanges;
use Teme\Contracts\Content\NewItem;
use Teme\Contracts\Content\ReadRefused;
use Teme\Contracts\Content\WriteRefused;
use Tests\Fixtures\Plugins\PluginFixtures;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
    PluginFixtures::use('fieldnotes', 'seokit');

    foreach (['tests/fieldnotes' => 'field-notes', 'tests/seokit' => 'seokit'] as $name => $code) {
        PluginRecord::factory()->enabled()->create([
            'name' => $name,
            'code' => $code,
            'version' => '1.0.0',
            'consent' => ['capabilities' => ['content.read', 'content.write'], 'hosts' => [], 'hooks' => []],
        ]);
    }

    $this->doors = fn (): array => app(PluginDoors::class)->for('tests/fieldnotes', 'field-notes', ['content.read', 'content.write'], []);
    $this->editor = User::factory()->create()->assignRole('editor');
    $this->actingAs($this->editor);
    $this->item = ($this->doors)()[ContentWriter::class]->create(new NewItem('post', 'Harbour notes', ['type' => 'doc', 'content' => []]), (string) $this->editor->id);
    $this->stored = fn (): array => (array) Content::query()->findOrFail($this->item->id)->workingRevision->fields;
    $this->counts = fn (): array => [Content::query()->count(), ContentRevision::query()->count()];
});

afterEach(function (): void {
    PluginFixtures::forget();
    app(CurrentJobActor::class)->clear();
});

it('writes the plugin’s own values through the content door and reads them back as own', function (): void {
    $doors = ($this->doors)();
    $writer = $doors[ContentWriter::class];
    $reader = $doors[ContentReader::class];

    $writer->change($this->item, new ItemChanges(own: ['keyphrase' => '  ferry fares ', 'reviewed' => true]), (string) $this->editor->id);

    expect(($this->stored)()['plugin_field_notes'])->toEqual(['keyphrase' => 'ferry fares', 'reviewed' => true])
        ->and($reader->draft($this->item->id, (string) $this->editor->id)->own)->toEqual(['keyphrase' => 'ferry fares', 'reviewed' => true]);

    // A key given null is cleared; a key not given is left as it is.
    $writer->change($this->item, new ItemChanges(own: ['reviewed' => null]), (string) $this->editor->id);

    expect($reader->draft($this->item->id, (string) $this->editor->id)->own)->toBe(['keyphrase' => 'ferry fares']);

    // Leaving own out leaves the values; a change of title keeps them.
    $writer->change($this->item, new ItemChanges(title: 'Harbour notes, revised'), (string) $this->editor->id);

    expect($reader->draft($this->item->id, (string) $this->editor->id)->own)->toBe(['keyphrase' => 'ferry fares']);
});

it('never reads or writes another plugin’s values', function (): void {
    $doors = ($this->doors)();
    $current = Content::query()->findOrFail($this->item->id);
    $revision = $current->workingRevision;
    DB::table('content_revisions')->where('id', $revision->id)->update(['fields' => json_encode([...(array) $revision->fields, 'plugin_seokit' => ['focus' => 'not yours']])]);
    $before = ($this->counts)();

    expect($doors[ContentReader::class]->draft($this->item->id, (string) $this->editor->id)->own)->toBe([])
        ->and($doors[ContentReader::class]->draft($this->item->id, (string) $this->editor->id)->fields)->not->toHaveKey('plugin_seokit')
        ->and(fn () => $doors[ContentWriter::class]->change($this->item, new ItemChanges(fields: ['plugin_seokit' => ['focus' => 'mine now']]), (string) $this->editor->id))->toThrow(WriteRefused::class)
        ->and(fn () => $doors[ContentWriter::class]->change($this->item, new ItemChanges(own: ['focus' => 'mine now']), (string) $this->editor->id))->toThrow(WriteRefused::class, 'has no field focus')
        ->and(($this->counts)())->toBe($before)
        ->and(($this->stored)()['plugin_seokit'])->toBe(['focus' => 'not yours']);

    $doors[ContentWriter::class]->change($this->item, new ItemChanges(own: ['keyphrase' => 'ferries']), (string) $this->editor->id);

    expect(($this->stored)()['plugin_seokit'])->toBe(['focus' => 'not yours'])
        ->and(($this->stored)()['plugin_field_notes'])->toBe(['keyphrase' => 'ferries']);
});

it('refuses a value its field doesn’t take, and writes nothing', function (array $own, string $message): void {
    $writer = ($this->doors)()[ContentWriter::class];
    $before = ($this->counts)();

    expect(fn () => $writer->change($this->item, new ItemChanges(own: $own), (string) $this->editor->id))->toThrow(WriteRefused::class, $message)
        ->and(($this->counts)())->toBe($before)
        ->and(($this->stored)())->not->toHaveKey('plugin_field_notes');
})->with([
    'too long' => [['keyphrase' => str_repeat('a', 61)], 'doesn’t take that value'],
    'wrong kind' => [['reviewed' => 'yes'], 'doesn’t take that value'],
    'a list' => [['ferries'], 'by their field keys'],
]);

it('refuses someone who may not edit the item, writing and reading nothing', function (): void {
    $doors = ($this->doors)();
    $contributor = User::factory()->create()->assignRole('contributor');
    $this->actingAs($contributor);
    $before = ($this->counts)();

    expect(fn () => $doors[ContentWriter::class]->change($this->item, new ItemChanges(own: ['keyphrase' => 'ferries']), (string) $contributor->id))->toThrow(WriteRefused::class)
        ->and(fn () => $doors[ContentReader::class]->draft($this->item->id, (string) $contributor->id))->toThrow(ReadRefused::class)
        ->and(($this->counts)())->toBe($before)
        ->and(($this->stored)())->not->toHaveKey('plugin_field_notes');
});

it('tells plugins of the save after it commits, with the values in place', function (): void {
    $levels = [];
    $seen = [];
    app(HookDispatcher::class)->subscriber('core')->on(ContentSaved::class, function () use (&$levels, &$seen): void {
        $levels[] = DB::transactionLevel();
        $seen[] = ($this->stored)()['plugin_field_notes'] ?? null;
    });

    ($this->doors)()[ContentWriter::class]->change($this->item, new ItemChanges(own: ['keyphrase' => 'ferries']), (string) $this->editor->id);

    expect($levels)->toBe([hkBaseLevel()])
        ->and($seen)->toBe([['keyphrase' => 'ferries']]);
});
