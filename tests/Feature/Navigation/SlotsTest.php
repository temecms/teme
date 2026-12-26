<?php

declare(strict_types=1);

use App\Domain\Menus\Operations\BindNavigationSlot;
use App\Domain\Menus\Operations\DeleteNavigation;
use App\Domain\Menus\Operations\Input\BindNavigationSlotInput;
use App\Domain\Menus\Operations\Input\DeleteNavigationInput;
use App\Domain\Menus\ThemeSlotSettings;
use App\Domain\Settings\Models\SettingsGroupRecord;
use App\Domain\Themes\ThemeRegistry;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\Fixtures\Languages\Languages;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
    config(['teme.theme_paths' => [base_path('tests/Fixtures/themes/good')]]);
    themeActivate('good');
    $this->editor = User::factory()->create()->assignRole('editor');
});

it('binds a menu to a slot the theme declares', function (): void {
    $nav = navCreate($this->editor);

    app(BindNavigationSlot::class)->execute(new BindNavigationSlotInput('good', 'primary', $nav->id, (string) $this->editor->id));

    expect(app(ThemeSlotSettings::class)->bound(app(ThemeRegistry::class)->find('good')))->toBe(['primary' => $nav->id, 'footer' => null]);
});

it('refuses a slot the theme does not declare', function (): void {
    $nav = navCreate($this->editor);

    expect(fn () => app(BindNavigationSlot::class)->execute(new BindNavigationSlotInput('good', 'sidebar', $nav->id, (string) $this->editor->id)))
        ->toThrow(ValidationException::class);
});

it('clears the slot when its menu is deleted', function (): void {
    $nav = navCreate($this->editor);
    app(BindNavigationSlot::class)->execute(new BindNavigationSlotInput('good', 'primary', $nav->id, (string) $this->editor->id));

    app(DeleteNavigation::class)->execute(new DeleteNavigationInput($nav->id, (string) $this->editor->id));

    expect(app(ThemeSlotSettings::class)->bound(app(ThemeRegistry::class)->find('good'))['primary'])->toBeNull();
});

it('writes nothing when the person may do neither', function (): void {
    $nav = navCreate($this->editor);
    $author = User::factory()->create()->assignRole('author');

    expect(fn () => app(BindNavigationSlot::class)->execute(new BindNavigationSlotInput('good', 'primary', $nav->id, (string) $author->id)))
        ->toThrow(AuthorizationException::class);
    expect(app(ThemeSlotSettings::class)->bound(app(ThemeRegistry::class)->find('good'))['primary'])->toBeNull();
});

it('shows the default language’s menu again where a deleted menu was chosen for another language (issue 1519)', function (): void {
    Languages::set(['fr']);
    $main = navCreate($this->editor);
    $french = navCreate($this->editor, 'Principal');
    $bind = fn (string $id, ?string $language = null): mixed => app(BindNavigationSlot::class)->execute(new BindNavigationSlotInput('good', 'primary', $id, (string) $this->editor->id, $language));
    $bind($main->id);
    $bind($french->id, 'fr');
    $chosen = fn (): ?string => SettingsGroupRecord::query()->find(ThemeSlotSettings::groupKey('good'))->translations['fr'][ThemeSlotSettings::settingKey('primary')] ?? null;
    expect($chosen())->toBe($french->id);

    app(DeleteNavigation::class)->execute(new DeleteNavigationInput($french->id, (string) $this->editor->id));

    expect($chosen())->toBeNull()
        ->and(app(ThemeSlotSettings::class)->bound(app(ThemeRegistry::class)->find('good'))['primary'])->toBe($main->id);
});
