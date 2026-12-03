<?php

declare(strict_types=1);

use App\Domain\Plugins\Contributions\ContributionsValidator;
use App\Domain\Plugins\Contributions\DeclaredSettings;
use App\Domain\Settings\Operations\GenerateSettingSecret;
use App\Domain\Settings\Operations\Input\GenerateSettingSecretInput;
use App\Domain\Settings\SecretStore;
use App\Domain\Settings\SettingsRegistry;
use App\Domain\Support\Security\Elevation;
use App\Domain\Support\Security\OperatorElevation;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Teme\Contracts\Settings\Setting;

// A secret a plugin's settings page generates: a random key shown once, stored encrypted, never shown again (issue 868).

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
    app()->instance(Elevation::class, new OperatorElevation);
    $this->admin = User::factory()->create()->assignRole('administrator');
    $declared = [
        ['key' => 'emergency_key', 'type' => 'secret', 'label' => 'Emergency key', 'description' => 'For the emergency page.', 'generate' => 32],
        ['key' => 'api_key', 'type' => 'secret', 'label' => 'API key', 'description' => 'The key.'],
    ];
    app(SettingsRegistry::class)->group(DeclaredSettings::group('vault', 'Vault', 'Keeps tokens.', '1.0.0', $declared), 'tests/vault');

    $this->generate = fn (string $key, ?string $actor = null) => app(GenerateSettingSecret::class)
        ->execute(new GenerateSettingSecretInput('plugin.vault', $key, $actor ?? (string) $this->admin->id));
});

it('declares a generated secret the manifest validator accepts, and refuses one that is not a secret, or the wrong length', function (): void {
    $declared = [['key' => 'emergency_key', 'type' => 'secret', 'label' => 'Emergency key', 'description' => 'For.', 'generate' => 32]];
    $validator = app(ContributionsValidator::class);

    expect($validator->errors(['settings' => $declared], '1.0.0'))->toBe([])
        ->and(DeclaredSettings::group('vault', 'Vault', 'Keeps tokens.', '1.0.0', $declared)->setting('emergency_key')?->generates)->toBe(32);
    expect($validator->errors(['settings' => [['key' => 'k', 'type' => 'text', 'label' => 'K', 'description' => 'K.', 'generate' => 32]]], '1.0.0'))->not->toBe([]);
    expect($validator->errors(['settings' => [['key' => 'k', 'type' => 'secret', 'label' => 'K', 'description' => 'K.', 'generate' => 8]]], '1.0.0'))->not->toBe([]);
});

it('builds a generated secret from the contract only for a secret, of 16 to 128 characters', function (): void {
    expect(Setting::secret('k', 'K', 'K.', '1.11.0')->generates(64)->generates)->toBe(64);
    expect(fn () => Setting::text('k', 'K', 'K.', '1.11.0')->generates(64))->toThrow(InvalidArgumentException::class);
    expect(fn () => Setting::secret('k', 'K', 'K.', '1.11.0')->generates(15))->toThrow(InvalidArgumentException::class);
});

it('generates a key of the declared length, stores it encrypted, and answers it', function (): void {
    $key = ($this->generate)('emergency_key');

    $raw = DB::table('settings')->where('group_key', 'plugin.vault')->value('secrets');

    expect(strlen($key))->toBe(32)
        ->and(app(SecretStore::class)->secret('plugin.vault', 'emergency_key'))->toBe($key)
        ->and($raw)->not->toContain($key);
});

it('answers the key once: a second generation replaces it, and the settings page never shows it again', function (): void {
    $first = ($this->generate)('emergency_key');
    $second = ($this->generate)('emergency_key');

    expect($second)->not->toBe($first)
        ->and(app(SecretStore::class)->secret('plugin.vault', 'emergency_key'))->toBe($second);

    $this->actingAs($this->admin)->get('/admin/settings/plugin.vault')->assertOk()
        ->assertDontSee($second, escape: false)
        ->assertDontSee($first, escape: false);
});

it('answers the new key as JSON that is never cached', function (): void {
    $response = $this->actingAs($this->admin)->withSession(scConfirmed())->post('/admin/settings/plugin.vault/secrets/emergency_key/generate');

    $response->assertOk()
        ->assertJsonStructure(['secret'])
        ->assertHeader('Cache-Control', 'no-store, private');
    expect(strlen($response->json('secret')))->toBe(32);
});

it('refuses a secret that can’t be generated, or a person who may not change the group, writing nothing', function (): void {
    $writer = User::factory()->create()->assignRole('author');

    expect(fn () => ($this->generate)('api_key'))->toThrow(ValidationException::class);
    expect(fn () => ($this->generate)('emergency_key', (string) $writer->id))->toThrow(AuthorizationException::class);
    expect(app(SecretStore::class)->secret('plugin.vault', 'emergency_key'))->toBeNull();
});
