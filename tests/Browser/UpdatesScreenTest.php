<?php

declare(strict_types=1);

use App\Domain\Support\Security\Elevation;
use App\Domain\Updates\CheckForUpdates;
use App\Domain\Updates\Updater\PlatformCheck;
use App\Domain\Updates\WhatsNew\WhatsNew;
use App\Domain\Updates\WhatsNew\WordsFormat;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\Fixtures\Backups\HealthyBackups;

uses(RefreshDatabase::class);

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

    // Backups that are fine, so their own banner never outranks the update's.
    HealthyBackups::seed();
    $this->admin = User::factory()->create(['name' => 'Ada Admin'])->assignRole('administrator');
    config([
        'teme.version' => '0.1.0-rc.13', 'teme.tagged' => true, 'teme.revision' => '102fb4f937d05d3bce9744d0f3bb00c590c45a7f',
        'teme.updates.channel' => null, 'teme.updates.check' => true, 'teme.updates.whats_new' => base_path('tests/Fixtures/Updates/whats-new'),
    ]);
    updOperator();
    updFake(Http::response([
        updItem('0.1.0-rc.15', ['body' => "Two.\n\n### Security\n\n- Sign-in says less\n\n<!-- teme-release {\"format\":1,\"security\":true,\"maintenance\":false} -->"]),
        updItem('0.1.0-rc.14'),
        updItem('0.1.0-rc.13'),
    ], 200));
    app(CheckForUpdates::class)->run();
    app()->forgetInstance(Elevation::class);
    Http::allowStrayRequests();

    // What 0.1.0-rc.14 says of itself, as the check keeps it once downloaded.
    $this->said = function (string $version = '0.1.0-rc.14'): void {
        $read = WordsFormat::inFolder(WhatsNew::folder('0.1.0-rc.14'));
        DB::table('teme_release_words')->insert(['version' => $version, 'source' => 'x', 'words' => json_encode($read['words']), 'pictures' => json_encode(array_map(fn (?string $bytes): ?string => $bytes === null ? null : base64_encode($bytes), $read['pictures']))]);
    };
    $this->deployed = fn (string $version, int $hoursAgo, array $more = []) => DB::table('deploy_runs')->insert([
        'id' => strtolower((string) Str::ulid()), 'version' => $version, 'revision' => null, 'tagged' => true,
        'outcome' => 'deployed', 'exit_code' => 0, 'sentence' => 'Deployed.', 'backup_run_id' => null, 'report' => '{}',
        'started_at' => now()->subHours($hoursAgo)->subMinutes(4), 'finished_at' => now()->subHours($hoursAgo), ...$more,
    ]);
    $this->seen = fn (mixed $page, string $text): mixed => cmWaitUntil($page, 'document.body.innerText.includes('.json_encode($text, JSON_THROW_ON_ERROR).')');

    // Warm the screen before the browser's first visit (I-638, B-356).
    $this->actingAs($this->admin)->get(route('tools.updates.index'))->assertOk();
});

it('passes axe on Tools › Updates with everything it can show, every target 24 pixels or more, wide and on a phone', function (string $scheme, int $width): void {
    ($this->said)();
    ($this->deployed)('0.1.0-rc.13', 3, ['backup_run_id' => 'run-1']);
    ($this->deployed)('0.1.0-rc.12', 30);
    lscrPrefer($this->admin, ['appearance.mode' => $scheme]);

    $page = cmNavigate(cmSignIn($this->admin)->resize($width, 900), '/admin/tools/updates');
    ($this->seen)($page, 'Teme 0.1.0-rc.15 is ready');
    cmNoAccessibilityIssues($page, 3);

    $screen = cmSmallTargets($page);

    expect($screen['small'])->toBe([])
        ->and($screen['checked'])->toBeGreaterThan(0)
        ->and($page->script('() => Math.max(0, document.documentElement.scrollWidth - document.documentElement.clientWidth)'))->toBe(0);
})->with([['light', 1280], ['dark', 375]]);

it('says what an update means in a few lines, and nothing of settings, commands or another host (issue 1920)', function (): void {
    $page = cmSignIn($this->admin)->navigate('/admin/tools/updates');
    ($this->seen)($page, 'Teme 0.1.0-rc.15 is ready');
    $page->assertSee('You have 0.1.0-rc.13.')
        ->assertSee('It takes several minutes. Readers can’t open the site for part of it.')
        ->assertSee('Your site is backed up first if the update changes the database.')
        ->assertSee('You can go back to 0.1.0-rc.13 afterwards.')
        ->assertSee('It carries security fixes, so update soon.')
        ->assertScript('document.querySelector(\'[data-test="update-guide"]\').href', 'https://temecms.com/docs/updating-and-rolling-back/')
        // Nobody is sent to GitHub to read what is new.
        ->assertScript("[...document.querySelectorAll('main a')].some((link) => link.href.includes('github.com'))", false);

    foreach (['Dokploy', 'TEME_', 'php artisan', 'Technical details', 'migration', '102fb4f'] as $gone) {
        $page->assertDontSee($gone);
    }
});

it('shows what is new in a release’s own words: each picture, where it will be, and the small things (issue 1918)', function (): void {
    ($this->said)('0.1.0-rc.15');
    DB::table('teme_releases')->where('version', '0.1.0-rc.14')->delete();

    $page = cmSignIn($this->admin)->navigate('/admin/tools/updates');
    ($this->seen)($page, 'Give your older posts another day');
    cmWaitUntil($page, "(() => { const picture = document.querySelector('[data-test=\"updates-highlight\"] img'); picture?.scrollIntoView(); return picture?.complete === true && picture.naturalWidth === 320; })()");
    $page->assertSee('You’ll find it in Structure › Regions.')
        ->assertScript("document.querySelector('[data-test=\"updates-highlight\"] img').alt", 'Featured posts, with Latest, Random and Chosen to choose from')
        ->assertScript("document.querySelectorAll('[data-test=\"updates-small\"] li').length", 3)
        ->assertDontSee('Show me')
        ->click('Show 2 more')
        ->assertScript("document.querySelectorAll('[data-test=\"updates-small\"] li').length", 5);
});

it('opens a section for each version when the site is behind, the newest first', function (): void {
    ($this->said)();

    $page = cmSignIn($this->admin)->navigate('/admin/tools/updates');
    ($this->seen)($page, 'What’s new in 2 versions');
    // 0.1.0-rc.15 says nothing of itself: the changelog's words stand there.
    $page->assertSee('Sign-in says less')->assertDontSee('Give your older posts another day')
        ->click('[data-test="updates-news-0.1.0-rc.14"] h3 button');
    ($this->seen)($page, 'Give your older posts another day');
});

it('keeps the words after the update, and opens the screen of each (issue 1918)', function (): void {
    DB::table('teme_releases')->where('version', '0.1.0-rc.15')->delete();
    config(['teme.version' => '0.1.0-rc.14']);

    $page = cmSignIn($this->admin)->navigate('/admin/tools/updates');
    ($this->seen)($page, 'You have the newest version');
    $page->assertSee('What’s new in 0.1.0-rc.14')->assertDontSee('You’ll find it in');
    cmNoAccessibilityIssues($page, 3);
    $page->click('[data-test="updates-highlight"]:nth-child(2) a')->assertPathIs('/admin/navigation');
});

it('says so when an older release carries security fixes and the newest does not', function (): void {
    DB::table('teme_releases')->where('version', '0.1.0-rc.15')->update(['security' => false]);
    DB::table('teme_releases')->where('version', '0.1.0-rc.14')->update(['security' => true]);

    cmSignIn($this->admin)
        ->navigate('/admin/tools/updates')
        ->assertSee('0.1.0-rc.14 carries security fixes. Updating to 0.1.0-rc.15 brings them too.');
});

it('words the screen for a site that has never checked, and for checks that are off', function (): void {
    DB::table('update_checks')->delete();
    DB::table('teme_releases')->delete();

    cmSignIn($this->admin)
        ->navigate('/admin/tools/updates')
        ->assertSee('Teme hasn’t looked for new versions yet.')
        ->assertDontSee('You have the newest version')
        ->assertPresent('[data-test="update-check-now"]');

    config(['teme.updates.check' => false]);

    cmSignIn($this->admin)
        ->navigate('/admin/tools/updates')
        ->assertSee('Looking for new versions is switched off on this server, so Teme can’t say whether a newer one is out.')
        ->assertNotPresent('[data-test="update-check-now"]');
});

it('looks now when asked, waits for the scheduler, and says what it found (issue 1920)', function (): void {
    $page = cmSignIn($this->admin)->navigate('/admin/tools/updates');
    ($this->seen)($page, 'Teme last looked for new versions on');
    $page->click('[data-test="update-check-now"]');
    ($this->seen)($page, 'Looking…');

    updOperator();
    Http::swap(new Factory);
    updFake(Http::response([updItem('0.1.0-rc.16'), updItem('0.1.0-rc.13')], 200));
    app(CheckForUpdates::class)->run();
    app()->forgetInstance(Elevation::class);
    Http::allowStrayRequests();

    ($this->seen)($page, 'Checked just now. Teme 0.1.0-rc.16 is the newest.');
    $page->assertSee('Teme 0.1.0-rc.16 is ready')->assertDontSee('Looking…');
});

it('lets a person try when only the host’s last check says no, and says when none can run (issue 1919)', function (): void {
    $refuses = fn () => cache()->put(PlatformCheck::KEY, ['refusal' => 'Stackstead refused the deploy token.', 'checkedAt' => now()->toIso8601String(), 'since' => now()->subHour()->toIso8601String()], now()->addDay());
    $refuses();
    DB::table('teme_updates')->insert(['id' => strtolower((string) Str::ulid()), 'kind' => 'update', 'from_version' => '0.1.0-rc.12', 'to_version' => '0.1.0-rc.13', 'status' => 'done', 'steps' => '[]', 'requested_at' => now()->subHours(3), 'started_at' => now()->subHours(3), 'finished_at' => now()->subHours(3)]);

    $page = cmSignIn($this->admin)->navigate('/admin/tools/updates');
    ($this->seen)($page, 'Teme’s last check didn’t work');
    $page->assertSee('Stackstead refused the deploy token.')
        ->assertSee('But an update went through on')
        ->assertDontSee('Updates can’t run')
        ->assertScript('document.querySelector(\'[data-test="update-now"]\').disabled', false);
    cmNoAccessibilityIssues($page, 3);

    // Another went through while the host still said so: the check is wrong, and the page stops saying it.
    DB::table('teme_updates')->update(['finished_at' => now()->subMinutes(5)]);
    $page->navigate('/admin/tools/updates');
    ($this->seen)($page, 'Teme 0.1.0-rc.15 is ready');
    $page->assertNotPresent('[data-test="updates-cannot-run"]');
});

it('turns the update button on, and off with the reason when the newest needs maintenance mode', function (): void {
    cmSignIn($this->admin)->navigate('/admin/tools/updates')
        ->assertSee('Update now')
        ->assertScript('document.querySelector(\'[data-test="update-now"]\').disabled', false);

    DB::table('teme_releases')->where('version', '0.1.0-rc.15')->update(['maintenance' => true]);

    cmSignIn($this->admin)->navigate('/admin/tools/updates')
        ->assertSee('Teme 0.1.0-rc.15 needs maintenance mode while it deploys, so this update is done by hand: see How updates work.')
        ->assertDontSee('You can go back to')
        ->assertScript('document.querySelector(\'[data-test="update-now"]\').disabled', true);
});

it('lists the last updates: one line for each move, what runs now, what didn’t work and why, and the rest on asking', function (): void {
    DB::table('update_checks')->where('id', 1)->update(['error' => 'Teme couldn’t reach GitHub. It asks again within the hour.', 'succeeded_at' => now()->subDays(2)]);
    // The same version deployed twice, as a restart does, is one update.
    ($this->deployed)('0.1.0-rc.13', 1);
    ($this->deployed)('0.1.0-rc.13', 5, ['backup_run_id' => 'run-1']);
    ($this->deployed)('0.1.0-rc.12', 6, ['outcome' => 'busy', 'exit_code' => 1, 'sentence' => 'Another deploy was running, so this one changed nothing.']);
    ($this->deployed)('0.1.0-rc.12', 30);
    ($this->deployed)('0.1.0-rc.11', 60);
    ($this->deployed)('0.1.0-rc.10', 90);

    $page = cmSignIn($this->admin)->navigate('/admin/tools/updates');
    ($this->seen)($page, 'Your last updates');
    $lines = fn (): array => (array) $page->script("() => [...document.querySelectorAll('[data-test=\"updates-past\"] li')].map((line) => line.querySelector('.font-medium').textContent + (line.textContent.includes('running now') ? ' now' : '') + (line.textContent.includes('didn’t work') ? ' failed' : ''))");

    expect($lines())->toBe(['Teme 0.1.0-rc.13 now', 'Teme 0.1.0-rc.12 failed', 'Teme 0.1.0-rc.12']);
    $page->assertSee('Another deploy was running, so this one changed nothing.')
        ->assertSee('Teme couldn’t reach GitHub. It asks again within the hour.')
        ->click('Show all 5');
    expect($lines())->toHaveCount(5);
});

it('names the newest release when the build is untagged', function (): void {
    // Its own test: a second sign-in in one test landed on the login page.
    config(['teme.tagged' => false, 'teme.version' => '0.1.0']);

    cmSignIn($this->admin)->navigate('/admin/tools/updates')
        ->assertSee('The newest release is Teme 0.1.0-rc.15, published');
});
