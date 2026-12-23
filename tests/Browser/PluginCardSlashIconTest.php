<?php

/**
 * Tests in a real browser that a plugin card's Lucide icon is drawn in the editor's insert menu.
 *
 * @package Teme
 * @since   next
 * @license MIT
 */

declare(strict_types=1);

use App\Domain\Plugins\LoadedPlugins;
use App\Domain\Plugins\Operations\EnablePlugin;
use App\Domain\Plugins\Operations\Input\EnablePluginInput;
use App\Domain\Plugins\PluginLoader;
use App\Domain\Plugins\PluginRegistry;
use App\Domain\Support\Security\Elevation;
use App\Domain\Support\Security\OperatorElevation;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\Fixtures\Plugins\PluginFixtures;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    // TestCase turns Vite off for PHP tests; the admin in a real browser needs its script.
    $this->withVite();
    $this->seed(RoleSeeder::class);

    // Each request starts afresh, as on a real server.
    Event::listen(RequestHandled::class, function (): void {
        app()->forgetScopedInstances();
        auth()->forgetGuards();
        app('session.store')->flush();
        app('cookie')->flushQueuedCookies();
    });

    app()->instance(Elevation::class, new OperatorElevation);
    // The cardbox fixture, its note card offered in articles and naming the Lucide icon "app-window".
    $cardbox = PluginFixtures::manifest('cardbox');
    $note = [...$cardbox['contributes']['cards'][0], 'icon' => 'app-window', 'places' => ['articles'], 'fallback' => ['field' => 'body', 'as' => 'quote']];
    // The fixture asks for a later Teme than the test's own, so the copy asks for the earlier one.
    $version = config('teme.version');
    PluginFixtures::use(PluginFixtures::copy('cardbox', ['requires' => ['teme' => '>=0.1'], 'contributes' => [...$cardbox['contributes'], 'cards' => [$note, ...array_slice($cardbox['contributes']['cards'], 1)]]]));
    config(['teme.version' => $version]);
    $manifest = app(PluginRegistry::class)->all()['tests/cardbox']->manifest;
    app(EnablePlugin::class)->execute(new EnablePluginInput('tests/cardbox', $manifest->version(), $manifest->capabilities(), $manifest->hosts(), $manifest->hooks(), null));
    app()->instance(LoadedPlugins::class, new LoadedPlugins);
    app(PluginLoader::class)->load();

    $this->editor = User::factory()->create(['name' => 'Eze Editor'])->assignRole('editor');
    $this->item = docSave(lifecycleDraft($this->editor, 'Harbour news'), $this->editor, docWith(
        ['type' => 'paragraph', 'attrs' => ['id' => '01K5Z9P2QH7N3X4C8V6B0M1T3A'], 'content' => [['type' => 'text', 'text' => 'One']]],
    ));
});

afterEach(function (): void {
    PluginFixtures::forget();
});

it('draws a plugin card\'s Lucide icon in the insert menu, not a square', function (): void {
    $page = cmEditorSettled(cmNavigate(cmSignIn($this->editor), "/admin/content/{$this->item->id}/edit"));

    $page->keys('.teme-prose', 'Enter');
    $page->page()->locator(':focus')->type('/note');
    cmWaitUntil($page, "document.querySelector('[data-test=\"block-picker\"] [role=\"option\"] svg.lucide-app-window') !== null");

    $page->assertScript("document.querySelector('[data-test=\"block-picker\"] [role=\"option\"] svg.lucide-square') === null");
});
