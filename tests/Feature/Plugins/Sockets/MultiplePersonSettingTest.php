<?php

declare(strict_types=1);

use App\Domain\Plugins\Contributions\ContributionsValidator;
use App\Domain\Plugins\Contributions\DeclaredSettings;
use App\Domain\Settings\Operations\Input\UpdateSettingsInput;
use App\Domain\Settings\Operations\UpdateSettings;
use App\Domain\Settings\SettingsRegistry;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;
use Teme\Contracts\Settings\Setting;
use Teme\Contracts\Settings\SettingsReader;
use Teme\Contracts\Settings\SettingType;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
    $this->admin = User::factory()->create()->assignRole('administrator');
    $declared = [
        ['key' => 'authors', 'type' => 'person', 'label' => 'Authors', 'description' => 'Who the digest rotates through.', 'multiple' => true],
        ['key' => 'editor', 'type' => 'person', 'label' => 'Editor', 'description' => 'Who to ask.'],
    ];
    app(SettingsRegistry::class)->group(DeclaredSettings::group('courier', 'Courier', 'Sends a digest.', '1.0.0', $declared), 'tests/courier');

    $this->save = fn (array $values) => app(UpdateSettings::class)
        ->execute(new UpdateSettingsInput('plugin.courier', $values, [], [], 0, (string) $this->admin->id));
});

it('declares a several-person setting the manifest validator accepts', function (): void {
    $declared = [
        ['key' => 'authors', 'type' => 'person', 'label' => 'Authors', 'description' => 'Who the digest rotates through.', 'multiple' => true],
    ];
    $group = DeclaredSettings::group('courier', 'Courier', 'Sends a digest.', '1.0.0', $declared);

    expect(app(ContributionsValidator::class)->errors(['settings' => $declared], '1.0.0'))->toBe([])
        ->and($group->setting('authors')?->type)->toBe(SettingType::Person)
        ->and($group->setting('authors')?->multiple)->toBeTrue()
        ->and($group->setting('authors')?->default)->toBe([]);
});

it('builds a several-person setting from the contract, and keeps a single one as it was', function (): void {
    $many = Setting::person('authors', 'Authors', 'Who.', '1.0.0', multiple: true);
    $one = Setting::person('editor', 'Editor', 'Who.', '1.0.0');

    expect($many->multiple)->toBeTrue()
        ->and($many->default)->toBe([])
        ->and($one->multiple)->toBeFalse()
        ->and($one->default)->toBe('');
});

it('stores several chosen people in the order chosen, without repeats, and reads them back as a list', function (): void {
    $first = User::factory()->create()->assignRole('author');
    $second = User::factory()->create()->assignRole('author');

    ($this->save)(['authors' => [(string) $second->id, (string) $first->id, (string) $second->id], 'editor' => (string) $first->id]);

    expect(app(SettingsReader::class)->stringList('plugin.courier', 'authors'))->toBe([(string) $second->id, (string) $first->id]);
});

it('draws a several-person setting as a choice of the people who may write', function (): void {
    $writer = User::factory()->create(['name' => 'Wren Writer'])->assignRole('author');

    $this->actingAs($this->admin)->get('/admin/settings/plugin.courier')->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('settings/group')
            ->where('fields.0.type', 'person')
            ->where('fields.0.multiple', true)
            ->where('fields.0.people', fn ($people): bool => collect($people)->pluck('value')->contains((string) $writer->id))
            ->where('fields.1.multiple', false));
});

it('drops an account that is gone from the list the form shows, and says how many', function (): void {
    $writer = User::factory()->create()->assignRole('author');
    DB::table('settings')->insert([
        'group_key' => 'plugin.courier',
        'overrides' => json_encode(['authors' => [(string) $writer->id, '999999']]),
        'version' => 1,
        'updated_at' => now(),
    ]);

    $this->actingAs($this->admin)->get('/admin/settings/plugin.courier')->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('settings/group')
            ->where('values.authors', [(string) $writer->id])
            ->where('fields.0.removed', 1));
});

it('refuses an account that can’t write, or has none, writing nothing', function (Closure $pick): void {
    expect(fn () => ($this->save)(['authors' => $pick()]))->toThrow(ValidationException::class);
    expect(DB::table('settings')->where('group_key', 'plugin.courier')->exists())->toBeFalse();
})->with([
    'someone with no role' => [fn (): array => [(string) User::factory()->create()->id]],
    'an account with no person' => [fn (): array => ['999999']],
    'one of several who can’t write' => [fn (): array => [
        (string) User::factory()->create()->assignRole('author')->id,
        (string) User::factory()->create()->id,
    ]],
    'a single account for a list' => [fn (): string => (string) User::factory()->create()->assignRole('author')->id],
]);
