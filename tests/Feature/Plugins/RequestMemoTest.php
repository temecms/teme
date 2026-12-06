<?php

declare(strict_types=1);

use App\Domain\Plugins\Doors\PluginRequestMemo;
use App\Domain\Plugins\Seams\PluginServices;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Teme\Contracts\Support\RequestMemo;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->made = 0;
    $this->make = fn (): int => ++$this->made;
});

it('gives the same value for the same key within one request, making it once', function (): void {
    $memo = new PluginRequestMemo('one');

    expect($memo->remember('total', $this->make))->toBe(1)
        ->and($memo->remember('total', $this->make))->toBe(1)
        ->and($this->made)->toBe(1)
        ->and($memo->remember('other', $this->make))->toBe(2);
});

it('keeps a null answer, without making it again', function (): void {
    $memo = new PluginRequestMemo('one');
    $calls = 0;

    $memo->remember('nothing', function () use (&$calls): ?string {
        $calls++;

        return null;
    });

    expect($memo->remember('nothing', fn (): string => 'made again'))->toBeNull()
        ->and($calls)->toBe(1);
});

it('makes it again after a request is handled, and in a new scope as Octane and the queue worker start one', function (): void {
    Route::get('/_test/memo', fn (): string => 'ok');
    $memo = new PluginRequestMemo('one');

    $memo->remember('total', $this->make);
    $this->get('/_test/memo')->assertOk();

    expect($memo->remember('total', $this->make))->toBe(2);

    app()->forgetScopedInstances();

    expect($memo->remember('total', $this->make))->toBe(3);
});

it('makes it again in a queued job, and after the job ends', function (): void {
    $memo = new PluginRequestMemo('one');
    $memo->remember('total', fn (): string => 'request');

    dispatch(function (): void {
        app()->instance('memo-in-job', (new PluginRequestMemo('one'))->remember('total', fn (): string => 'job'));
    });

    expect(app('memo-in-job'))->toBe('job')
        ->and($memo->remember('total', fn (): string => 'after the job'))->toBe('after the job');
});

it('never shows one plugin another’s keys', function (): void {
    $one = new PluginRequestMemo('one');
    $two = new PluginRequestMemo('two');

    $one->remember('total', fn (): string => 'one’s');

    expect($two->remember('total', fn (): string => 'two’s'))->toBe('two’s')
        ->and($one->remember('total', fn (): string => 'made again'))->toBe('one’s');
});

it('offers every plugin its own memo, with no capability', function (): void {
    $doors = app(PluginServices::class)->for('tests/careful', 'careful', [], []);
    $doors[RequestMemo::class]->remember('total', fn (): string => 'careful’s');

    expect($doors[RequestMemo::class])->toBeInstanceOf(PluginRequestMemo::class)
        ->and(PluginServices::OFFERED)->toContain(RequestMemo::class)
        ->and((new PluginRequestMemo('hello'))->remember('total', fn (): string => 'hello’s'))->toBe('hello’s');
});
