<?php

declare(strict_types=1);

use App\Domain\Backups\Jobs\BringSiteJob;
use App\Domain\Backups\SiteMoves;
use App\Domain\Users\SetupCode;
use App\Http\Middleware\HoldUntilSetUp;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    // TestCase turns Vite off for PHP tests; a real browser needs core's built script and styles.
    $this->withVite();
    $this->seed(RoleSeeder::class);
    config(['teme.theme_paths' => []]);
    themeActivate('default');

    // Each request starts afresh, as on a real server.
    Event::listen(RequestHandled::class, function (): void {
        app()->forgetScopedInstances();
        auth()->forgetGuards();
        app('session.store')->flush();
        app('cookie')->flushQueuedCookies();
    });

    $this->seen = fn (mixed $page, string $text): mixed => cmWaitUntil($page, 'document.body.innerText.includes('.json_encode($text).')');
});

it('passes axe on the setup page, with nothing small, in the light and the dark scheme', function (string $scheme): void {
    $page = visit('/admin/setup');
    $page = $scheme === 'dark' ? $page->inDarkMode() : $page->inLightMode();
    ($this->seen)($page, 'Set up your site');

    $small = cmSmallTargets($page);

    expect(cmAxeViolations($page))->toBe([])
        ->and($small['small'])->toBe([])
        ->and($small['checked'])->toBeGreaterThan(0);
})->with(['light', 'dark']);

it('holds the public site with core’s page, which passes axe with nothing small and leads to the setup page', function (string $scheme): void {
    // The suite runs with the hold off (tests/TestCase.php); this case is about it.
    $this->withMiddleware(HoldUntilSetUp::class);

    $page = visit('/');
    $page = $scheme === 'dark' ? $page->inDarkMode() : $page->inLightMode();
    ($this->seen)($page, 'This site is being set up and will open soon.');

    $small = cmSmallTargets($page);

    expect(cmAxeViolations($page))->toBe([])
        ->and($small['small'])->toBe([])
        ->and($small['checked'])->toBeGreaterThan(0)
        ->and($page->script('() => document.querySelector("main[data-holding]") !== null'))->toBeTrue();

    $page->click('Set up the site');
    ($this->seen)($page, 'Set up your site');
    $page->assertPathIs('/admin/setup');
})->with(['light', 'dark']);

it('leads from the sign-in page to the setup page, makes the first administrator and lands on the dashboard', function (): void {
    $this->withMiddleware(HoldUntilSetUp::class);

    $page = visit('/admin/login');
    ($this->seen)($page, 'This site has no accounts yet.');
    // The admin's notice icon beside its words.
    expect($page->script('() => document.querySelector(\'[data-test="first-run-notice"] svg[aria-hidden="true"]\') !== null'))->toBeTrue();

    $page->click('Set up the site');
    ($this->seen)($page, 'Set up your site');
    $page->assertPathIs('/admin/setup')
        ->type('code', app(SetupCode::class)->forThisSite())
        ->type('site_title', 'The Garden City Ledger')
        ->type('name', 'Ada Obi')
        ->type('email', 'ada@example.com')
        ->type('password', 'a-brand-new-long-passphrase')
        ->type('password_confirmation', 'a-brand-new-long-passphrase')
        ->click('[data-test="set-up-button"]');

    ($this->seen)($page, 'Your site is set up. Next, turn on two-factor sign-in in Account › Security.');
    $page->assertPathIs('/admin');

    expect(User::query()->sole()->email)->toBe('ada@example.com');

    // The hold gives way to the theme's site at once.
    $page->navigate('/');
    ($this->seen)($page, 'The Garden City Ledger');
    expect($page->script('() => document.querySelector("main[data-holding]") === null'))->toBeTrue();
});

it('names the site’s shortest password under the field, counts while typing and stops a short password before it is sent', function (): void {
    cmSettings(['password_min_length' => 8], 'security');
    $page = visit('/admin/setup');
    ($this->seen)($page, 'Set up your site');

    expect($page->script('() => document.body.innerText.includes("At least 8 characters.")'))->toBeTrue()
        ->and($page->script('() => document.querySelector(\'[data-test="password-count"]\').textContent'))->toBe('');

    $page->type('password', 'short');
    ($this->seen)($page, '5 of at least 8 characters');

    // The count sits under the field; the show button stays centred on the field itself.
    expect($page->script(<<<'JS'
        () => {
            const input = document.querySelector('#password').getBoundingClientRect();
            const button = document.querySelector('#password').parentElement.querySelector('button').getBoundingClientRect();

            return Math.abs((input.top + input.height / 2) - (button.top + button.height / 2)) <= 1;
        }
        JS))->toBeTrue();

    // The field knows it is too short; the server says so under it if it is sent (issue 508).
    expect($page->script('() => document.querySelector("#password").validity.valid'))->toBeFalse()
        ->and($page->script('() => document.querySelector("#password").validationMessage'))->toBe('At least 8 characters.');

    $page->type('password', 'a-brand-new-long-passphrase');
    ($this->seen)($page, '27 of at least 8 characters');

    expect($page->script('() => document.querySelector("#password").validity.valid'))->toBeTrue();
});

it('says a wrong code is wrong, under its field, and stays on the setup page', function (): void {
    $page = visit('/admin/setup');
    ($this->seen)($page, 'Set up your site');

    $page->type('code', 'AAAA-AAAA-AAAA-AAAA')
        ->type('site_title', 'The Garden City Ledger')
        ->type('name', 'Ada Obi')
        ->type('email', 'ada@example.com')
        ->type('password', 'a-brand-new-long-passphrase')
        ->type('password_confirmation', 'a-brand-new-long-passphrase')
        ->click('[data-test="set-up-button"]');

    ($this->seen)($page, 'That setup code isn’t right.');
    expect($page->script('() => document.querySelector("#code").getAttribute("aria-invalid")'))->toBe('true')
        ->and($page->script('() => document.querySelector("#code").getAttribute("aria-describedby").split(" ").includes("code-error")'))->toBeTrue()
        ->and($page->script('() => document.querySelector("#site_title").hasAttribute("aria-invalid")'))->toBeFalse()
        ->and($page->script('() => document.querySelector("#code-help code")?.textContent'))->toBe('php artisan teme:setup-code');

    $page->assertPathIs('/admin/setup')
        ->assertSeeIn('#code-error', 'That setup code isn’t right. Copy it from the deploy log, or run php artisan teme:setup-code on the server.');

    expect(User::query()->count())->toBe(0);
});

it('names the product once in the setup page\'s brand row, at 1440', function (): void {
    $page = visit('/admin/setup')->resize(1440, 900);
    ($this->seen)($page, 'Set up your site');

    $page->assertScript('document.querySelector(\'[data-test="sign-in-brand"]\').innerText.split("Teme").length - 1 === 1');
});

it('shows the S3 fields after the backup choice at phone and computer width', function (int $width, int $height): void {
    Storage::fake('local');
    $page = visit('/admin/setup')->resize($width, $height);
    ($this->seen)($page, 'What do you want to do?');
    $page->assertPresent('#site_title')
        ->type('code', app(SetupCode::class)->forThisSite())
        ->click('#setup-bring');
    $page->assertNotPresent('#site_title')
        ->assertSee('Continue')
        ->click('[data-test="set-up-button"]');

    ($this->seen)($page, 'Find your backup');
    $page->assertPathIs('/admin/setup/bring')
        ->assertSee('Storage address')
        ->assertSee('Recovery key')
        ->assertDontSee('Kind of storage')
        ->assertDontSee('SFTP')
        ->assertSee('https:// is added for you.')
        ->assertSee('How to find each one')
        // The browser's own bubbles don't speak for Teme here (issues 1247, 1248).
        ->assertScript('document.querySelector(\'form\').noValidate === true')
        ->assertScript('document.querySelectorAll(\'form [required], form input[type="url"]\').length === 0');

    if ($width >= 1440) {
        // The whole form fits a computer screen without scrolling (issue 1248).
        $page->assertScript('document.scrollingElement.scrollHeight <= window.innerHeight');
    }
})->with([[390, 844], [1440, 900]]);

/** Opens the backup choice in the browser, then records backups found at a storage, as Find my backups would, for the move it made. */
function frbFound(mixed $test, mixed $page): string
{
    $page->type('code', app(SetupCode::class)->forThisSite())->click('#setup-bring')->click('[data-test="set-up-button"]');
    ($test->seen)($page, 'Find your backup');
    $id = basename((string) collect(Storage::disk('local')->files('moves'))->first(fn (string $file): bool => str_ends_with($file, '.json') && ! str_ends_with($file, 'expiry.json')), '.json');
    $backup = ['made_at' => now()->subHour()->toIso8601String(), 'problems' => [], 'content' => 1307, 'files' => 3308, 'bytes' => 885 * 1024 * 1024, 'people' => 9, 'theme' => 'skin', 'plugins' => ['acme/sharely'], 'missing' => [], 'saved_keys' => true];
    app(SiteMoves::class)->saveDiscovery($id, ['endpoint' => 'https://s3.example.org', 'bucket' => 'ledger', 'access_key_id' => 'id', 'secret_access_key' => 'secret', 'recovery_key' => 'key'], [
        ['id' => 'newest', ...$backup],
        ['id' => 'older', ...$backup, 'made_at' => now()->subDay()->toIso8601String()],
    ]);

    return $id;
}

it('shows what the chosen backup holds, starts as a copy, and follows the move on its progress page', function (int $width, int $height): void {
    Storage::fake('local');
    // The move waits for the long-jobs worker, which this test doesn't run.
    Queue::fake();
    $page = visit('/admin/setup')->resize($width, $height);
    ($this->seen)($page, 'What do you want to do?');
    $id = frbFound($this, $page);

    $page->navigate('/admin/setup/bring');
    ($this->seen)($page, 'Is this the one?');
    $page->assertSee('Nothing has been brought here yet.')
        ->assertSee('A copy, to check first')
        ->assertSee('The real site, from now on')
        ->assertSee('9')
        ->click('[data-test="bring-this-site"]');

    ($this->seen)($page, 'Bringing your site here');
    $page->assertSee('Step 1 of 5')
        ->assertSeeIn('[data-test="move-role"]', 'As a copy')
        ->assertScript('document.querySelectorAll(\'[data-test="move-steps"] li\').length === 5')
        ->assertSee('Check the backup')
        ->assertSee('Install the theme and plugins')
        ->assertSee('Come back to this address to see how it’s going.');

    $record = app(SiteMoves::class)->read($id);

    Queue::assertPushed(BringSiteJob::class, fn ($job): bool => $job->id === $id);

    expect($record['state'])->toBe('queued')
        ->and($record['backup'])->toBe('newest')
        ->and($record['copy'])->toBeTrue();
})->with([[390, 844], [1440, 900]]);

it('passes axe on Find your backup and Is this the one?, with nothing small, in the light and the dark scheme', function (string $scheme): void {
    Storage::fake('local');
    $page = visit('/admin/setup');
    $page = $scheme === 'dark' ? $page->inDarkMode() : $page->inLightMode();
    ($this->seen)($page, 'What do you want to do?');
    $page->type('code', app(SetupCode::class)->forThisSite())->click('#setup-bring')->click('[data-test="set-up-button"]');
    ($this->seen)($page, 'Find your backup');

    $find = [cmAxeViolations($page), cmSmallTargets($page)['small']];

    $id = basename((string) collect(Storage::disk('local')->files('moves'))->first(fn (string $file): bool => str_ends_with($file, '.json') && ! str_ends_with($file, 'expiry.json')), '.json');
    app(SiteMoves::class)->saveDiscovery($id, ['endpoint' => 'https://s3.example.org', 'bucket' => 'ledger', 'access_key_id' => 'id', 'secret_access_key' => 'secret', 'recovery_key' => 'key'], [
        ['id' => 'newest', 'made_at' => now()->toIso8601String(), 'problems' => [], 'content' => 3, 'files' => 2, 'bytes' => 2048, 'people' => 1, 'theme' => null, 'plugins' => [], 'missing' => [], 'saved_keys' => true],
    ]);
    $page->navigate('/admin/setup/bring');
    ($this->seen)($page, 'Is this the one?');

    expect($find)->toBe([[], []])
        ->and(cmAxeViolations($page))->toBe([])
        ->and(cmSmallTargets($page)['small'])->toBe([]);
})->with(['light', 'dark']);

it('says nothing of length on the setup page while the site sets no shortest password, the default since 2.0.1 (issue 1239)', function (): void {
    $page = visit('/admin/setup');
    ($this->seen)($page, 'Set up your site');
    $page->type('password', 'ab');

    expect($page->script('() => document.body.innerText.includes("At least")'))->toBeFalse()
        ->and($page->script('() => document.querySelector("#password").validity.valid'))->toBeTrue();
});

it('warns under a short password and holds the button back until it is ticked or longer (issue 1241)', function (string $scheme): void {
    $page = visit('/admin/setup');
    $page = $scheme === 'dark' ? $page->inDarkMode() : $page->inLightMode();
    ($this->seen)($page, 'Set up your site');
    $held = '() => document.querySelector(\'[data-test="set-up-button"]\').disabled';

    expect($page->script($held))->toBeFalse()
        ->and($page->script('() => document.querySelector(\'[data-test="short-password"]\')'))->toBeNull();

    $page->type('password', 'ab12');
    ($this->seen)($page, 'This password is short, so it’s easy to guess.');
    ($this->seen)($page, '4 characters');

    expect($page->script($held))->toBeTrue()
        ->and(cmAxeViolations($page))->toBe([])
        ->and(cmSmallTargets($page)['small'])->toBe([]);

    $page->click('#password-short');
    cmWaitUntil($page, '! document.querySelector(\'[data-test="set-up-button"]\').disabled');

    // A longer password takes the warning away; a short one again asks again.
    $page->type('password', 'a-brand-new-long-passphrase');
    cmWaitUntil($page, 'document.querySelector(\'[data-test="short-password"]\') === null');
    expect($page->script($held))->toBeFalse();

    $page->type('password', 'ab12');
    cmWaitUntil($page, 'document.querySelector(\'[data-test="set-up-button"]\').disabled');
    expect($page->script('() => document.querySelector("#password-short").getAttribute("aria-checked")'))->toBe('false');

    // Bringing a site asks for no password, so nothing is held back.
    $page->click('#setup-bring');
    cmWaitUntil($page, '! document.querySelector(\'[data-test="set-up-button"]\').disabled');
})->with(['light', 'dark']);

it('sets the site up with a short password once it is ticked', function (): void {
    cmSettings(['password_check_breached' => false], 'security');
    $page = visit('/admin/setup');
    ($this->seen)($page, 'Set up your site');

    $page->type('code', app(SetupCode::class)->forThisSite())
        ->type('site_title', 'The Garden City Ledger')
        ->type('name', 'Ada Obi')
        ->type('email', 'ada@example.com')
        ->type('password', 'ab12')
        ->type('password_confirmation', 'ab12')
        ->click('#password-short')
        ->click('[data-test="set-up-button"]');

    cmWaitUntil($page, 'location.pathname !== "/admin/setup"');
    expect(User::query()->where('email', 'ada@example.com')->exists())->toBeTrue();
});
