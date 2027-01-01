<?php

declare(strict_types=1);

use App\Domain\Contents\Models\Content;
use App\Domain\Contents\Operations\Input\SchedulePublicationInput;
use App\Domain\Contents\Operations\SchedulePublication;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;

uses(RefreshDatabase::class);

// The bulk edit box in a real browser (issues 2044, 2045 and 2046).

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

    $this->editor = User::factory()->create(['name' => 'Eve'])->assignRole('editor');
    $this->seen = fn (mixed $page, string $text): mixed => cmWaitUntil($page, 'document.body.innerText.includes('.json_encode($text, JSON_THROW_ON_ERROR).')');
    $this->schedule = function (int $count): void {
        foreach (range(1, $count) as $at) {
            $item = lifecycleDraft($this->editor, "Scheduled story {$at}");
            app(SchedulePublication::class)->execute(new SchedulePublicationInput($item->id, (string) $item->working_revision_id, 'publish', now()->addDays($at)->toIso8601String(), (string) $this->editor->id));
        }
    };
    $this->open = function (int $width = 1280, string $tab = 'scheduled'): mixed {
        $page = cmNavigate(cmSignIn($this->editor)->resize($width, 800), "/admin/posts?tab={$tab}");
        $page->click('[aria-label="Select all on this page"]')->click('[role="region"][aria-label="Bulk actions"] >> text="Edit…"');
        ($this->seen)($page, 'What you leave alone stays as it is.');

        return $page;
    };
    $this->scheduled = fn (): int => Content::query()->where('status', 'scheduled')->count();
});

it('takes scheduled posts off the schedule, says so before and after, and puts them back', function (): void {
    ($this->schedule)(3);
    $page = ($this->open)();
    $page->assertDisabled('[data-test="bulk-edit-apply"]')->assertDontSee('Leave out')
        ->click('[data-test="bulk-edit-status"] button')->click('[data-test="bulk-edit-status"] label:text-is("Draft")')
        ->assertSee('3 are scheduled. Draft takes them off the schedule, so none goes live by itself.')
        ->assertSee('1 change to 3 posts')
        ->click('[data-test="bulk-edit-apply"]');
    ($this->seen)($page, '3 posts changed.');
    expect(($this->scheduled)())->toBe(0);

    $page->click('[data-test="bulk-undo"]');
    ($this->seen)($page, '3 posts put back as before.');
    expect(($this->scheduled)())->toBe(3);

    $page->click('[data-test="bulk-result"] button[aria-label="Dismiss"], [data-test="bulk-result"] button:has(svg):not([data-test])');
    cmWaitUntil($page, "document.querySelector('[data-test=\"bulk-result\"]') === null");
});

it('leaves out what the person takes away, and keeps its foot in view with many chosen', function (int $width): void {
    ($this->schedule)(12);
    User::factory()->count(12)->create()->each->assignRole('author');
    $page = ($this->open)($width);
    $inView = "(() => { const foot = document.querySelector('[data-test=\"bulk-edit-apply\"]').getBoundingClientRect(); return foot.top > 0 && foot.bottom <= innerHeight; })()";
    $page->assertScript($inView)->click('[data-test="bulk-edit-show"]');
    cmWaitUntil($page, "document.querySelectorAll('[data-test=\"bulk-edit-chosen\"] li').length === 10");
    $page->assertScript($inView)
        ->click('[aria-label="Leave out “Scheduled story 1”"]')
        ->assertSee('Edit 9 posts')
        ->click('[data-test="bulk-edit-show"]')
        ->click('[data-test="bulk-edit-author"] button')
        ->fill('[data-test="bulk-edit-author"] input[type="search"]', 'eve')
        ->assertScript($inView)
        ->click('[data-test="bulk-edit-author"] label:text-is("Eve")')
        ->assertSeeIn('[data-test="bulk-edit-author"] [data-test="bulk-edit-change"]', 'Eve');
    cmNoAccessibilityIssues($page, 3);
    expect(cmSmallTargets($page)['small'])->toBe([])
        ->and($page->script('() => Math.max(0, document.documentElement.scrollWidth - document.documentElement.clientWidth)'))->toBe(0);
})->with([1280, 390]);

it('adds a category, removes it, and leaves it, saying which', function (): void {
    $news = taxonomyTerm('category', 'News');
    typesDraft($this->editor, 'post', 'Has it', [$news->id]);
    lifecycleDraft($this->editor, 'Has none');
    $page = ($this->open)(tab: 'all');
    $says = fn (string $words): mixed => cmWaitUntil($page, 'document.querySelector(\'[data-test="bulk-edit-category"] [data-test="bulk-edit-change"]\').textContent === '.json_encode($words));
    $page->click('[data-test="bulk-edit-category"] button')->assertSee('Some have it');
    $box = "[role=\"dialog\"] label[for$=\"-{$news->id}\"]";

    foreach (['Add News', 'Remove News', 'No change'] as $words) {
        $page->click($box);
        $says($words);
    }
});

it('gives each reason once, with the titles on asking, and says when nothing changed', function (): void {
    foreach (['One', 'Two', 'Three'] as $title) {
        lifecycleDraft($this->editor, $title);
    }

    $page = cmNavigate(cmSignIn($this->editor)->resize(1280, 800), '/admin/posts?tab=all');
    $page->click('[aria-label="Select all on this page"]');
    // Someone else deletes them for good meanwhile.
    Content::query()->get()->each->forceDelete();
    $page->click('[role="region"][aria-label="Bulk actions"] >> text="Move to trash"');
    ($this->seen)($page, 'Nothing changed.');
    $page->assertSee('3 skipped: This item no longer exists.')
        ->assertScript("document.querySelectorAll('[data-test=\"bulk-result\"] ul ul li').length", 0)
        ->click('[data-test="bulk-result"] >> text="Show them"')
        ->assertScript("document.querySelectorAll('[data-test=\"bulk-result\"] ul ul li').length", 3);
});
