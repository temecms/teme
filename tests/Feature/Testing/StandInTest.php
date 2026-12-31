<?php

declare(strict_types=1);

use App\Domain\Plugins\Seams\PluginServices;
use Teme\Contracts\Figures\FiguresCache;
use Teme\Contracts\Figures\HasFigures;
use Teme\Contracts\Settings\SettingsReader;
use Teme\Testing\StandIn;

it('stands in for a contract Teme implements, answering what the test says (issue 820)', function (): void {
    $settings = StandIn::for(SettingsReader::class, [
        'int' => 3,
        'string' => fn (string $group, string $key): string => "{$group}.{$key}",
    ]);

    expect($settings)->toBeInstanceOf(SettingsReader::class)
        ->and($settings->int('general', 'x'))->toBe(3)
        ->and($settings->string('general', 'timezone'))->toBe('general.timezone')
        ->and(fn () => $settings->bool('general', 'x'))->toThrow(BadMethodCallException::class, 'bool');
});

it('stands in for every contract a plugin may be given', function (string $contract): void {
    expect(StandIn::for($contract))->toBeInstanceOf($contract);
})->with(PluginServices::OFFERED);

it('refuses a contract the plugin implements itself, and a method the contract doesn’t have', function (): void {
    expect(fn () => StandIn::for(HasFigures::class))->toThrow(InvalidArgumentException::class, 'Implement it yourself')
        ->and(fn () => StandIn::for(FiguresCache::class, ['empty' => true]))->toThrow(InvalidArgumentException::class, 'has no method empty()');
});
