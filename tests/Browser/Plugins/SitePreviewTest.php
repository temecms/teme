<?php

/**
 * Tests the kit's preview of a plugin's public markup in the site's theme (issue 1908), on a
 * page a plugin draws itself: the theme's colours, light and dark, the plugin's stylesheet, the
 * two widths, and no script of the markup's ever running.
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

foreach (glob(dirname(__DIR__, 2).'/Fixtures/plugins/adminpage/src/*.php') ?: [] as $file) {
    require_once $file;
}

beforeEach(function (): void {
    // TestCase turns Vite off for PHP tests; the admin in a real browser needs its script.
    $this->withVite();
    $this->seed(RoleSeeder::class);

    // Each request starts afresh, as on a real server (PluginSideSectionTest).
    Event::listen(RequestHandled::class, function (): void {
        app()->forgetScopedInstances();
        auth()->forgetGuards();
        app('session.store')->flush();
        app('cookie')->flushQueuedCookies();
    });

    app()->instance(Elevation::class, new OperatorElevation);
    $script = <<<'JS'
        import { createElement as h, useState } from 'react';
        import { Button, SitePreview } from '@teme/kit';

        export default function Look() {
            const [words, setWords] = useState('Share this');
            const [output, setOutput] = useState(undefined);
            const html = `<div class="sharing"><b>${words}</b><img src="/missing" alt="" onerror="top.ran = true"></div>`;

            return h('div', null,
                h(Button, { onClick: () => setWords('Pass it on'), 'data-test': 'look-change' }, 'Change'),
                h(Button, { onClick: () => setOutput('insertion:other'), 'data-test': 'look-other' }, 'Other sheet'),
                h(SitePreview, { plugin: 'adminpage', html, output, title: 'The buttons in an article' }));
        }
        JS;
    $contributes = PluginFixtures::manifest('adminpage')['contributes'];
    $contributes['pages'][0]['entry'] = 'dist/look.js';
    $contributes['styles'] = [['output' => 'insertion:sharing', 'file' => 'dist/sharing.css']];
    PluginFixtures::use(PluginFixtures::copy('adminpage', ['contributes' => $contributes], files: [
        'dist/look.js' => $script,
        'dist/sharing.css' => '.sharing{padding:7px;background:var(--teme-accent)}',
    ]));
    $manifest = app(PluginRegistry::class)->find('tests/adminpage')->manifest;
    app(EnablePlugin::class)->execute(new EnablePluginInput('tests/adminpage', $manifest->version(), $manifest->capabilities(), $manifest->hosts(), $manifest->hooks(), null));
    app()->instance(LoadedPlugins::class, new LoadedPlugins);
    app(PluginLoader::class)->load();
    $this->admin = User::factory()->create()->assignRole('administrator');
});

afterEach(fn () => PluginFixtures::forget());

it('draws a plugin’s markup in the site’s theme, light and dark, at a phone’s width and a computer’s', function (int $width): void {
    $frame = 'document.querySelector(\'[data-slot="site-preview"] iframe\')';
    $box = "{$frame}?.contentDocument?.querySelector('.sharing')";
    $style = fn (string $of, string $property): string => "getComputedStyle({$of}).{$property}";
    $page = cmNavigate(cmSignIn($this->admin)->resize($width, 900), '/admin/plugin/adminpage/page/jobs');

    // The theme's accent through the plugin's own sheet, in the theme's words around it.
    cmWaitUntil($page, "{$box} && {$style($box, 'paddingTop')} === '7px' && {$style($box, 'backgroundColor')} === 'rgb(179, 38, 30)'");
    $page->assertScript($style("{$frame}.contentDocument.body", 'backgroundColor'), 'rgb(252, 251, 248)')
        ->assertScript("{$frame}.title", 'The buttons in an article')
        ->assertScript("{$frame}.contentDocument.documentElement.clientWidth", 390)
        ->assertScript('document.documentElement.scrollWidth <= document.documentElement.clientWidth', true);
    cmNoAccessibilityIssues($page, 3);

    $page->click('[data-slot="site-preview"] [data-slot="segmented-item"]:text-is("Dark")');
    cmWaitUntil($page, "{$style($box, 'backgroundColor')} === 'rgb(221, 81, 67)'");
    $page->click('[data-slot="site-preview"] [data-slot="segmented-item"]:text-is("Computer")');
    cmWaitUntil($page, "{$frame}.contentDocument.documentElement.clientWidth === 1100");
    // Made to fit, whatever the room.
    $page->assertScript("{$frame}.getBoundingClientRect().right <= document.documentElement.clientWidth", true)
        // As tall as what is in it.
        ->assertScript("(() => { const main = {$frame}.contentDocument.querySelector('main'); return Math.abs({$frame}.offsetHeight - main.offsetHeight - main.offsetTop) <= 1; })()", true);

    $page->click('[data-test="look-change"]');
    cmWaitUntil($page, "{$box}?.textContent === 'Pass it on'");
    $page->assertScript('window.ran === undefined', true);

    // Another output is another page: the markup is there again, in the scheme chosen, without the first sheet.
    $page->click('[data-test="look-other"]');
    cmWaitUntil($page, "{$box}?.textContent === 'Pass it on' && {$style($box, 'paddingTop')} === '0px' && {$frame}.contentDocument.documentElement.dataset.scheme === 'dark'");
})->with([1280, 375]);
