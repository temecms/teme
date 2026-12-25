<?php

declare(strict_types=1);

use App\Domain\Design\Operations\ActivateTheme;
use App\Domain\Design\Operations\Input\ActivateThemeInput;
use App\Domain\Design\Operations\Input\SaveDesignDraftInput;
use App\Domain\Design\Operations\SaveDesignDraft;
use App\Domain\Menus\MenuWords;
use App\Domain\Menus\Operations\BindNavigationSlot;
use App\Domain\Menus\Operations\DeleteNavigation;
use App\Domain\Menus\Operations\Input\BindNavigationSlotInput;
use App\Domain\Menus\Operations\Input\DeleteNavigationInput;
use App\Domain\Settings\Models\SettingsGroupRecord;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Teme\Contracts\Settings\SettingsReader;
use Tests\Fixtures\Languages\Languages;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);

    // Cream shares Fixture Good's "primary" place, and has one of its own.
    $this->creamFolder = sys_get_temp_dir().'/teme-carried-'.getmypid().'-'.uniqid().'/cream';
    mkdir($this->creamFolder.'/views/templates', 0777, true);
    file_put_contents($this->creamFolder.'/views/templates/index.blade.php', '<x-teme::document><main id="main"></main></x-teme::document>');
    file_put_contents($this->creamFolder.'/teme-theme.json', (string) json_encode(pageManifest(['code' => 'cream', 'name' => 'Cream', 'navigations' => ['primary' => 'Top', 'social-links' => 'Links: social'], 'tokens' => ['base' => '#ffffff']])));
    config(['teme.theme_paths' => [base_path('tests/Fixtures/themes/good'), base_path('tests/Fixtures/themes/quiet'), $this->creamFolder]]);
    themeActivate('good');
    DB::table('settings')->where('group_key', 'design')->update(['version' => 1]);

    $this->admin = User::factory()->create()->assignRole('administrator');
    $this->bind = fn (string $theme, string $slot, ?string $menu, ?string $language = null): ?string => app(BindNavigationSlot::class)->execute(new BindNavigationSlotInput($theme, $slot, $menu, (string) $this->admin->id, $language));
    $this->shown = fn (string $theme, string $key): string => app(SettingsReader::class)->string("theme.{$theme}", $key);
    $this->switch = fn (string $theme): mixed => app(ActivateTheme::class)->execute(new ActivateThemeInput($theme, (string) $this->admin->id));
});

afterEach(function (): void {
    File::deleteDirectory(dirname($this->creamFolder));
});

it('brings the menu along to the place of the same name, and says which places have none', function (): void {
    $main = navCreate($this->admin);
    $footer = navCreate($this->admin, 'Footer');
    ($this->bind)('good', 'primary', $main->id);
    ($this->bind)('good', 'footer', $footer->id);

    $this->actingAs($this->admin)->post('/admin/themes/cream/activate')
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Cream is live. Your menu came along. 1 place has no menu yet: “Links: social”.']);

    expect(($this->shown)('cream', 'nav_primary'))->toBe($main->id)
        ->and(($this->shown)('cream', 'nav_social_links'))->toBe('')
        // The theme left behind keeps its own, for the way back.
        ->and(($this->shown)('good', 'nav_primary'))->toBe($main->id)
        ->and(($this->shown)('good', 'nav_footer'))->toBe($footer->id);
});

it('never replaces a menu chosen for the new theme', function (): void {
    ($this->bind)('good', 'primary', navCreate($this->admin)->id);
    $own = navCreate($this->admin, 'Own');
    ($this->bind)('cream', 'primary', $own->id);

    ($this->switch)('cream');

    expect(($this->shown)('cream', 'nav_primary'))->toBe($own->id);
});

it('leaves a place empty that someone emptied on purpose, on the way out and on the way back', function (): void {
    $main = navCreate($this->admin);
    ($this->bind)('good', 'primary', $main->id);
    ($this->switch)('cream');
    ($this->bind)('cream', 'primary', null);

    ($this->switch)('good');
    ($this->switch)('cream');

    expect(($this->shown)('cream', 'nav_primary'))->toBe('')
        ->and(($this->shown)('good', 'nav_primary'))->toBe($main->id);
});

it('shows the menus in a preview, and does not refill a place emptied there', function (): void {
    $main = navCreate($this->admin);
    ($this->bind)('good', 'primary', $main->id);

    $this->actingAs($this->admin)->post('/admin/themes/cream/preview')->assertSessionHasNoErrors();
    expect(SettingsGroupRecord::query()->find('theme.cream')?->draft_values)->toBe(['nav_primary' => $main->id])
        ->and(($this->shown)('cream', 'nav_primary'))->toBe('');

    app(SaveDesignDraft::class)->execute(new SaveDesignDraftInput(['theme.cream' => ['nav_primary' => '']], (string) $this->admin->id));
    ($this->switch)('cream');

    expect(($this->shown)('cream', 'nav_primary'))->toBe('');
});

it('takes the menus away again when the preview is stopped', function (): void {
    ($this->bind)('good', 'primary', navCreate($this->admin)->id);

    $this->actingAs($this->admin)->post('/admin/themes/cream/preview');
    $this->actingAs($this->admin)->delete('/admin/themes/cream/preview');

    expect(SettingsGroupRecord::query()->find('theme.cream'))->toBeNull();
});

it('carries nothing for a menu since deleted, or for a theme with no menu places', function (): void {
    $main = navCreate($this->admin);
    ($this->bind)('good', 'primary', $main->id);
    app(DeleteNavigation::class)->execute(new DeleteNavigationInput($main->id, (string) $this->admin->id));

    ($this->switch)('cream');
    expect(($this->shown)('cream', 'nav_primary'))->toBe('');

    ($this->switch)('quiet');
    expect(SettingsGroupRecord::query()->find('theme.quiet'))->toBeNull();
});

it('brings each language\'s menu along with the main one', function (): void {
    siteSetLanguage($this->admin, 'en-GB');
    Languages::set(['fr']);
    $main = navCreate($this->admin);
    $french = navCreate($this->admin, 'Principal');
    ($this->bind)('good', 'primary', $main->id);
    ($this->bind)('good', 'primary', $french->id, 'fr');

    ($this->switch)('cream');

    expect(SettingsGroupRecord::query()->find('theme.cream')?->translations)->toBe(['fr' => ['nav_primary' => $french->id]]);
});

it('leaves the languages alone where the new theme shows another menu', function (): void {
    siteSetLanguage($this->admin, 'en-GB');
    Languages::set(['fr']);
    ($this->bind)('good', 'primary', navCreate($this->admin)->id);
    ($this->bind)('good', 'primary', navCreate($this->admin, 'Principal')->id, 'fr');
    ($this->bind)('cream', 'primary', navCreate($this->admin, 'Own')->id);

    ($this->switch)('cream');

    expect(SettingsGroupRecord::query()->find('theme.cream')?->translations)->toBeNull();
});

it('says what became of the menus', function (int $carried, array $empty, string $words): void {
    expect(MenuWords::switched($carried, $empty))->toBe($words);
})->with([
    'nothing to say' => [0, [], ''],
    'one came' => [1, [], 'Your menu came along.'],
    'some came, some empty' => [2, ['Footer: our network', 'Social links'], 'Your menus came along. 2 places have no menu yet: “Footer: our network” and “Social links”.'],
    'three empty' => [0, ['A', 'B', 'C'], '3 places have no menu yet: “A”, “B” and “C”.'],
]);
