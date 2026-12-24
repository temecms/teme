<?php

declare(strict_types=1);

use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

// A theme's own card that asks for a post or page (issue 1409).

beforeEach(function (): void {
    $this->withVite();
    $this->seed(RoleSeeder::class);
    config(['teme.theme_paths' => [base_path('tests/Fixtures/themes/open')]]);
    themeActivate('open');

    // Each request starts afresh, as on a real server.
    Event::listen(RequestHandled::class, function (): void {
        app()->forgetScopedInstances();
        auth()->forgetGuards();
        app('session.store')->flush();
        app('cookie')->flushQueuedCookies();
    });

    $this->admin = User::factory()->create()->assignRole('administrator');
    $this->news = pageArticle($this->admin, 'Harbour news');
    pageArticle($this->admin, 'Market day');

    $card = ['type' => 'theme-card', 'attrs' => ['id' => (string) Str::ulid(), 'card' => 'open:about-me', 'values' => ['heading' => 'Hello']]];
    $this->region = regionCreate($this->admin, 'open', 'own');
    regionSave($this->region, $this->admin, [$card]);
    $this->edit = "/admin/content/{$this->region->id}/edit";
    $this->field = '[data-test="content-field"]';
});

it('finds a post by its title, keeps it by its ID, and shows it by its title when the card is opened again', function (): void {
    $open = function (mixed $page): void {
        $page->hover('[data-node-view-wrapper]:has([data-slot="card-head"] span:text-is("About me"))');
        $page->click('[data-slot="card-head"]:has(span:text-is("About me")) button[aria-label="More"]');
        cmWaitUntil($page, "document.querySelector('[role=\"menuitem\"]') !== null");
        $page->click('[role="menuitem"]:has-text("Edit")');
        cmWaitUntil($page, "document.querySelector('{$this->field}') !== null");
    };

    $page = cmEditorSettled(cmNavigate(cmSignIn($this->admin)->resize(1280, 900), $this->edit));
    $open($page);

    $page->click("{$this->field} button");
    cmWaitUntil($page, "document.querySelector('input[placeholder=\"Find it by its title\"]') !== null");
    $page->type('input[placeholder="Find it by its title"]', 'harbour');
    cmWaitUntil($page, "[...document.querySelectorAll('[role=\"option\"]')].some((option) => option.textContent.includes('Harbour news'))");
    $page->assertScript("[...document.querySelectorAll('[role=\"option\"]')].some((option) => option.textContent.includes('Market day'))", false)
        ->click('[role="option"]:has-text("Harbour news")');

    cmWaitUntil($page, "document.querySelector('{$this->field} input[type=\"hidden\"]')?.value === '{$this->news->id}'");
    cmWaitUntil($page, "document.querySelector('[data-test=\"save-state\"]')?.dataset.state === 'saved' && document.querySelector('[data-test=\"save-state\"]')?.dataset.savedAt !== undefined");

    expect((string) DB::table('content_autosaves')->where('content_id', $this->region->id)->value('document'))->toContain((string) $this->news->id);

    $page = cmEditorSettled(cmNavigate($page, $this->edit));
    $open($page);
    cmWaitUntil($page, "document.querySelector('{$this->field}').innerText.includes('Harbour news')");
    $page->assertNoJavaScriptErrors();
});
