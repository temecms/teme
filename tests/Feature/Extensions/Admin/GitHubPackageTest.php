<?php

declare(strict_types=1);

use App\Domain\Extensions\ExtensionKind;
use App\Domain\Extensions\Queries\GitHubPackage;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

/*
 * A plugin read from its address on GitHub (issue 1374): only GitHub is
 * asked, and what isn't a plugin for Teme is refused in words.
 */
beforeEach(fn () => Cache::flush());

it('reads an address however it was copied, and no other host', function (string $typed, ?string $address): void {
    expect(GitHubPackage::address($typed))->toBe($address);
})->with([
    ['https://github.com/acme/tips', 'https://github.com/acme/tips'],
    [' github.com/acme/tips.git ', 'https://github.com/acme/tips'],
    ['https://www.github.com/acme/tips/tree/main?tab=readme', 'https://github.com/acme/tips'],
    ['https://github.com/acme', null],
    ['https://github.com/acme/..', null],
    ['https://github.com.example.com/acme/tips', null],
    ['https://example.com/github.com/acme/tips', null],
    ['https://someone@github.com/acme/tips', null],
]);

it('takes the newest stable version, and what its files say', function (): void {
    Http::fake([
        'api.github.com/*' => Http::response([['name' => 'latest'], ['name' => 'v2.0.0-beta1'], ['name' => 'v1.9.0'], ['name' => 'v1.10.0']]),
        'raw.githubusercontent.com/acme/tips/v1.10.0/composer.json' => Http::response(['name' => 'acme/tips', 'type' => 'teme-plugin']),
        'raw.githubusercontent.com/acme/tips/v1.10.0/teme-plugin.json' => Http::response(['label' => 'Tip Jar', 'author' => ['name' => 'Acme'], 'capabilities' => ['content.read', 'not.known']]),
    ]);

    $read = app(GitHubPackage::class)->read('https://github.com/acme/tips', ExtensionKind::Plugin);

    expect($read['error'])->toBeNull()
        ->and($read['package'])->toMatchArray(['name' => 'acme/tips', 'label' => 'Tip Jar', 'author' => 'Acme', 'version' => '1.10.0'])
        ->and($read['package']['permissions'])->toHaveCount(1);
});

it('says why an address gives nothing to install', function (array $answers, string $why): void {
    Http::fake([...$answers, '*' => Http::response([], 404)]);

    expect(app(GitHubPackage::class)->read('https://github.com/acme/tips', ExtensionKind::Plugin))->toBe(['package' => null, 'error' => $why]);
})->with([
    'private or gone' => [[], 'Teme can’t read that address. Check it, or if it is private, add it under Advanced.'],
    'never released' => [['api.github.com/*' => fn () => Http::response([])], 'It has no released version yet, so there is nothing to install.'],
    'something else' => [['api.github.com/*' => fn () => Http::response([['name' => '1.0.0']]), 'raw.githubusercontent.com/*/composer.json' => fn () => Http::response(['name' => 'acme/tips', 'type' => 'library'])], 'That isn’t a plugin made for Teme.'],
]);

it('is only for someone who may install', function (): void {
    $this->seed(RoleSeeder::class);
    $editor = User::factory()->create()->assignRole('editor');

    $this->actingAs($editor)->get(route('plugins.add'))->assertForbidden();
    $this->actingAs($editor)->getJson(route('extensions.look-up', ['address' => 'https://github.com/acme/tips']))->assertForbidden();
});
