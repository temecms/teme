<?php

declare(strict_types=1);

use App\Domain\Plugins\Contributions\DeclaredSettings;
use App\Domain\Plugins\Doors\ImportWindow;
use App\Domain\Plugins\Doors\PluginSettingsWrites;
use App\Domain\Plugins\Operations\EnablePlugin;
use App\Domain\Plugins\Operations\Input\EnablePluginInput;
use App\Domain\Plugins\Operations\Input\WritePluginSettingsInput;
use App\Domain\Plugins\Operations\WritePluginSettings;
use App\Domain\Plugins\PluginRegistry;
use App\Domain\Settings\Models\SettingsGroupRecord;
use App\Domain\Settings\SettingsRegistry;
use App\Domain\Support\Security\Elevation;
use App\Domain\Support\Security\OperatorElevation;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Teme\Contracts\Content\WriteRefused;
use Tests\Fixtures\Plugins\PluginFixtures;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
    app()->instance(Elevation::class, new OperatorElevation);
    $this->admin = User::factory()->create()->assignRole('administrator');
    PluginFixtures::use('librarian');
    PluginFixtures::installed(['tests/librarian' => 'librarian']);
    $manifest = app(PluginRegistry::class)->find('tests/librarian')?->manifest;
    app(EnablePlugin::class)->execute(new EnablePluginInput('tests/librarian', $manifest?->version() ?? '1.0.0', $manifest?->capabilities() ?? [], $manifest?->hosts() ?? [], $manifest?->hooks() ?? [], (string) $this->admin->id));
    app(SettingsRegistry::class)->replace(DeclaredSettings::group('librarian', 'Librarian', 'Reads and writes.', '1.0.0', [
        ['key' => 'endpoint_key', 'type' => 'secret', 'label' => 'Endpoint key', 'description' => 'About endpoint key.'],
        ['key' => 'rules', 'type' => 'repeater', 'label' => 'Rules', 'description' => 'About rules.', 'fields' => [
            ['key' => 'name', 'type' => 'text', 'label' => 'Name', 'description' => 'About name.'],
            ['key' => 'snippet', 'type' => 'code', 'label' => 'Snippet', 'description' => 'About snippet.'],
        ]],
        ['key' => 'scripted', 'type' => 'repeater', 'label' => 'Scripted', 'description' => 'About scripted.', 'fields' => [
            ['key' => 'markup', 'type' => 'code', 'label' => 'Markup', 'description' => 'About markup.', 'scripts' => true],
        ]],
        ['key' => 'count', 'type' => 'number', 'label' => 'Count', 'description' => 'How many.', 'min' => 1, 'max' => 10],
        ['key' => 'note', 'type' => 'text', 'label' => 'Note', 'description' => 'About note.'],
    ]));
    $this->write = fn (array $values) => app(WritePluginSettings::class)->execute(new WritePluginSettingsInput('librarian', $values, (string) $this->admin->id));
});

afterEach(fn () => PluginFixtures::forget());

it('refuses a plugin writing a secret or code in a repeater while it isn’t importing', function (array $values): void {
    expect(fn () => ($this->write)($values))->toThrow(ValidationException::class);
    expect(SettingsGroupRecord::query()->find('plugin.librarian'))->toBeNull();
})->with([
    'a secret' => [['endpoint_key' => 'abc']],
    'code in a repeater' => [['rules' => [['name' => 'a', 'snippet' => '<b>x</b>']]]],
]);

it('lets an importer write a secret, kept as one, and a repeater holding code that asks for no scripts', function (): void {
    app(ImportWindow::class)->during(fn () => ($this->write)([
        'endpoint_key' => 'imported-key',
        'rules' => [['name' => 'a', 'snippet' => '<b>x</b>']],
        'note' => 'hello',
    ]));

    $record = SettingsGroupRecord::query()->findOrFail('plugin.librarian');

    expect($record->secrets)->toBe(['endpoint_key' => 'imported-key'])
        ->and($record->overrides)->toHaveKey('rules')->not->toHaveKey('endpoint_key')
        ->and($record->overrides['note'])->toBe('hello');
});

it('leaves the version as it was when a repeater is saved as it is, whatever order its fields come back in (issue 1618)', function (): void {
    $rules = [['snippet' => '<b>x</b>', 'name' => 'a'], ['snippet' => '', 'name' => 'b']];
    $write = fn (array $values) => app(ImportWindow::class)->during(fn () => ($this->write)(['rules' => $values]));
    $write($rules);
    $version = fn (): int => SettingsGroupRecord::query()->findOrFail('plugin.librarian')->version;
    $first = $version();

    $write($rules);
    $write([['name' => 'a', 'snippet' => '<b>x</b>'], ['name' => 'b', 'snippet' => '']]);

    expect($version())->toBe($first);

    // The rows' own order is a change.
    $write(array_reverse($rules));

    expect($version())->toBe($first + 1);
});

it('still refuses an importer writing code that asks for scripts, or a secret that is empty, writing nothing', function (array $values): void {
    expect(fn () => app(ImportWindow::class)->during(fn () => ($this->write)($values)))->toThrow(ValidationException::class);
    expect(SettingsGroupRecord::query()->find('plugin.librarian'))->toBeNull();
})->with([
    'scripts' => [['scripted' => [['markup' => '<script>push({})</script>']]]],
    'empty secret' => [['endpoint_key' => '']],
]);

it('closes the window after the importer, even when it fails', function (): void {
    $window = app(ImportWindow::class);

    try {
        $window->during(fn () => throw new RuntimeException('broke'));
    } catch (RuntimeException) {
    }

    expect($window->isOpen())->toBeFalse();
});

it('names the key and the reason when the door refuses a value', function (): void {
    $door = new PluginSettingsWrites('librarian');
    $this->actingAs($this->admin);

    try {
        $door->write(['count' => 99], (string) $this->admin->id);
        $this->fail('The write was not refused.');
    } catch (WriteRefused $refused) {
        expect($refused->key)->toBe('count')->and($refused->reason)->not->toBe('');
    }
});
