<?php

declare(strict_types=1);

use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;

uses(RefreshDatabase::class);

// The one side panel (docs/architecture/design-system.md, section 4.20; issue
// 1349): only its middle scrolls, nothing is wider than it, its buttons stay
// in view, and closing it asks before changes are lost.
beforeEach(function (): void {
    // TestCase turns Vite off for PHP tests; the admin in a real browser needs its script.
    $this->withVite();
    $this->seed(RoleSeeder::class);

    // Each request starts afresh, as on a real server (CommentsScreenTest).
    Event::listen(RequestHandled::class, function (): void {
        app()->forgetScopedInstances();
        auth()->forgetGuards();
        app('session.store')->flush();
        app('cookie')->flushQueuedCookies();
    });

    $this->admin = User::factory()->create(['name' => 'Ada Admin'])->assignRole('administrator');
    $this->long = str_repeat('averylongwordwithoutanyspace', 6);

    $this->fits = <<<'JS'
        (() => {
            const panel = document.querySelector('[data-slot="sheet-content"]');
            const body = panel.querySelector('[data-slot="sheet-body"]');
            const footer = panel.querySelector('[data-slot="sheet-footer"]');
            const edge = panel.getBoundingClientRect();
            const inside = [...panel.querySelectorAll('button, input, textarea, h2, p, dd')]
                .filter((part) => part.getBoundingClientRect().width > 1 && part.closest('[data-slot="sheet-content"]') === panel);

            return body.scrollWidth <= body.clientWidth
                && panel.scrollWidth <= panel.clientWidth
                && panel.scrollHeight <= panel.clientHeight
                && inside.every((part) => part.getBoundingClientRect().right <= edge.right + 1)
                && (footer === null || footer.getBoundingClientRect().bottom <= innerHeight + 1);
        })()
        JS;
});

it('keeps very long words inside a panel and its buttons in view', function (string $panel, int $width): void {
    $address = '/admin/tools/redirects?from=%2F'.$this->long;

    if ($panel === 'comment') {
        $item = cmItem($this->admin, $this->long);
        $comment = cmNext($item, attributes: ['author_name' => 'Bola Ade', 'author_email' => 'bola@example.com', 'author_url' => 'https://example.org/'.$this->long, 'body' => cmBody($this->long)]);
        $address = '/admin/comments?view=all&comment='.$comment->id;
    }

    $page = cmNavigate(cmSignIn($this->admin)->resize($width, 600), $address);

    shellSettled($page, '[data-slot="sheet-content"], [data-slot="sheet-overlay"]');
    $page->assertScript($this->fits, true);
})->with(['redirect', 'comment'])->with([1280, 375]);

it('asks before changes are lost, keeps them when told to, and closes at once when nothing changed', function (): void {
    $page = cmSignIn($this->admin)->resize(1280, 800);
    cmNavigate($page, '/admin/tools/redirects?from=%2Fold-fares');
    shellSettled($page, '[data-slot="sheet-content"], [data-slot="sheet-overlay"]');

    $gone = "document.querySelector('[data-slot=\"sheet-content\"]') === null";
    $asks = "document.querySelector('[data-slot=\"sheet-footer\"] [role=\"alert\"]')?.textContent.trim() === 'Leave without saving?'";

    $page->fill('#redirect-note', 'Kept for the ferry')->keys('#redirect-note', 'Escape');
    cmWaitUntil($page, $asks);
    cmNoAccessibilityIssues($page, 3);

    $page->click('Keep editing');
    cmWaitUntil($page, "!({$asks})")
        ->assertScript("document.querySelector('#redirect-note').value", 'Kept for the ferry')
        ->click('[data-slot="sheet-footer"] >> text="Cancel"');
    cmWaitUntil($page, $asks)
        ->click('[data-slot="sheet-footer"] >> text="Leave"');
    cmWaitUntil($page, $gone);

    // Opened again, it starts with nothing changed, so it closes without asking.
    $page->click('main header button:has-text("Add a redirect")');
    shellSettled($page, '[data-slot="sheet-content"], [data-slot="sheet-overlay"]')
        ->click('[data-slot="sheet-footer"] >> text="Cancel"');
    cmWaitUntil($page, $gone);
    cmNoJavaScriptErrors($page);
});
