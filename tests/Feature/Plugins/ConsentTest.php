<?php

declare(strict_types=1);

use App\Domain\Plugins\Consent;
use App\Domain\Plugins\Manifest;
use Tests\Fixtures\Plugins\PluginFixtures;

beforeEach(function (): void {
    $this->asks = fn (array $capabilities, array $hosts = [], array $hooks = ['ContentPublished']): Manifest => new Manifest([...PluginFixtures::manifest('widened'), 'capabilities' => $capabilities, 'hosts' => $hosts, 'hooks' => $hooks]);
    $this->agreed = ['capabilities' => ['content.read', 'http'], 'hosts' => ['api.example.com', '*.cdn.example.com'], 'hooks' => ['ContentPublished']];
});

it('covers what was agreed, and a host under an agreed wildcard', function (array $capabilities, array $hosts, array $hooks): void {
    expect(Consent::covers($this->agreed, ($this->asks)($capabilities, $hosts, $hooks)))->toBeTrue();
})->with([
    'the same' => [['content.read', 'http'], ['api.example.com', '*.cdn.example.com'], ['ContentPublished']],
    'less' => [['content.read'], [], ['ContentPublished']],
    'a host under the wildcard' => [['http'], ['eu.cdn.example.com'], []],
    'a new hook that needs nothing new' => [['content.read'], [], ['ContentPublished', 'ContentTrashed']],
]);

it('doesn’t cover a new capability, a new host, or a wildcard over an agreed host', function (array $capabilities, array $hosts): void {
    expect(Consent::covers($this->agreed, ($this->asks)($capabilities, $hosts)))->toBeFalse();
})->with([
    'a new capability' => [['content.read', 'http', 'media.read'], ['api.example.com']],
    'a new host' => [['http'], ['api.example.org']],
    'a wildcard over an agreed host' => [['http'], ['*.example.com']],
]);

it('lists what an update adds', function (): void {
    $added = Consent::added($this->agreed, ($this->asks)(['content.read', 'http', 'media.read'], ['api.example.com', 'eu.cdn.example.com', '*.example.com', 'api.example.org']));

    expect($added)->toBe(['capabilities' => ['media.read'], 'hosts' => ['*.example.com', 'api.example.org'], 'routes' => []])
        ->and(Consent::added($this->agreed, ($this->asks)(['content.read'])))->toBe(['capabilities' => [], 'hosts' => [], 'routes' => []]);
});

it('widens an agreement to all a new version asks for, whatever it declares, and still covers the version before (issue 2040)', function (): void {
    $folders = glob(dirname(PluginFixtures::path('widened')).'/*/teme-plugin.json') ?: [];
    $needed = 0;

    foreach ($folders as $file) {
        $raw = json_decode((string) file_get_contents($file), true);

        if (! is_array($raw)) {
            continue;
        }

        $new = new Manifest($raw);
        $needed += Consent::covers([], $new) ? 0 : 1;
        $widened = Consent::widened($this->agreed, $new);

        expect(Consent::covers($widened, $new))->toBeTrue($file)
            ->and(Consent::added($widened, $new))->toBe(['capabilities' => [], 'hosts' => [], 'routes' => []], $file)
            ->and(Consent::covers($widened, ($this->asks)(['content.read', 'http'], ['api.example.com', 'eu.cdn.example.com'])))->toBeTrue($file)
            // Twice changes nothing more.
            ->and(Consent::widened($widened, $new))->toEqual($widened);
    }

    expect($needed)->toBeGreaterThan(20);
});

it('asks again when a plugin raises the file limit its downloads may hold', function (): void {
    $manifest = fn (?int $bytes): Manifest => new Manifest([
        ...PluginFixtures::manifest('widened'),
        'capabilities' => ['content.read', 'http'],
        'hosts' => ['api.example.com', '*.cdn.example.com'],
        'hooks' => ['ContentPublished'],
        ...($bytes === null ? [] : ['contributes' => [...(PluginFixtures::manifest('widened')['contributes'] ?? []), 'downloads' => ['maxBytes' => $bytes]]]),
    ]);
    $agreed = [...$this->agreed, 'downloads' => ['maxBytes' => 16_777_216]];

    expect(Consent::covers($agreed, $manifest(16_777_216)))->toBeTrue()
        ->and(Consent::covers($agreed, $manifest(8_388_608)))->toBeTrue()
        ->and(Consent::covers($agreed, $manifest(52_428_800)))->toBeFalse()
        // And says so, so Plugins offers to review the access, not to run database changes (issue 1496).
        ->and(Consent::added($agreed, $manifest(52_428_800))['capabilities'])->toBe(['http'])
        ->and(Consent::added($agreed, $manifest(16_777_216))['capabilities'])->toBe([]);
});
