<?php

declare(strict_types=1);

use App\Domain\Contents\Models\Content;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    // TestCase turns Vite off for PHP tests; the admin in a real browser needs its script.
    $this->withVite();
    $this->seed(RoleSeeder::class);

    // Each request starts afresh, as on a real server (TwoEditorsTest).
    Event::listen(RequestHandled::class, function (): void {
        app()->forgetScopedInstances();
        auth()->forgetGuards();
        app('session.store')->flush();
        app('cookie')->flushQueuedCookies();
    });

    $this->editor = User::factory()->create()->assignRole('editor');
    $this->post = lifecycleDraft($this->editor, 'Harbour news');
    $this->edit = "/admin/content/{$this->post->id}/edit";
    $this->actingAs($this->editor)->get($this->edit)->assertOk();
});

it('says that a save didn’t go through when the connection is lost (issue 1528)', function (): void {
    $page = cmEditorSettled(cmSignIn($this->editor)->navigate($this->edit));
    $page->click('.ProseMirror')->type('.ProseMirror', 'Ferries');
    cmWaitUntil($page, "document.querySelector('[data-test=\"save-state\"]')?.dataset.state === 'saved' && document.querySelector('[data-test=\"save-state\"]')?.dataset.savedAt !== undefined");
    $before = Content::query()->findOrFail($this->post->id)->working_revision_id;

    $page->script("XMLHttpRequest.prototype.send = function () { setTimeout(() => this.dispatchEvent(new Event('error')), 10); }");
    $page->click('[aria-label="Post settings"] button:text-is("Save draft")');
    cmWaitUntil($page, "document.querySelector('[data-test=\"save-state\"]')?.dataset.state === 'refused'");

    expect(Content::query()->findOrFail($this->post->id)->working_revision_id)->toBe($before);
});

it('keeps the cursor in the tag field, so tags are typed one after another (issue 1533)', function (): void {
    $page = cmEditorSettled(cmSignIn($this->editor)->navigate($this->edit));
    $field = '[data-test="rail-terms-tag"] input';
    $page->script("(() => { const input = document.querySelector('{$field}'); input?.scrollIntoView(); input?.focus(); })()");
    $page->type($field, 'Ferries')->keys($field, 'Enter');
    cmWaitUntil($page, "document.querySelector('[data-test=\"rail-terms-tag\"]').innerText.includes('Ferries') && document.querySelector('{$field}').value === ''");
    $page->assertScript("document.activeElement === document.querySelector('{$field}')", true);
});
