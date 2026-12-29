<?php

declare(strict_types=1);

use App\Domain\Fields\BuiltInFields;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;

/*
 * A post with a meta description and no excerpt has nothing to look at in
 * Checks or before publishing, and a long line of the list wraps under its
 * own words (issue 1929).
 */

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

    $this->editor = User::factory()->create(['name' => 'Eze Editor'])->assignRole('editor');

    // The editor on a post with these fields, its Checks open.
    $this->open = function (array $fields): mixed {
        $post = lifecycleDraft($this->editor, 'Harbour news');
        docSave($post, $this->editor, docWith(docText('The ferry runs late on Fridays.')), $fields);
        $edit = "/admin/content/{$post->id}/edit";
        $this->actingAs($this->editor)->get($edit)->assertOk();
        $page = cmEditorSettled(cmNavigate(cmSignIn($this->editor)->resize(1280, 900), $edit));
        $page->click('#rail-checks-trigger');

        return cmWaitUntil($page, 'document.querySelector(\'[data-test="rail-check-excerpt"]\') !== null');
    };
});

it('has nothing to say against a missing excerpt when the meta description is written', function (): void {
    $page = ($this->open)([BuiltInFields::META_DESCRIPTION => 'When the ferry runs, and what it costs.']);

    $page->assertAttribute('[data-test="rail-check-excerpt"]', 'data-state', 'ok')
        ->assertSeeIn('[data-test="rail-check-excerpt"]', 'No excerpt: search engines get your meta description')
        ->click('[aria-label="Post settings"] button:text-is("Publish…")');
    cmWaitUntil($page, 'document.querySelector(\'[data-test="confirmation-checks"]\') !== null');
    $page->assertSeeIn('[data-test="confirmation-checks"] [data-check="excerpt"]', 'None. Search engines get your meta description.')
        ->assertScript(<<<'JS'
            [...document.querySelectorAll('[data-test="confirmation-checks"] > li')].every((line) => {
                const words = line.lastElementChild;
                const icon = line.querySelector('svg').getBoundingClientRect();
                return [...words.getClientRects()].every((row) => row.left >= icon.right);
            })
            JS, true);
    cmNoAccessibilityIssues($page, 3);
    $page->screenshot(false, 'publish-checks');
});

it('warns when neither is written, naming both', function (): void {
    $page = ($this->open)([]);

    $page->assertAttribute('[data-test="rail-check-excerpt"]', 'data-state', 'warn')
        ->assertSeeIn('[data-test="rail-check-excerpt"]', 'No excerpt or meta description: lists and search results will use the first lines');
});
