<?php

declare(strict_types=1);

use App\Domain\Plugins\Area\AreaForms;
use App\Domain\Plugins\Area\AreaValidator;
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

// A time of day, such as a publishing window's start, stored as HH:MM (issue 861).

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
    $this->admin = User::factory()->create()->assignRole('administrator');
    $declared = [
        ['key' => 'opens', 'type' => 'time', 'label' => 'Window opens', 'description' => 'When the window opens, in the site’s time zone.'],
    ];
    app(SettingsRegistry::class)->group(DeclaredSettings::group('courier', 'Courier', 'Sends a digest.', '1.0.0', $declared), 'tests/courier');

    $this->save = fn (array $values) => app(UpdateSettings::class)
        ->execute(new UpdateSettingsInput('plugin.courier', $values, [], [], 0, (string) $this->admin->id));
});

it('declares a time setting the manifest validator accepts, and builds it empty', function (): void {
    $declared = [['key' => 'opens', 'type' => 'time', 'label' => 'Window opens', 'description' => 'When.']];
    $group = DeclaredSettings::group('courier', 'Courier', 'Sends a digest.', '1.0.0', $declared);

    expect(app(ContributionsValidator::class)->errors(['settings' => $declared], '1.0.0'))->toBe([])
        ->and($group->setting('opens')?->type)->toBe(SettingType::Time)
        ->and(Setting::time('opens', 'Opens', 'When.', '1.11.0')->default)->toBe('');
});

it('draws a time setting with the browser’s time picker', function (): void {
    $this->actingAs($this->admin)->get('/admin/settings/plugin.courier')->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('settings/group')->where('fields.0.type', 'time'));
});

it('stores a time as HH:MM and reads it back', function (): void {
    ($this->save)(['opens' => '09:30']);

    expect(app(SettingsReader::class)->string('plugin.courier', 'opens'))->toBe('09:30');
});

it('refuses a time that isn’t HH:MM in 24-hour time, writing nothing', function (string $time): void {
    expect(fn () => ($this->save)(['opens' => $time]))->toThrow(ValidationException::class);
    expect(DB::table('settings')->where('group_key', 'plugin.courier')->exists())->toBeFalse();
})->with(['twenty-five hundred' => ['25:00'], 'no minutes' => ['9'], 'a quarter past three in pm' => ['3:15 PM'], 'seconds' => ['09:30:00']]);

it('accepts and refuses a time of day in a plugin’s area field the same way', function (): void {
    // The field as DeclaredArea gives it: every key present, as AreaForms reads it.
    $field = ['key' => 'opens', 'type' => 'time', 'label' => 'Window opens', 'description' => '', 'required' => false, 'maxLength' => null, 'min' => null, 'max' => null, 'options' => [], 'default' => null, 'visibleWhen' => [], 'scripts' => false, 'taxonomy' => null, 'storeAs' => null, 'choices' => null, 'fields' => [], 'minItems' => 0, 'maxItems' => 20, 'itemLabel' => '', 'itemTitle' => null];

    expect(app(AreaValidator::class)->fieldErrors(['key' => 'opens', 'type' => 'time', 'label' => 'Window opens'], [], true))->toBe([])
        ->and(AreaForms::validated([$field], ['opens' => '09:30']))->toBe(['opens' => '09:30']);

    expect(fn () => AreaForms::validated([$field], ['opens' => '25:00']))->toThrow(ValidationException::class);
});
