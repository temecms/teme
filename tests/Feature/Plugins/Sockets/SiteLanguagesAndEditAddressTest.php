<?php

declare(strict_types=1);

use App\Domain\Languages\Operations\AddSiteLanguage;
use App\Domain\Languages\Operations\Input\AddSiteLanguageInput;
use App\Domain\Plugins\Seams\PluginServices;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Teme\Contracts\Site\SiteInfo;
use Teme\Contracts\Site\SiteLanguage;
use Tests\Feature\ManageApi\ManageApiFixture;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
    $this->admin = User::factory()->create()->assignRole('administrator');
    $this->site = fn (): SiteInfo => app(PluginServices::class)->for('tests/hub', 'hub', [], [])[SiteInfo::class];
    $add = function (string $tag, bool $shown, int $version): void {
        scElevated(fn (): mixed => app(AddSiteLanguage::class)->execute(new AddSiteLanguageInput($tag, strtolower($tag), $shown, $version, (string) $this->admin->id)));
    };
    $add('pt-BR', true, 0);
    $add('ar', false, 1);
});

it('lists every language of the site, the default first (issue 1214)', function (): void {
    $default = ($this->site)()->language();

    expect(array_map(fn (SiteLanguage $language): array => [$language->tag, $language->name, $language->default, $language->shown, $language->rightToLeft], ($this->site)()->languages()))->toBe([
        [$default, config("languages.{$default}.label"), true, true, false],
        ['pt-BR', config('languages.pt-BR.label'), false, true, false],
        ['ar', 'Arabic', false, false, true],
    ])->and(($this->site)()->languages()[2]->nativeName)->toBe('العربية');
});

it('answers the same languages on the management API, with site.read', function (): void {
    ManageApiFixture::on();
    $headers = ManageApiFixture::headers(ManageApiFixture::key($this->admin, ['site.read']));

    $languages = $this->getJson('/api/manage/v1/languages', $headers)->assertOk()->json('data');

    expect(array_column($languages, 'tag'))->toBe([($this->site)()->language(), 'pt-BR', 'ar'])
        ->and($languages[2])->toBe(['tag' => 'ar', 'name' => 'Arabic', 'native_name' => 'العربية', 'default' => false, 'shown' => false, 'right_to_left' => true]);

    $without = ManageApiFixture::headers(ManageApiFixture::key($this->admin, ['media.write'], name: 'Media only'));
    $this->getJson('/api/manage/v1/languages', $without)->assertStatus(403);
});

it('gives the address where an item is edited (issue 1302)', function (): void {
    $address = ($this->site)()->editAddress('01k5z0f1ed00000000000000pt');

    expect($address)->toBe(route('content.edit', ['content' => '01k5z0f1ed00000000000000pt']))
        ->and($address)->toStartWith(($this->site)()->address());
});
