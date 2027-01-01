<?php

declare(strict_types=1);

use App\Domain\Design\Operations\ChangeBrandColour;
use App\Domain\Design\Operations\Input\ChangeBrandColourInput;
use App\Domain\Design\Operations\Input\PublishDesignInput;
use App\Domain\Design\Operations\Input\SaveDesignDraftInput;
use App\Domain\Design\Operations\PublishDesign;
use App\Domain\Design\Operations\SaveDesignDraft;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

/*
 * The brand colour is read against the background of the style the theme is
 * drawn in, where the theme draws its accent in it (issue 1517).
 */
beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
    $this->folder = sys_get_temp_dir().'/teme-brandstyle-'.getmypid().'-'.uniqid().'/skinned';
    mkdir($this->folder.'/views/templates', 0777, true);
    file_put_contents($this->folder.'/views/templates/index.blade.php', '<x-teme::document><main id="main"></main></x-teme::document>');
    file_put_contents($this->folder.'/teme-theme.json', (string) json_encode(pageManifest([
        'code' => 'skinned',
        'name' => 'Skinned',
        'tokens' => ['base' => '#ffffff', 'accent' => '#b3261e'],
        'styles' => [
            'classic' => ['label' => 'Classic'],
            'night' => ['label' => 'Night', 'tokens' => ['base' => '#111111']],
        ],
        'settings' => [
            ['key' => 'use_brand_colour', 'type' => 'boolean', 'label' => 'Use the brand colour', 'fieldset' => 'site', 'default' => false],
        ],
    ])));
    config(['teme.theme_paths' => [$this->folder]]);
    themeActivate('skinned');
    $this->admin = User::factory()->create()->assignRole('administrator');
    $this->save = fn (array $groups) => fn () => app(SaveDesignDraft::class)->execute(new SaveDesignDraftInput($groups, (string) $this->admin->id));
    $this->colour = function (string $colour): void {
        app(ChangeBrandColour::class)->execute(new ChangeBrandColourInput($colour, (int) DB::table('settings')->where('group_key', 'design')->value('version'), (string) $this->admin->id));
    };
});

afterEach(fn () => File::deleteDirectory(dirname($this->folder)));

it('refuses a style the brand colour can’t be read on, under the style’s own field', function (): void {
    ($this->colour)('#0b5394');
    ($this->save)(['theme.skinned' => ['use_brand_colour' => true]])();

    expect(($this->save)(['theme.skinned' => ['style' => 'night']]))->toThrow(function (ValidationException $refused): void {
        expect(array_keys($refused->errors()))->toBe(['groups.theme.skinned.style'])
            ->and($refused->errors()['groups.theme.skinned.style'][0])->toStartWith('The brand colour reaches only');
    });
});

it('takes the style while the theme keeps its own accent, and refuses the brand colour in it afterwards', function (): void {
    ($this->colour)('#0b5394');
    ($this->save)(['theme.skinned' => ['style' => 'night']])();

    expect(($this->save)(['theme.skinned' => ['use_brand_colour' => true]]))->toThrow(ValidationException::class, 'The brand colour reaches only');
});

it('reads a new brand colour against the live style, on General too', function (): void {
    ($this->save)(['theme.skinned' => ['style' => 'night', 'use_brand_colour' => true]])();
    app(PublishDesign::class)->execute(new PublishDesignInput((string) $this->admin->id));

    expect(fn () => ($this->colour)('#0b5394'))->toThrow(ValidationException::class, 'The brand colour reaches only');

    // A light one, which the theme's own white would refuse, reads well here.
    ($this->colour)('#ffcc00');
    $this->actingAs($this->admin)->get('/admin/settings/general')
        ->assertInertia(fn (Assert $page) => $page->where('brandColour.value', '#ffcc00')->where('brandColour.bases.light', '#111111'));
});

it('reads it against the style being previewed as well', function (): void {
    ($this->save)(['theme.skinned' => ['style' => 'night', 'use_brand_colour' => true]])();

    expect(fn () => ($this->colour)('#0b5394'))->toThrow(ValidationException::class, 'With Skinned, being previewed in Themes');
});
