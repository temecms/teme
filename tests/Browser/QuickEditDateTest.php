<?php

declare(strict_types=1);

use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;

// The publish date in Quick edit is on the site's clock (issue 1465).

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->withVite();
    $this->seed(RoleSeeder::class);
    Event::listen(RequestHandled::class, function (): void {
        app()->forgetScopedInstances();
        auth()->forgetGuards();
        app('session.store')->flush();
        app('cookie')->flushQueuedCookies();
    });
});

it('shows and saves the publish date in the site’s time zone, and leaves it alone when it isn’t changed', function (): void {
    cmSettings(['timezone' => 'America/New_York'], 'general');
    $editor = User::factory()->create()->assignRole('editor');
    $post = lifecycleDraft($editor, 'Harbour news');
    listsPublish($post, $editor);
    DB::table('contents')->where('id', $post->id)->update(['published_at' => '2026-01-15 14:00:42+00']);
    $stored = fn (): string => (string) DB::table('contents')->where('id', $post->id)->selectRaw("to_char(published_at at time zone 'UTC', 'YYYY-MM-DD HH24:MI:SS') as at")->value('at');
    $box = "#date-{$post->id}";
    $this->actingAs($editor)->get('/admin/posts')->assertOk();

    $page = cmSignIn($editor)->navigate('/admin/posts');
    $open = function () use ($page, $box): void {
        $page->click('button:text-is("Quick edit")');
        cmWaitUntil($page, "document.querySelector('{$box}') !== null");
    };
    $open();
    $page->assertScript("document.querySelector('{$box}').value", '2026-01-15T09:00');
    $page->click('[data-test="quick-edit-actions"] button:text-is("Save")');
    cmWaitUntil($page, "document.querySelector('{$box}') === null");
    expect($stored())->toBe('2026-01-15 14:00:42');

    $open();
    $page->script("(() => { const box = document.querySelector('{$box}'); Object.getOwnPropertyDescriptor(HTMLInputElement.prototype, 'value').set.call(box, '2026-01-15T10:00'); box.dispatchEvent(new Event('input', { bubbles: true })); })()");
    $page->click('[data-test="quick-edit-actions"] button:text-is("Save")');
    cmWaitUntil($page, "document.querySelector('{$box}') === null");
    expect($stored())->toBe('2026-01-15 15:00:00');
});
