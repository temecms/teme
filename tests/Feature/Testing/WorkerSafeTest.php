<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\AssertionFailedError;
use Teme\Testing\InteractsWithTeme;
use Tests\Fixtures\Plugins\Hoarder\Hoarder;
use Tests\Fixtures\Plugins\PluginFixtures;

uses(RefreshDatabase::class, InteractsWithTeme::class);

/*
 * Issue 946: assertWorkerSafe() runs many requests through the one booted
 * application, A, B and an anonymous reader taking turns, and fails on the
 * check that broke.
 */
beforeEach(function (): void {
    config(['teme.version' => PluginFixtures::TEME, 'teme.theme_paths' => []]);
    themeActivate('default');
    $this->article = (string) parse_url((string) $this->publish('Harbour notes')->url, PHP_URL_PATH);
});

afterEach(function (): void {
    if (class_exists(Hoarder::class, false)) {
        Hoarder::$pages = [];
    }

    PluginFixtures::forget();
});

/**
 * What assertWorkerSafe() failed with, or null when it passed.
 */
function workerSafeFailure(Closure $check): ?string
{
    try {
        $check();
    } catch (AssertionFailedError $failure) {
        return $failure->getMessage();
    }

    return null;
}

it('fails the people check for a plugin that keeps the last person in a property', function (): void {
    $this->plugin(PluginFixtures::path('rememberer'))->enable();

    $failure = workerSafeFailure(fn () => $this->assertWorkerSafe(['/', $this->article], requests: 30, scan: false));

    expect($failure)->toContain('the people check broke on /')
        ->toMatch('/the answer for an anonymous reader showed person [AB]\'s name, "(Alder|Birch) Worker [0-9a-f]+"/');
});

it('fails the statics check and the memory check for a plugin with a growing static list', function (): void {
    $this->plugin(PluginFixtures::path('hoarder'))->enable();

    $failure = workerSafeFailure(fn () => $this->assertWorkerSafe(['/', $this->article], requests: 60, scan: false));

    expect($failure)->toContain('the statics check: '.Hoarder::class.'::$pages was array(')
        ->toContain('It first changed on a request for /')
        ->toContain('the memory check: memory in use grew by')
        ->not->toContain('the people check');
});

it('fails the plugin check for a plugin that writes a property after its constructor', function (): void {
    $this->plugin(PluginFixtures::path('scribbler'))->enable();

    $failure = workerSafeFailure(fn () => $this->assertWorkerSafe(['/', $this->article], requests: 30, scan: false));

    expect($failure)->toContain('the plugin check: tests/scribbler\'s property $asked was ')
        ->toContain('It first changed on a request for /')
        ->not->toContain('the statics check')
        ->not->toContain('the memory check');
});

it('fails the shared-state check for a plugin that changes the configuration while answering a request', function (): void {
    $this->plugin(PluginFixtures::path('configurer'))->enable();

    $failure = workerSafeFailure(fn () => $this->assertWorkerSafe(['/', $this->article], requests: 30, scan: false));

    expect($failure)->toContain("the shared-state check: the configuration's configurer.asked was ")
        ->toContain('It first changed on a request for /')
        ->not->toContain('the plugin check');
});

it('fails the shared-state check for a plugin that adds an event listener while answering a request', function (): void {
    $this->plugin(PluginFixtures::path('listener'))->enable();

    $failure = workerSafeFailure(fn () => $this->assertWorkerSafe(['/', $this->article], requests: 30, scan: false));

    expect($failure)->toContain('the shared-state check: the listeners to listener.page-drawn was ')
        ->toContain(' of them at the end. It first changed on a request for /');
});

it('passes a clean plugin', function (): void {
    $this->plugin(PluginFixtures::path('tidy'))->enable();

    $this->assertWorkerSafe(['/', $this->article, '/admin/posts']);
});

it('passes Teme with no plugin on the front page, an article, the admin posts list and the read API', function (): void {
    $this->assertWorkerSafe(['/', $this->article, '/admin/posts', '/api/v1/items']);
});

it('fails the shared-state check for a plugin that binds into the container while answering a request', function (): void {
    $this->plugin(PluginFixtures::path('binder'))->enable();

    $failure = workerSafeFailure(fn () => $this->assertWorkerSafe(['/', $this->article], requests: 30, scan: false));

    expect($failure)->toContain("the shared-state check: the container's binding for binder.asked.")
        ->toContain('It first changed on a request for /');
});

it('fails on the code scan’s first finding, before any request runs, for a plugin with a static', function (): void {
    $this->plugin(PluginFixtures::path('hoarder'))->enable();

    $failure = workerSafeFailure(fn () => $this->assertWorkerSafe(['/', $this->article], requests: 30));

    expect($failure)->toContain('found a worker-safety rule broken in tests/hoarder, before any request ran')
        ->toMatch('/the code scan: src\/Hoarder\.php, line \d+\. /')
        ->not->toContain('the statics check')
        ->and(Hoarder::$pages)->toBe([]);
});

it('passes a site whose pages are in another language than the admin', function (): void {
    siteSetLanguage(User::query()->orderBy('id')->firstOrFail(), 'fr');

    $this->assertWorkerSafe(['/', '/admin/posts'], requests: 30);
});
