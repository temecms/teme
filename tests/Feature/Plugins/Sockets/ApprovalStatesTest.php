<?php

declare(strict_types=1);

use App\Domain\Plugins\Doors\PluginDoors;
use App\Domain\Site\Insertions\Scripts\ApprovedScripts;
use App\Domain\Site\Insertions\Scripts\PluginScript;
use App\Domain\Site\Insertions\Websites\PluginWebsite;
use App\Domain\Site\Insertions\Websites\PluginWebsites;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Teme\Contracts\Insertions\ApprovalStates;
use Teme\Contracts\Insertions\WebsiteSuggestions;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
    $this->doors = fn (array $capabilities = ['pages.insert'], string $code = 'billboard'): array => app(PluginDoors::class)->for("tests/{$code}", $code, $capabilities, []);

    foreach (['ads.example.com' => 'allowed', '*.adnet.example' => 'allowed', 'new.example.com' => 'waiting', 'no.example.com' => 'refused'] as $host => $state) {
        PluginWebsite::query()->create(['plugin_code' => 'billboard', 'kind' => 'script', 'host' => $host, 'state' => $state, 'source' => 'person', 'requested_at' => now()]);
    }
    PluginWebsites::forget();
});

it('says what became of a website the plugin asked for, by name or under an allowed wildcard (issue 1866)', function (string $kind, string $host, ?string $state): void {
    expect(($this->doors)()[ApprovalStates::class]->website($kind, $host))->toBe($state);
})->with([
    'allowed' => ['script', 'ads.example.com', ApprovalStates::ALLOWED],
    'allowed, in capitals' => ['script', 'ADS.Example.com', ApprovalStates::ALLOWED],
    'under a wildcard' => ['script', 'eu.adnet.example', ApprovalStates::ALLOWED],
    'the wildcard itself, as it was asked for' => ['script', '*.adnet.example', ApprovalStates::ALLOWED],
    'waiting' => ['script', 'new.example.com', ApprovalStates::WAITING],
    'refused' => ['script', 'no.example.com', ApprovalStates::REFUSED],
    'another kind' => ['frame', 'ads.example.com', null],
    'never asked for' => ['script', 'other.example.com', null],
]);

it('says what became of an inline script, by its exact text', function (): void {
    foreach (['one()' => PluginScript::APPROVED, 'two()' => PluginScript::WAITING, 'three()' => PluginScript::REFUSED] as $script => $state) {
        PluginScript::query()->create(['plugin_code' => 'billboard', 'name' => $script, 'hash' => ApprovedScripts::hash($script), 'script' => $script, 'state' => $state, 'consent' => 'necessary', 'requested_at' => now()]);
    }

    $states = ($this->doors)()[ApprovalStates::class];

    expect(array_map($states->script(...), ['one()', 'two()', 'three()', 'one();']))->toBe([ApprovalStates::ALLOWED, ApprovalStates::WAITING, ApprovalStates::REFUSED, null]);
});

it('tells a plugin nothing of another plugin’s', function (): void {
    expect(($this->doors)(code: 'placard')[ApprovalStates::class]->website('script', 'ads.example.com'))->toBeNull();
});

it('is offered with content.insert or pages.insert, and without them not at all', function (): void {
    expect(($this->doors)(['content.insert']))->toHaveKey(ApprovalStates::class)
        ->and(($this->doors)(['pages.insert']))->toHaveKeys([ApprovalStates::class, WebsiteSuggestions::class])
        ->and(($this->doors)(['content.read']))->not->toHaveKey(ApprovalStates::class);
});
