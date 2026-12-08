<?php

declare(strict_types=1);

use App\Domain\Hooks\HookDispatcher;
use App\Domain\Plugins\LoadedPlugins;
use App\Domain\Plugins\Models\PluginRecord;
use App\Domain\Plugins\PluginLoader;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Teme\Contracts\Hooks\HookRefused;
use Teme\Contracts\Hooks\HookSender;
use Teme\Contracts\Hooks\PluginHookEvent;
use Tests\Fixtures\Plugins\Overhear\OverhearPlugin;
use Tests\Fixtures\Plugins\PluginFixtures;
use Tests\Fixtures\Plugins\Relay\Hooks\ArticleTitle;
use Tests\Fixtures\Plugins\Relay\Hooks\ArticleWritten;
use Tests\Fixtures\Plugins\Relay\Hooks\PromptModules;

uses(RefreshDatabase::class);

/*
 * A plugin holding hooks.listen-plugins hears every plugin's declared
 * notifications with on('plugin:*'), never a transform or a collect.
 */
beforeEach(function (): void {
    PluginFixtures::loadFromOriginal('relay');
    PluginFixtures::loadFromOriginal('overhear');
    PluginFixtures::use('relay', 'overhear');

    foreach (['relay', 'overhear'] as $folder) {
        $manifest = PluginFixtures::manifest($folder);
        PluginRecord::factory()->enabled()->create(['name' => $manifest['name'], 'code' => $manifest['code'], 'version' => $manifest['version'], 'consent' => PluginFixtures::agreed($manifest)]);
    }

    app(PluginLoader::class)->load();

    $this->sender = app(LoadedPlugins::class)->running()['tests/relay']->hooks;
    $this->overhear = app(LoadedPlugins::class)->running()['tests/overhear'];

    expect($this->sender)->toBeInstanceOf(HookSender::class)
        ->and($this->overhear)->toBeInstanceOf(OverhearPlugin::class);
});

afterEach(fn () => PluginFixtures::forget());

it('hears another plugin’s declared notification with its payload', function (): void {
    $this->sender->notify(new ArticleWritten('Lisbon in a day'));

    expect($this->overhear->heard)->toHaveCount(1)
        ->and($this->overhear->heard[0])->toEqual(new PluginHookEvent('relay', 'ArticleWritten', ['title' => 'Lisbon in a day']));
});

it('hears it only after the commit, and never when it rolls back', function (): void {
    DB::transaction(function (): void {
        $this->sender->notify(new ArticleWritten('Kept'));

        expect($this->overhear->heard)->toBe([]);
    });

    try {
        DB::transaction(function (): void {
            $this->sender->notify(new ArticleWritten('Rolled back'));

            throw new RuntimeException('Undo.');
        });
    } catch (RuntimeException) {
    }

    expect(array_map(fn (PluginHookEvent $event): mixed => $event->payload['title'], $this->overhear->heard))->toBe(['Kept']);
});

it('never hears a transform or a collect', function (): void {
    $this->sender->transform(new ArticleTitle('Lisbon in a day'));
    $this->sender->collect(new PromptModules('travel'));

    expect($this->overhear->heard)->toBe([]);
});

it('refuses on(plugin:*) to a plugin without the capability', function (): void {
    $without = app(HookDispatcher::class)->subscriber('tests/plain', [], null);

    expect(fn () => $without->on('plugin:*', fn () => null))->toThrow(HookRefused::class, 'without asking for hooks.listen-plugins');

    $with = app(HookDispatcher::class)->subscriber('tests/loud', ['hooks.listen-plugins'], null);

    expect($with->on('plugin:*', fn () => null)->id)->toStartWith('tests/loud#PluginHookEvent#');
});

it('refuses on(plugin:*) to a plugin that doesn’t list PluginHookEvent under hooks', function (): void {
    $unlisted = app(HookDispatcher::class)->subscriber('tests/plain', ['hooks.listen-plugins'], ['ContentSaved']);

    expect(fn () => $unlisted->on('plugin:*', fn () => null))->toThrow(HookRefused::class, 'doesn’t list under hooks');
});
