<?php

declare(strict_types=1);

use App\Domain\Jobs\Models\TrackedJob;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;

uses(RefreshDatabase::class);

/*
 * Tools › Export (issue 1372): the question, its two choices with their
 * sizes, the password, and the row while the copy is made.
 */
beforeEach(function (): void {
    $this->withVite();
    $this->seed(RoleSeeder::class);

    Event::listen(RequestHandled::class, function (): void {
        app()->forgetScopedInstances();
        auth()->forgetGuards();
        app('session.store')->flush();
        app('cookie')->flushQueuedCookies();
    });

    Queue::fake();
    $this->admin = User::factory()->create()->assignRole('administrator');
    $this->actingAs($this->admin)->get('/admin/tools')->assertOk();
});

it('asks what the copy holds, then for the password, and says it is being made', function (int $width, string $scheme): void {
    lscrPrefer($this->admin, ['appearance.mode' => $scheme]);
    $page = cmNavigate(cmSignIn($this->admin)->resize($width, 900), '/admin/tools');
    cmWaitUntil($page, 'document.querySelector(\'[data-test="tool-do-copy"]\') !== null');

    $page->click('[data-test="tool-do-copy"]');
    cmWaitUntil($page, 'document.querySelector(\'[data-test="site-copy-size-everything"]\') !== null');
    shellSettled($page, '[data-test="site-copy-dialog"]');
    $page->assertSee('Take a copy of your site')->assertSee('Passwords and secret keys are left out.')
        ->assertScript('document.documentElement.scrollWidth <= document.documentElement.clientWidth', true);
    cmNoAccessibilityIssues($page, 3);

    $page->click('[data-test="site-copy-writing"]')->click('[data-test="site-copy-make"]');
    cmWaitUntil($page, 'document.querySelector(\'[data-test="fresh-password-input"]\') !== null');
    $page->type('[data-test="fresh-password-input"]', 'password')->click('[data-test="fresh-password-confirm"]');
    cmWaitUntil($page, 'document.querySelector(\'[data-test="site-copy-dialog"]\') === null && document.body.innerText.includes("Making a copy now.")');

    expect(TrackedJob::query()->sole())->kind->toBe('site-copy')->payload->toBe(['writing_only' => true]);
    cmNoJavaScriptErrors($page);
})->with([390, 1366])->with(['light', 'dark']);

it('opens the question at Export’s own address', function (): void {
    $page = cmNavigate(cmSignIn($this->admin), '/admin/tools/export');
    cmWaitUntil($page, 'document.querySelector(\'[data-test="site-copy-dialog"]\') !== null');
    $page->assertPathIs('/admin/tools');
});
