<?php

declare(strict_types=1);

use App\Domain\Contents\Models\Content;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Teme\Testing\InteractsWithTeme;
use Tests\Fixtures\Plugins\Newsstand\Newsstand;
use Tests\Fixtures\Plugins\PluginFixtures;

// A field on an article whose choices the plugin lists itself, in the editor (issue 1764).

uses(RefreshDatabase::class, InteractsWithTeme::class);

beforeEach(function (): void {
    // TestCase turns Vite off for PHP tests; the admin in a real browser needs its script.
    $this->withVite();
    $this->seed(RoleSeeder::class);
    config(['teme.version' => PluginFixtures::TEME]);
    $this->plugin(PluginFixtures::path('newsstand'))->enable();
    Newsstand::reset();

    // Each request starts afresh, as on a real server (TwoEditorsTest).
    Event::listen(RequestHandled::class, function (): void {
        app()->forgetScopedInstances();
        auth()->forgetGuards();
        app('session.store')->flush();
        app('cookie')->flushQueuedCookies();
    });
});

afterEach(function (): void {
    Newsstand::reset();
    PluginFixtures::forget();
});

it('offers the choices the plugin lists, and keeps a saved one it no longer lists', function (): void {
    $editor = User::factory()->create(['name' => 'Eze Editor'])->assignRole('editor');
    $post = lifecycleDraft($editor, 'Harbour news');
    $revision = Content::query()->findOrFail($post->id)->working_revision_id;
    DB::table('content_revisions')->where('id', $revision)->update(['fields' => json_encode(['plugin_newsstand' => ['section' => 'weather']])]);
    $edit = "/admin/content/{$post->id}/edit";
    $select = '#editor-plugin_newsstand-section';
    $this->actingAs($editor)->get($edit)->assertOk();

    $page = cmEditorSettled(cmSignIn($editor)->navigate($edit));
    $page->click('#editor-side-plugin_newsstand');
    cmWaitUntil($page, "document.querySelector('{$select}') !== null");
    $page->assertScript("document.querySelector('{$select}').textContent.includes('weather, as saved')", true)
        ->click($select);
    cmWaitUntil($page, 'document.querySelector(\'[role="option"]\') !== null');
    $page->assertScript("[...document.querySelectorAll('[role=option]')].map((option) => option.textContent.trim()).join('|')", 'None|weather, as saved|Sports|Local news');
    $page->click('[role="option"] >> nth=-1');
    cmWaitUntil($page, "document.querySelector('{$select}').textContent.includes('Local news')");
    cmNoAccessibilityIssues($page, 3);
});
