<?php

declare(strict_types=1);

use App\Domain\Languages\Operations\AddSiteLanguage;
use App\Domain\Languages\Operations\Input\AddSiteLanguageInput;
use App\Domain\Plugins\Seams\PluginServices;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Teme\Contracts\Site\SiteInfo;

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

it('gives the address where an item is edited (issue 1302)', function (): void {
    $address = ($this->site)()->editAddress('01k5z0f1ed00000000000000pt');

    expect($address)->toBe(route('content.edit', ['content' => '01k5z0f1ed00000000000000pt']))
        ->and($address)->toStartWith(($this->site)()->address());
});
