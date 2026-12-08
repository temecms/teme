<?php

declare(strict_types=1);

use App\Domain\Plugins\Contributions\ContributionsValidator;
use App\Domain\Plugins\Contributions\DeclaredSettings;
use App\Domain\Plugins\PluginRegistry;
use App\Domain\Plugins\Transfer\PluginSettingsFile;
use App\Domain\Plugins\Transfer\PluginSettingsRefused;
use App\Domain\Settings\Models\SettingsGroupRecord;
use App\Domain\Settings\Operations\Input\UpdateSettingsInput;
use App\Domain\Settings\Operations\UpdateSettings;
use App\Domain\Settings\SettingsRegistry;
use App\Domain\Support\Security\Elevation;
use App\Domain\Support\Security\OperatorElevation;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Fixtures\Plugins\PluginFixtures;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
    app()->instance(Elevation::class, new OperatorElevation);
    PluginFixtures::use('librarian');
    PluginFixtures::installed(['tests/librarian' => 'librarian']);
    $this->admin = User::factory()->create()->assignRole('administrator');
    app(SettingsRegistry::class)->group(DeclaredSettings::group('librarian', 'Librarian', 'Reads and writes.', '1.0.0', [
        ['key' => 'greeting', 'type' => 'text', 'label' => 'Greeting', 'description' => 'About greeting.', 'default' => 'Hello'],
        ['key' => 'limit', 'type' => 'number', 'label' => 'Limit', 'description' => 'About limit.', 'default' => 5, 'min' => 1, 'max' => 50],
        ['key' => 'loud', 'type' => 'boolean', 'label' => 'Loud', 'description' => 'About loud.', 'default' => false],
        ['key' => 'byline', 'type' => 'person', 'label' => 'Byline', 'description' => 'Who.'],
        ['key' => 'api_key', 'type' => 'secret', 'label' => 'API key', 'description' => 'About api key.'],
    ]), 'tests/librarian');
    $this->file = fn (array $over = []): string => json_encode(array_replace_recursive([
        'teme' => '1.20.0', 'plugin' => 'librarian', 'version' => '1.0.0',
        'settings' => ['greeting' => 'Hello', 'limit' => 5, 'loud' => false, 'byline' => ''],
        'leftOut' => ['api_key'],
    ], $over), JSON_THROW_ON_ERROR);
    $this->stored = fn (): array => SettingsGroupRecord::query()->find('plugin.librarian')?->overrides ?? [];
    $this->save = fn (array $values) => app(UpdateSettings::class)->execute(new UpdateSettingsInput('plugin.librarian', $values, [], [], 0, (string) $this->admin->id));
});

afterEach(fn () => PluginFixtures::forget());

it('exports every declared setting except secrets, naming what it left out', function (): void {
    $writer = User::factory()->create(['email' => 'wren@example.test'])->assignRole('author');
    app(UpdateSettings::class)->execute(new UpdateSettingsInput('plugin.librarian', ['greeting' => 'Welcome', 'byline' => (string) $writer->id], [], ['api_key' => 'sk-secret-value'], 0, (string) $this->admin->id));

    $response = $this->actingAs($this->admin)->get('/admin/settings/plugin/librarian/export')->assertOk();
    $exported = json_decode($response->streamedContent(), true);

    expect($response->headers->get('content-disposition'))->toContain('librarian-settings.json')
        ->and($exported)->toMatchArray(['plugin' => 'librarian', 'version' => '1.0.0', 'leftOut' => ['api_key']])
        ->and($exported['teme'])->toBe((string) config('teme.version'))
        ->and($exported['settings'])->toBe(['greeting' => 'Welcome', 'limit' => 5, 'loud' => false, 'byline' => 'wren@example.test'])
        ->and($response->streamedContent())->not->toContain('sk-secret-value');
});

it('previews what a file would add, change and leave alone, writing nothing', function (): void {
    ($this->save)(['greeting' => 'Welcome']);
    $before = ($this->stored)();

    $preview = $this->actingAs($this->admin)->postJson('/admin/settings/plugin/librarian/import/preview', ['json' => ($this->file)(['settings' => ['greeting' => 'Howdy', 'limit' => 9]])])
        ->assertOk()->json();

    expect(array_column($preview['new'], 'key'))->toBe(['limit'])
        ->and($preview['changed'])->toHaveCount(1)
        ->and($preview['changed'][0])->toMatchArray(['key' => 'greeting', 'from' => 'Welcome', 'to' => 'Howdy'])
        ->and(array_column($preview['unchanged'], 'key'))->toBe(['loud', 'byline'])
        ->and($preview['leftOut'])->toBe(['api_key'])
        ->and(($this->stored)())->toBe($before);
});

it('applies a file through the settings save, and the plugin’s secret is untouched', function (): void {
    app(UpdateSettings::class)->execute(new UpdateSettingsInput('plugin.librarian', [], [], ['api_key' => 'keep-me'], 0, (string) $this->admin->id));
    $preview = $this->actingAs($this->admin)->postJson('/admin/settings/plugin/librarian/import/preview', ['json' => ($this->file)(['settings' => ['limit' => 9, 'loud' => true]])])->json();

    $this->actingAs($this->admin)->withSession(['auth.password_confirmed_at' => now()->getTimestamp()])->postJson('/admin/settings/plugin/librarian/import/apply', ['json' => ($this->file)(['settings' => ['limit' => 9, 'loud' => true]]), 'expected_version' => $preview['version']])
        ->assertOk()->assertJson(['applied' => 2]);

    expect(($this->stored)())->toMatchArray(['limit' => 9, 'loud' => true])
        ->and(SettingsGroupRecord::query()->find('plugin.librarian')?->secrets)->toBe(['api_key' => 'keep-me']);
});

it('asks for the password first when the plugin keeps a secret, as its settings page does', function (): void {
    $this->actingAs($this->admin)->postJson('/admin/settings/plugin/librarian/import/apply', ['json' => ($this->file)(['settings' => ['limit' => 9]]), 'expected_version' => 0])->assertStatus(423);

    expect(SettingsGroupRecord::query()->find('plugin.librarian'))->toBeNull();
});

it('refuses to apply a file when the settings changed after its preview', function (): void {
    $preview = $this->actingAs($this->admin)->postJson('/admin/settings/plugin/librarian/import/preview', ['json' => ($this->file)(['settings' => ['limit' => 9]])])->json();
    app()->instance(Elevation::class, new OperatorElevation);
    ($this->save)(['greeting' => 'Changed meanwhile']);

    $this->actingAs($this->admin)->withSession(['auth.password_confirmed_at' => now()->getTimestamp()])->postJson('/admin/settings/plugin/librarian/import/apply', ['json' => ($this->file)(['settings' => ['limit' => 9]]), 'expected_version' => $preview['version']])
        ->assertStatus(409);

    expect(($this->stored)())->not->toHaveKey('limit');
});

it('refuses another plugin’s file, a newer major version, and values the plugin’s rules refuse', function (array $over, string $words): void {
    $this->actingAs($this->admin)->postJson('/admin/settings/plugin/librarian/import/preview', ['json' => ($this->file)($over)])
        ->assertStatus(422)->assertJsonPath('message', fn (string $message): bool => str_contains($message, $words));
})->with([
    'another plugin' => [['plugin' => 'sharely'], 'sharely'],
    'a newer major' => [['version' => '2.0.0'], 'newer'],
    'a value out of its rules' => [['settings' => ['limit' => 500]], 'limit'],
]);

it('refuses a file that isn’t settings JSON', function (string $text): void {
    expect(fn () => app(PluginSettingsFile::class)->preview('librarian', $text))->toThrow(PluginSettingsRefused::class);
})->with(['not JSON' => ['hello'], 'no settings' => ['{"plugin":"librarian","version":"1.0.0"}']]);

it('leaves a person it can’t match as it was, and says so', function (): void {
    $writer = User::factory()->create(['email' => 'wren@example.test'])->assignRole('author');
    ($this->save)(['byline' => (string) $writer->id]);

    $preview = $this->actingAs($this->admin)->postJson('/admin/settings/plugin/librarian/import/preview', ['json' => ($this->file)(['settings' => ['byline' => 'nobody@example.test', 'limit' => 7]])])->assertOk()->json();

    expect($preview['unmatched'])->toBe([['key' => 'byline', 'label' => 'Byline', 'names' => ['nobody@example.test']]])
        ->and($preview['values'])->toBe(['limit' => 7]);

    $matched = $this->actingAs($this->admin)->postJson('/admin/settings/plugin/librarian/import/preview', ['json' => ($this->file)(['settings' => ['byline' => 'wren@example.test']])])->json();

    expect($matched['unmatched'])->toBe([])->and($matched['unchanged'])->toContain(['key' => 'byline', 'label' => 'Byline']);
});

it('never takes a secret from a file', function (): void {
    $preview = $this->actingAs($this->admin)->postJson('/admin/settings/plugin/librarian/import/preview', ['json' => ($this->file)(['settings' => ['api_key' => 'sneaked-in', 'limit' => 7]])])->json();

    expect($preview['values'])->toBe(['limit' => 7])->and($preview['leftOut'])->toBe(['api_key']);

    $this->actingAs($this->admin)->withSession(['auth.password_confirmed_at' => now()->getTimestamp()])->postJson('/admin/settings/plugin/librarian/import/apply', ['json' => ($this->file)(['settings' => ['api_key' => 'sneaked-in', 'limit' => 7]]), 'expected_version' => $preview['version']])->assertOk();

    expect(SettingsGroupRecord::query()->find('plugin.librarian')?->secrets)->toBeNull();
});

it('writes nothing when the person may not manage plugins', function (): void {
    $author = User::factory()->create()->assignRole('author');
    $json = ($this->file)(['settings' => ['limit' => 9]]);

    $this->actingAs($author)->get('/admin/settings/plugin/librarian/export')->assertForbidden();
    $this->actingAs($author)->postJson('/admin/settings/plugin/librarian/import/preview', ['json' => $json])->assertForbidden();
    $this->actingAs($author)->postJson('/admin/settings/plugin/librarian/import/apply', ['json' => $json, 'expected_version' => 0])->assertForbidden();

    expect(SettingsGroupRecord::query()->find('plugin.librarian'))->toBeNull();
});

it('writes nothing through the Operation when its person may not change these settings', function (): void {
    $author = User::factory()->create()->assignRole('author');

    expect(fn () => app(UpdateSettings::class)->execute(new UpdateSettingsInput('plugin.librarian', ['limit' => 9], [], [], 0, (string) $author->id, 'human')))
        ->toThrow(AuthorizationException::class);
    expect(SettingsGroupRecord::query()->find('plugin.librarian'))->toBeNull();
});

it('shows the two actions on the settings page unless the plugin places them itself', function (): void {
    $on = app(PluginSettingsFile::class)->placement('plugin.librarian');

    expect($on)->toMatchArray(['export' => '/admin/settings/plugin/librarian/export', 'onPage' => true])
        ->and(app(PluginSettingsFile::class)->placement('general'))->toBeNull();

    $manifest = PluginFixtures::manifest('librarian');
    $manifest['contributes']['settingsTransfer'] = ['onSettingsPage' => false];
    PluginFixtures::installed(['tests/librarian' => PluginFixtures::copy('librarian', $manifest)]);
    app(PluginRegistry::class)->flush();

    expect(app(PluginSettingsFile::class)->placement('plugin.librarian')['onPage'])->toBeFalse();
});

it('accepts settingsTransfer and the settings-export and settings-import links in a manifest, and nothing else', function (): void {
    $validator = app(ContributionsValidator::class);
    $link = fn (string $to): array => ['admin' => [['surface' => 'tools', 'id' => 'export', 'label' => 'Export', 'description' => 'About export.', 'to' => $to]]];

    expect($validator->errors(['settingsTransfer' => ['onSettingsPage' => false]], '1.0.0'))->toBe([])
        ->and($validator->errors(['settingsTransfer' => ['onSettingsPage' => 'no']], '1.0.0'))->not->toBe([])
        ->and($validator->errors(['settingsTransfer' => ['everywhere' => true]], '1.0.0'))->not->toBe([])
        ->and($validator->errors($link('settings-export'), '1.0.0'))->toBe([])
        ->and($validator->errors($link('settings-import'), '1.0.0'))->toBe([])
        ->and($validator->errors($link('settings-other'), '1.0.0'))->not->toBe([]);
});
