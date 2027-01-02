<?php

declare(strict_types=1);

use App\Domain\Deployment\Health\Heartbeats;
use App\Domain\Support\Security\Elevation;
use App\Domain\Updates\CheckForUpdates;
use App\Domain\Updates\Updater\UpdateRunner;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\Fixtures\Backups\HealthyBackups;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->withVite();
    $this->seed(RoleSeeder::class);

    // Each request starts afresh, as on a real server (tests/Browser/UpdatesScreenTest.php).
    Event::listen(RequestHandled::class, function (): void {
        app()->forgetScopedInstances();
        auth()->forgetGuards();
        app('session.store')->flush();
        app('cookie')->flushQueuedCookies();
    });

    HealthyBackups::seed();
    $this->admin = User::factory()->create(['name' => 'Ada Admin'])->assignRole('administrator');
    config([
        'teme.version' => '0.1.0-rc.14', 'teme.tagged' => true, 'teme.revision' => '102fb4f937d05d3bce9744d0f3bb00c590c45a7f',
        'teme.updates.channel' => null, 'teme.updates.check' => true,
    ]);
    updOperator();
    updFake(Http::response([updItem('0.1.0-rc.15'), updItem('0.1.0-rc.14'), updItem('0.1.0-rc.13')], 200));
    app(CheckForUpdates::class)->run();
    updDeployed('0.1.0-rc.14', 60);
    updDeployed('0.1.0-rc.13', 600);
    app()->forgetInstance(Elevation::class);
    Http::allowStrayRequests();

    // An update row, as the updater leaves it: the seven steps in these states.
    $this->row = function (string $status, array $states = [], array $overrides = []): void {
        $steps = $states === [] ? '[]' : json_encode(array_map(fn (string $step, string $state): array => [
            'step' => $step, 'state' => $state, 'startedAt' => $state === 'pending' ? null : now()->subMinutes(2)->toIso8601String(),
            'finishedAt' => in_array($state, ['done', 'failed', 'switched-back'], true) ? now()->subMinute()->toIso8601String() : null,
            'detail' => null, 'asks' => 1, 'runsAfter' => null, 'mark' => null,
        ], ['deploy', 'web', 'worker', 'worker-long', 'scheduler', 'check', 'updater'], $states), JSON_THROW_ON_ERROR);

        DB::table('teme_updates')->insert([
            'id' => strtolower((string) Str::ulid()), 'kind' => 'update', 'from_version' => '0.1.0-rc.14', 'to_version' => '0.1.0-rc.15',
            'status' => $status, 'steps' => $steps, 'requested_by' => $this->admin->id, 'requested_at' => now()->subMinutes(3),
            'started_at' => $status === 'requested' ? null : now()->subMinutes(2),
            'finished_at' => in_array($status, ['requested', 'running'], true) ? null : now()->subMinute(),
            'error' => $status === 'switched_back' || $status === 'failed' ? 'The new release didn’t answer.' : null,
            ...$overrides,
        ]);
    };
    $this->seen = fn ($page, string $text) => cmWaitUntil($page, 'document.body.innerText.includes('.json_encode($text).')');

    // Warm the screen before the browser's first visit (I-638, B-356).
    $this->actingAs($this->admin)->get(route('tools.updates.index'))->assertOk();
});

it('passes axe in the light and dark schemes, every target 24 pixels or more, in each of the five states', function (string $scheme, string $state): void {
    match ($state) {
        'requested' => ($this->row)('requested'),
        // The deploy step shows the runner's wait for a quiet moment once.
        'running' => ($this->row)('running', ['done', 'started', 'pending', 'pending', 'pending', 'pending', 'pending']),
        'done' => ($this->row)('done', array_fill(0, 7, 'done')),
        'switched back' => ($this->row)('switched_back', ['done', 'done', 'done', 'done', 'done', 'switched-back', 'pending']),
        'failed' => ($this->row)('failed', ['failed', 'pending', 'pending', 'pending', 'pending', 'pending', 'pending']),
    };
    app(Heartbeats::class)->beat(Heartbeats::UPDATER);
    $state === 'done' && config(['teme.version' => '0.1.0-rc.15']);
    lscrPrefer($this->admin, ['appearance.mode' => $scheme]);

    $page = cmSignIn($this->admin)->navigate('/admin/tools/updates');
    ($this->seen)($page, match ($state) {
        'requested' => 'Teme 0.1.0-rc.15 starts within a minute',
        'running' => 'Updating to Teme 0.1.0-rc.15',
        'done' => 'You have the newest version',
        'switched back' => 'The site went back to Teme 0.1.0-rc.14',
        'failed' => 'The update to Teme 0.1.0-rc.15 didn’t work',
    });

    cmNoAccessibilityIssues($page, 3);
    $screen = cmSmallTargets($page);

    // While it runs there is nothing to press.
    expect($screen['small'])->toBe([])->and($screen['checked'] > 0)->toBe($state !== 'running');
})->with(['light', 'dark'])->with(['requested', 'running', 'done', 'switched back', 'failed']);

it('says what the update waits for before it starts', function (): void {
    ($this->row)('running', ['pending', 'pending', 'pending', 'pending', 'pending', 'pending', 'pending']);
    DB::table('teme_updates')->update(['steps' => json_encode(array_map(fn (string $step): array => [
        'step' => $step, 'state' => 'pending', 'startedAt' => null, 'finishedAt' => null,
        'detail' => $step === 'deploy' ? 'Finishing 1 job first. The rest carry on after the update.' : null,
        'asks' => 0, 'runsAfter' => null, 'mark' => null,
    ], ['deploy', 'web', 'worker', 'worker-long', 'scheduler', 'check', 'updater']), JSON_THROW_ON_ERROR)]);

    $page = cmSignIn($this->admin)->navigate('/admin/tools/updates');
    ($this->seen)($page, 'Finishing 1 job first. The rest carry on after the update.');
    $page->assertDontSee('steps');
});

it('says an update stopped at the host as that, not as one that failed (issue 2118)', function (): void {
    ($this->row)('failed', ['started', 'pending', 'pending', 'pending', 'pending', 'pending', 'pending']);
    DB::table('teme_updates')->update(['error' => UpdateRunner::STOPPED]);

    $page = cmSignIn($this->admin)->navigate('/admin/tools/updates');
    ($this->seen)($page, 'Stopped at the host');
    $page->assertSee('Nothing was changed.')->assertSee('Try again')->assertDontSee('didn’t work')
        ->assertScript("document.querySelector('[data-test=\"update-why\"]').dataset.tone", 'neutral');
    cmNoAccessibilityIssues($page, 3);
});

it('never scrolls sideways at 375 pixels in the running state', function (): void {
    ($this->row)('running', ['done', 'started', 'pending', 'pending', 'pending', 'pending', 'pending']);

    $page = cmSignIn($this->admin)->resize(375, 812)->navigate('/admin/tools/updates');
    ($this->seen)($page, 'Updating to Teme 0.1.0-rc.15');
    $page->assertScript('document.documentElement.scrollWidth <= document.documentElement.clientWidth', true);
});

/** Presses the button, agrees, and gives the password in place when $password. */
function updAsk(mixed $page, string $button, bool $password = true): void
{
    cmWaitUntil($page, 'document.querySelector(\'[data-test="'.$button.'"]\') !== null');
    $page->click('[data-test="'.$button.'"]');
    cmWaitUntil($page, 'document.querySelector(\'[data-test="update-confirm"]\') !== null');
    $page->click('[data-test="update-confirm"]');

    if ($password) {
        cmWaitUntil($page, 'document.querySelector(\'[data-test="fresh-password-input"]\') !== null');
        $page->type('[data-test="fresh-password-input"]', 'password')->click('[data-test="fresh-password-confirm"]');
    }
}

it('says what will happen, asks for the password in place, then shows one waiting screen', function (): void {
    app(Heartbeats::class)->beat(Heartbeats::UPDATER);
    $page = cmSignIn($this->admin)->navigate('/admin/tools/updates');
    updAsk($page, 'update-now');
    ($this->seen)($page, 'Teme 0.1.0-rc.15 starts within a minute');
    $page->assertScript('location.pathname', '/admin/tools/updates')
        ->assertScript('document.getElementById("app").inert', true)
        ->assertScript('document.activeElement.tagName', 'H1');

    expect(DB::table('teme_updates')->count())->toBe(1);

    // Cancelled, then asked for again: the password is recent now.
    $page->click('[data-test="update-cancel"]');
    cmWaitUntil($page, 'document.querySelector(\'[data-test="update-waiting"]\') === null && ! document.getElementById("app").inert');
    updAsk($page, 'update-now', password: false);
    ($this->seen)($page, 'Teme 0.1.0-rc.15 starts within a minute');

    expect(DB::table('teme_updates')->where('status', 'requested')->count())->toBe(1);

    // The updater begins it: the screen says so by itself, with nothing left to cancel (issue 1846).
    DB::table('teme_updates')->where('status', 'requested')->update(['status' => 'running', 'started_at' => now()]);
    updWaitLong($page, 'document.body.innerText.includes("Updating to Teme 0.1.0-rc.15")');
    $page->assertScript('document.querySelector(\'[data-test="update-cancel"]\') === null', true);
});

it('asks for nothing when the person changes their mind', function (): void {
    $page = cmSignIn($this->admin)->navigate('/admin/tools/updates');
    cmWaitUntil($page, 'document.querySelector(\'[data-test="update-now"]\') !== null');
    $page->click('[data-test="update-now"]');
    cmWaitUntil($page, 'document.querySelector(\'[data-test="update-confirm"]\') !== null');
    $page->keys(':focus', 'Escape');
    cmWaitUntil($page, 'document.querySelector(\'[data-test="update-confirm"]\') === null');

    expect(DB::table('teme_updates')->count())->toBe(0);
});

it('goes back the same way, from the done state', function (): void {
    app(Heartbeats::class)->beat(Heartbeats::UPDATER);
    ($this->row)('done', array_fill(0, 7, 'done'));

    $page = cmSignIn($this->admin)->navigate('/admin/tools/updates');
    updAsk($page, 'update-rollback');
    ($this->seen)($page, 'Going back to Teme 0.1.0-rc.13');

    expect(DB::table('teme_updates')->where('kind', 'rollback')->count())->toBe(1);
});

it('stays on the page, saying how to go on, when no updater has looked at the request', function (): void {
    ($this->row)('requested');

    $page = cmSignIn($this->admin)->navigate('/admin/tools/updates');
    ($this->seen)($page, 'No updater has looked for requests yet.');
    $page->assertScript('document.querySelector(\'[data-test="update-waiting"]\') === null', true)
        ->click('[data-test="update-cancel"]');
    ($this->seen)($page, 'The update was cancelled.');
});

/**
 * Makes the page's questions meet a site that is away, as Pest's in-process
 * server never is: 'hangs' never answers until it is given up, 'proxy' is
 * the server in front with its own 404, 'release' is a new release asking
 * for its own page. null answers as usual. window.__asked counts them.
 */
function updAway(?string $how): string
{
    return str_replace('__HOW__', json_encode($how, JSON_THROW_ON_ERROR), <<<'JS'
    (() => {
        window.__real ??= window.fetch;
        window.__asked = 0;
        window.fetch = (url, options = {}) => {
            if (options.headers?.['X-Inertia-Partial-Data'] !== 'update') { return window.__real(url, options); }
            window.__asked++;
            const how = __HOW__;
            if (how === 'proxy') { return Promise.resolve(new Response('404 page not found', { status: 404 })); }
            if (how === 'release') { return Promise.resolve(new Response('', { status: 409, headers: { 'X-Inertia-Location': location.href } })); }
            if (how === null) { return window.__real(url, options); }
            return new Promise((_, no) => options.signal.addEventListener('abort', () => no(options.signal.reason)));
        };
        return true;
    })()
    JS);
}

/** Waits as cmWaitUntil() does, for several of the screen's own rounds of three seconds and a question's five. */
function updWaitLong(mixed $page, string $condition): void
{
    for ($round = 0; $round < 6 && $page->script("Boolean({$condition})") !== true; $round++) {
        $page->script("async () => { const until = Date.now() + 4000; while (Date.now() < until && !({$condition})) { await new Promise((next) => setTimeout(next, 100)); } return true; }");
    }

    expect($page->script("Boolean({$condition})"))->toBeTrue("The page did not satisfy [{$condition}].");
}

it('goes on asking while the site is away, however it is away, and opens the result once it is back (issue 1337)', function (string $how): void {
    ($this->row)('running', ['done', 'started', 'pending', 'pending', 'pending', 'pending', 'pending']);

    $page = cmSignIn($this->admin)->navigate('/admin/tools/updates');
    ($this->seen)($page, 'Updating to Teme 0.1.0-rc.15');
    $page->script(updAway($how));
    // A question left hanging is given up, so a second one is asked.
    updWaitLong($page, 'window.__asked >= 2');
    $page->assertSee('This page opens the result by itself.')
        ->assertScript('document.querySelector("iframe") === null', true);

    config(['teme.version' => '0.1.0-rc.15']);
    DB::table('teme_updates')->update(['status' => 'done', 'finished_at' => now()]);
    $page->script(updAway(null));
    updWaitLong($page, 'document.body.innerText.includes("You have the newest version")');
    $page->assertScript('document.querySelector(\'[data-test="update-waiting"]\') === null', true);
})->with(['a question that hangs' => 'hangs', 'the proxy’s own 404' => 'proxy']);

it('opens the page afresh when another release answers', function (): void {
    ($this->row)('running', ['done', 'started', 'pending', 'pending', 'pending', 'pending', 'pending']);

    $page = cmSignIn($this->admin)->navigate('/admin/tools/updates');
    ($this->seen)($page, 'Updating to Teme 0.1.0-rc.15');
    $page->script('window.__same = true');
    $page->script(updAway('release'));
    // Loaded again: what the script left on the window is gone, and it still waits.
    updWaitLong($page, 'window.__same === undefined && document.querySelector(\'[data-test="update-waiting"]\') !== null');
    // The page behind is longer than the window, and shows no scroll bar for it (issue 1424).
    $page->assertScript('getComputedStyle(document.documentElement).overflowY === "hidden" && document.documentElement.clientWidth === window.innerWidth', true);
});

it('says so when the site has been away for ten minutes, and asks again when told to', function (): void {
    ($this->row)('running', ['done', 'started', 'pending', 'pending', 'pending', 'pending', 'pending']);

    $page = cmSignIn($this->admin)->navigate('/admin/tools/updates');
    ($this->seen)($page, 'Updating to Teme 0.1.0-rc.15');
    $page->script(updAway('proxy'));
    $page->script('(() => { const now = Date.now; Date.now = () => now() + 11 * 60000; return true; })()');
    updWaitLong($page, 'document.body.innerText.includes("This is taking longer than usual")');
    $page->assertSee('Teme goes back to 0.1.0-rc.14 by itself');
    cmNoAccessibilityIssues($page, 3);
    $page->click('[data-test="update-try-again"]');
    ($this->seen)($page, 'Updating to Teme 0.1.0-rc.15');
});

it('says how long the last update took here, and when this one takes longer (issue 2006)', function (): void {
    ($this->row)('done', [], ['started_at' => now()->subDays(9)->subMinutes(6)->subSeconds(9), 'finished_at' => now()->subDays(9)]);
    ($this->row)('running', ['done', 'started', 'pending', 'pending', 'pending', 'pending', 'pending']);

    $page = cmSignIn($this->admin)->navigate('/admin/tools/updates');
    ($this->seen)($page, 'The last update took 7 minutes. Your site is away for part of it.');
    $page->script('(() => { const now = Date.now; Date.now = () => now() + 8 * 60000; return true; })()');
    updWaitLong($page, 'document.body.innerText.includes("It is taking longer than last time, and may still be working.")');
    $page->assertSee('This page opens the result by itself.');
});

it('says no backup comes first while backups aren’t set up, and leads to them (issue 1917)', function (): void {
    $page = cmSignIn($this->admin)->navigate('/admin/tools/updates');
    ($this->seen)($page, 'Your site is backed up first if the update changes the database.');
    $page->assertMissing('[data-test="update-no-backup"]');

    DB::statement('TRUNCATE backup_destinations CASCADE');
    $page->navigate('/admin/tools/updates');
    ($this->seen)($page, 'Your site won’t be backed up first');
    $page->assertDontSee('Your site is backed up first')
        ->assertScript("new URL(document.querySelector('[data-test=\"update-no-backup\"] a').href).pathname", '/admin/tools/backups');
    cmNoAccessibilityIssues($page, 3);

    // The question says so once more, and so does its button.
    $page->click('[data-test="update-now"]');
    cmWaitUntil($page, 'document.querySelector(\'[data-test="update-confirm"]\')?.textContent === "Update without a backup"');
    $page->assertSee('Your site won’t be backed up first. It restarts');
});

it('says what stopped an update and what the site runs, with the way to try again and the details for support (issue 1920)', function (): void {
    ($this->row)('failed', ['done', 'failed', 'pending', 'pending', 'pending', 'pending', 'pending'], ['backup_run_id' => 'run-7']);

    $page = cmSignIn($this->admin)->navigate('/admin/tools/updates');
    ($this->seen)($page, 'The update to Teme 0.1.0-rc.15 didn’t work');
    $page->assertSee('The new release didn’t answer.')
        ->assertSee('Your site runs Teme 0.1.0-rc.14.')
        ->assertSee('A backup was taken just before: run-7.')
        ->assertScript('document.querySelector(\'[data-test="update-now"]\').textContent', 'Try again')
        ->assertScript('document.querySelectorAll(\'[data-test="update-copy-details"]\').length', 1);

    $page->script('(() => { window.__copied = null; Object.defineProperty(navigator, "clipboard", { value: { writeText: async (text) => { window.__copied = text; } }, configurable: true }); return true; })()');
    $page->click('[data-test="update-copy-details"]');
    cmWaitUntil($page, 'window.__copied !== null');
    $copied = (string) $page->script('() => window.__copied');

    expect($copied)->toContain('Teme 0.1.0-rc.14', 'Build: 102fb4f937d0', 'Last update: 0.1.0-rc.14 to 0.1.0-rc.15, failed', '- web: failed', 'Why: The new release didn’t answer.', 'Deploys:')
        // Nobody's name, and no address of the site.
        ->not->toContain('Ada')->not->toContain('127.0.0.1');
});

it('links Settings › Updates where a stopped update says to paste the Dokploy key there (#534)', function (): void {
    ($this->row)('failed', ['failed', 'pending', 'pending', 'pending', 'pending', 'pending', 'pending'], ['error' => 'Teme has no Dokploy API key. Paste one in Settings › Updates.']);

    $page = cmSignIn($this->admin)->navigate('/admin/tools/updates');
    ($this->seen)($page, 'Teme has no Dokploy API key. Paste one in Settings › Updates.');

    $page->assertScript("document.querySelector('[data-test=\"update-why\"] a')?.textContent", 'Settings › Updates')
        ->assertScript("new URL(document.querySelector('[data-test=\"update-why\"] a').href).pathname", '/admin/settings/updates');
});
