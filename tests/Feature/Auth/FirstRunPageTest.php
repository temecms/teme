<?php

declare(strict_types=1);

use App\Domain\Backups\Jobs\BringSiteJob;
use App\Domain\Backups\Operations\Input\PruneSiteMovesInput;
use App\Domain\Backups\Operations\Input\StartSiteMoveInput;
use App\Domain\Backups\Operations\PruneSiteMoves;
use App\Domain\Backups\Operations\StartSiteMove;
use App\Domain\Backups\SiteMoves;
use App\Domain\Backups\Tools\BackupSnapshots;
use App\Domain\Users\SetupCode;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
    RateLimiter::clear('first-run:127.0.0.1');
    Storage::fake('local');
});

/**
 * @return array<string, string>
 */
function frForm(array $overrides = []): array
{
    return [
        'code' => app(SetupCode::class)->forThisSite(),
        'site_title' => 'The Garden City Ledger',
        'timezone' => 'Africa/Lagos',
        'name' => 'Ada Obi',
        'email' => 'ada@example.com',
        'password' => 'a-brand-new-long-passphrase',
        'password_confirmation' => 'a-brand-new-long-passphrase',
        ...$overrides,
    ];
}

/**
 * @return list<string>
 */
function frMoveFiles(): array
{
    return array_values(array_filter(Storage::disk('local')->files('moves'), fn (string $file): bool => ! str_starts_with($file, 'moves/expiry.')));
}

it('shows the setup page while no account exists', function (): void {
    $this->get(route('first-run.show'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('auth/set-up')
            ->where('timezones', DateTimeZone::listIdentifiers())
            ->has('passwordRules'));
});

it('opens the backup choice with a secure move cookie and stores only a token hash', function (): void {
    Storage::fake('local');
    $response = $this->post(route('first-run.store'), [
        'code' => app(SetupCode::class)->forThisSite(),
        'setup_choice' => 'bring',
    ]);

    $response->assertRedirect('/admin/setup/bring')->assertCookie('teme_move');
    $cookie = $response->getCookie('teme_move');
    expect($cookie->isSecure())->toBeTrue()
        ->and($cookie->isHttpOnly())->toBeTrue()
        ->and($cookie->getSameSite())->toBe('strict')
        ->and($cookie->getExpiresTime())->toBe(now()->addHours(2)->timestamp);

    $records = frMoveFiles();
    expect($records)->toHaveCount(1)
        ->and(Storage::disk('local')->get($records[0]))->not->toContain($cookie->getValue());

    $this->withCookie('teme_move', $cookie->getValue())
        ->get('/admin/setup/bring')
        ->assertOk();
    $this->assertGuest();
    expect(User::query()->count())->toBe(0);
});

it('rejects the backup choice with a wrong setup code and writes no move record', function (): void {
    Storage::fake('local');

    $this->post(route('first-run.store'), ['code' => 'wrong', 'setup_choice' => 'bring'])
        ->assertSessionHasErrors('code')
        ->assertCookieMissing('teme_move');

    expect(frMoveFiles())->toBe([])
        ->and(RateLimiter::attempts('first-run:127.0.0.1'))->toBe(1);
    $this->assertGuest();
});

it('counts guesses across both ways of setting up the site', function (): void {
    Storage::fake('local');

    foreach (range(1, 5) as $try) {
        $this->post(route('first-run.store'), frForm(['code' => 'wrong']));
    }

    $this->post(route('first-run.store'), [
        'code' => app(SetupCode::class)->forThisSite(),
        'setup_choice' => 'bring',
    ])->assertSessionHasErrors('code')->assertCookieMissing('teme_move');

    expect(session('errors')->first('code'))->toStartWith('Too many tries.')
        ->and(frMoveFiles())->toBe([]);
});

it('requires a valid move cookie to open the backup choice', function (): void {
    $this->get('/admin/setup/bring')->assertRedirect(route('first-run.show'));

    $this->withCookie('teme_move', 'invalid')
        ->get('/admin/setup/bring')
        ->assertRedirect(route('first-run.show'));
});

it('points the sign-in page to the setup page while no account exists, and only then', function (): void {
    $this->get(route('login'))->assertOk()->assertInertia(fn (Assert $page) => $page->where('firstRun', true));

    User::factory()->create();

    $this->get(route('login'))->assertOk()->assertInertia(fn (Assert $page) => $page->where('firstRun', false));
});

it('signs the new administrator in and lands on the dashboard', function (): void {
    $this->post(route('first-run.store'), frForm())
        ->assertRedirect(route('dashboard'))
        ->assertInertiaFlash('toast.message', 'Your site is set up. Next, turn on two-factor sign-in in Account › Security.');

    $this->assertAuthenticatedAs(User::query()->sole());
});

it('says the code is wrong, keeps the visitor out and writes nothing', function (): void {
    $this->post(route('first-run.store'), frForm(['code' => 'AAAA-AAAA-AAAA-AAAA']))
        ->assertSessionHasErrors(['code' => 'That setup code isn’t right. Copy it from the deploy log, or run php artisan teme:setup-code on the server.']);

    $this->assertGuest();
    expect(User::query()->count())->toBe(0)
        ->and(session()->getOldInput('code'))->toBeNull();
});

it('stops guessing after five wrong codes a minute', function (): void {
    foreach (range(1, 5) as $try) {
        $this->post(route('first-run.store'), frForm(['code' => 'AAAA-AAAA-AAAA-AAAA']));
    }

    $this->post(route('first-run.store'), frForm())
        ->assertSessionHasErrors('code');

    $this->assertGuest();
    expect(User::query()->count())->toBe(0)
        ->and(session('errors')->first('code'))->toStartWith('Too many tries.');
});

it('still stops guessing when each wrong code comes with an invalid email', function (): void {
    foreach (range(1, 5) as $try) {
        // Whichever field it names, a wrong code's try is never given back.
        $this->post(route('first-run.store'), frForm(['code' => 'AAAA-AAAA-AAAA-AAAA', 'email' => 'not-an-address']))
            ->assertSessionHasErrors();
    }

    $this->post(route('first-run.store'), frForm())
        ->assertSessionHasErrors('code');

    $this->assertGuest();
    expect(User::query()->count())->toBe(0)
        ->and(session('errors')->first('code'))->toStartWith('Too many tries.');
});

it('lets the owner fix a mistyped password more than five times with the right code', function (): void {
    foreach (range(1, 6) as $try) {
        $this->post(route('first-run.store'), frForm(['password_confirmation' => 'a-different-long-passphrase']))
            ->assertSessionHasErrors('password')
            ->assertSessionDoesntHaveErrors('code');
    }

    $this->assertGuest();
    expect(User::query()->count())->toBe(0);
});

it('closes for good once any account exists, by this page or the command', function (string $how): void {
    $how === 'page'
        ? $this->post(route('first-run.store'), frForm())
        : User::factory()->create(['invited_at' => now()]);
    auth()->logout();

    $this->get(route('first-run.show'))
        ->assertRedirect(route('login'))
        ->assertSessionHas('status', 'This site is already set up. Sign in to continue.');

    $this->post(route('first-run.store'), frForm(['email' => 'someone@example.com']))
        ->assertRedirect(route('login'));

    expect(User::query()->where('email', 'someone@example.com')->exists())->toBeFalse();
})->with(['page', 'command']);

it('is not offered to someone signed in', function (): void {
    $this->actingAs(User::factory()->create())
        ->get(route('first-run.show'))
        ->assertRedirect();
});

it('answers a list where a field expects text with a field error, never a server error, and counts the try', function (string $field): void {
    $this->post(route('first-run.store'), frForm([$field => ['x']]))
        ->assertRedirect()
        ->assertSessionHasErrors($field);

    $this->assertGuest();
    expect(User::query()->count())->toBe(0)
        ->and(RateLimiter::attempts('first-run:127.0.0.1'))->toBe(1);
})->with(['code', 'email']);

/**
 * @return array<string, string>
 */
function frStorage(): array
{
    return [
        'endpoint' => 'https://storage.example.com',
        'bucket' => 'garden-city',
        'folder' => 'backups',
        'region' => 'us-west-2',
        'access_key_id' => 'test-s3-access-id',
        'secret_access_key' => 'test-s3-secret',
        'recovery_key' => '1234-1234-1234-1234-1234-1234-1234-1234',
    ];
}

it('guards S3 discovery before running a storage request', function (): void {
    Process::fake();
    Storage::fake('local');

    $this->post('/admin/setup/bring', frStorage())
        ->assertRedirect(route('first-run.show'));

    Process::assertNothingRan();
    expect(Storage::disk('local')->allFiles())->toBe([]);
});

it('reports a wrong recovery key on its own field without keeping the credentials', function (): void {
    Storage::fake('local');
    config(['teme.backups.restic' => PHP_BINARY]);
    Process::fake(fn () => Process::result(exitCode: 12));

    $token = $this->post(route('first-run.store'), [
        'code' => app(SetupCode::class)->forThisSite(),
        'setup_choice' => 'bring',
    ])->getCookie('teme_move')->getValue();

    $this->withCookie('teme_move', $token)
        ->from('/admin/setup/bring')
        ->post('/admin/setup/bring', frStorage())
        ->assertSessionHasErrors('recovery_key');

    expect(session()->getOldInput('recovery_key'))->toBeNull()
        ->and(session()->getOldInput('access_key_id'))->toBeNull()
        ->and(session()->getOldInput('secret_access_key'))->toBeNull()
        ->and(frMoveFiles())->toHaveCount(1);
});

it('says the storage refused the key only when it did, and otherwise what to check', function (string $said, string $words): void {
    Storage::fake('local');
    config(['teme.backups.restic' => PHP_BINARY]);
    Process::fake(fn () => Process::result(errorOutput: json_encode(['message_type' => 'exit_error', 'code' => 1, 'message' => $said]), exitCode: 1));

    $token = $this->post(route('first-run.store'), [
        'code' => app(SetupCode::class)->forThisSite(),
        'setup_choice' => 'bring',
    ])->getCookie('teme_move')->getValue();

    $this->withCookie('teme_move', $token)
        ->from('/admin/setup/bring')
        ->post('/admin/setup/bring', frStorage())
        ->assertSessionHasErrors(['place' => $words]);
})->with([
    'the key refused' => ['Fatal: unable to open config file: Stat: Access Denied.', 'The storage refused the access key. Check both parts of it, and that it may read this bucket.'],
    'an address that doesn’t answer' => ['Fatal: unable to open config file: Stat: dial tcp: lookup s3.example.invalid: no such host', 'Teme couldn’t read the backups at that address. Check the storage address, the bucket and the region, then try again.'],
]);

it('lists complete S3 backups newest first using only read-only calls', function (): void {
    Storage::fake('local');
    config(['teme.backups.restic' => PHP_BINARY]);
    $runs = [];
    foreach (['older' => '2026-10-12T12:00:00Z', 'newer' => '2026-10-13T12:00:00Z'] as $run => $time) {
        foreach (BackupSnapshots::PARTS as $part) {
            $runs[] = [
                'id' => hash('sha256', $run.$part),
                'time' => $time,
                'tags' => [BackupSnapshots::TAG, BackupSnapshots::RUN_TAG.$run, $part],
            ];
        }
    }
    $source = frStorage();

    Process::fake(function (PendingProcess $process) use ($runs, $source) {
        expect($process->command)->toContain('--no-lock')
            ->not->toContain($source['access_key_id'], $source['secret_access_key'], $source['recovery_key']);
        expect($process->environment['AWS_ACCESS_KEY_ID'])->toBe($source['access_key_id'])
            ->and($process->environment['AWS_SECRET_ACCESS_KEY'])->toBe($source['secret_access_key'])
            ->and($process->environment['RESTIC_PASSWORD'])->toBe($source['recovery_key']);

        if (in_array('snapshots', $process->command, true)) {
            return Process::result(json_encode($runs, JSON_THROW_ON_ERROR));
        }

        expect($process->command)->toContain('dump', BackupSnapshots::MANIFEST_FILE);

        return Process::result(json_encode([
            'format' => 1,
            'teme' => '1.24.6',
            'database' => ['tables' => ['users' => 3, 'contents' => 6]],
            'media' => ['files' => 5, 'bytes' => 1048576],
            'theme' => ['code' => 'default'],
        ], JSON_THROW_ON_ERROR));
    });

    $token = $this->post(route('first-run.store'), [
        'code' => app(SetupCode::class)->forThisSite(),
        'setup_choice' => 'bring',
    ])->getCookie('teme_move')->getValue();

    $this->withCookie('teme_move', $token)
        ->post('/admin/setup/bring', $source)
        ->assertRedirect('/admin/setup/bring');

    $response = $this->get('/admin/setup/bring')
        ->assertInertia(fn (Assert $page) => $page->component('auth/check-backup')
            ->has('backups', 2)
            ->where('backups.0.id', 'newer')
            ->where('backups.0.people', 3)
            ->where('backups.0.content', 6)
            ->where('backups.0.files', 5)
            ->where('backups.1.id', 'older'));

    $stored = frMoveFiles();
    expect($stored)->toHaveCount(2);
    foreach ([$source['access_key_id'], $source['secret_access_key'], $source['recovery_key']] as $secret) {
        $response->assertDontSee($secret);
        foreach ($stored as $file) {
            expect(Storage::disk('local')->get($file))->not->toContain($secret);
        }
    }

    $this->get('/admin/setup/bring?change=1')
        ->assertInertia(fn (Assert $page) => $page->component('auth/find-backup'));
});

it('removes expired move credentials without discarding a current record', function (): void {
    Storage::fake('local');
    $moves = app(SiteMoves::class);
    $id = $moves->authorizedId($moves->open());
    $moves->saveDiscovery($id, frStorage(), []);
    $this->travel(61)->minutes();

    expect(fn () => app(PruneSiteMoves::class)->execute(new PruneSiteMovesInput))
        ->toThrow(AuthorizationException::class);
    Storage::disk('local')->assertExists("moves/{$id}.secrets");

    $this->artisan('teme:site-move:prune')->assertSuccessful();
    Storage::disk('local')->assertMissing("moves/{$id}.secrets");
    Storage::disk('local')->assertExists("moves/{$id}.json");

    $this->travel(24)->hours();
    $this->artisan('teme:site-move:prune')->assertSuccessful();
    Storage::disk('local')->assertMissing("moves/{$id}.json");
});

it('queues the selected move once and gives progress to its token holder during maintenance', function (): void {
    Storage::fake('local');
    Queue::fake([BringSiteJob::class]);
    $moves = app(SiteMoves::class);
    $token = $moves->open();
    $id = $moves->authorizedId($token);
    $source = frStorage();
    $moves->saveDiscovery($id, $source, [['id' => 'newest', 'problems' => []]]);
    $choice = ['backup' => 'newest', 'site_role' => 'copy'];

    $this->post('/admin/setup/bring/start', $choice)->assertRedirect(route('first-run.show'));
    Queue::assertNothingPushed();

    $this->withCookie('teme_move', $token)
        ->post('/admin/setup/bring/start', $choice)
        ->assertRedirect('/admin/setup/bring/progress');

    Queue::assertPushed(BringSiteJob::class, function (BringSiteJob $job) use ($id, $source): bool {
        expect(serialize($job))->not->toContain($source['access_key_id'], $source['secret_access_key'], $source['recovery_key']);

        return $job->id === $id;
    });

    $this->from('/admin/setup/bring')
        ->post('/admin/setup/bring/start', $choice)
        ->assertSessionHasErrors('backup');
    Queue::assertPushed(BringSiteJob::class, 1);

    app()->maintenanceMode()->activate(['status' => 503]);

    try {
        $this->withCredentials()->getJson('/admin/setup/bring/progress')
            ->assertOk()
            ->assertExactJson(['state' => 'queued', 'step' => 0, 'message' => null, 'copy' => true, 'summary' => null]);

        $this->withCookie('teme_move', 'wrong')->getJson('/admin/setup/bring/progress')->assertNotFound();
    } finally {
        app()->maintenanceMode()->deactivate();
    }
});

it('clears the keys on failure and retries with the backup and site role it saved', function (): void {
    Storage::fake('local');
    Queue::fake([BringSiteJob::class]);
    config(['teme.backups.restic' => PHP_BINARY]);
    $moves = app(SiteMoves::class);
    $token = $moves->open();
    $id = $moves->authorizedId($token);
    $source = frStorage();
    $moves->saveDiscovery($id, $source, [['id' => 'chosen', 'problems' => []]]);
    $moves->queue($id, 'chosen', true);
    $moves->begin($id);
    $moves->finish($id, false, 'The test move stopped.', null);

    expect($moves->source($id))->toBeNull();
    $this->withCookie('teme_move', $token)->get('/admin/setup/bring?retry=1')
        ->assertInertia(fn (Assert $page) => $page->component('auth/find-backup')->where('retry', true)
            ->where('location', collect($source)->only(['endpoint', 'bucket', 'folder', 'region'])->all()));
    $this->get('/admin/setup/bring?change=1')
        ->assertInertia(fn (Assert $page) => $page->where('retry', false));

    $snapshots = [];
    foreach (['newest' => '2026-10-13T12:00:00Z', 'chosen' => '2026-10-12T12:00:00Z'] as $run => $time) {
        foreach (BackupSnapshots::PARTS as $part) {
            $snapshots[] = [
                'id' => hash('sha256', $run.$part),
                'time' => $time,
                'tags' => [BackupSnapshots::TAG, BackupSnapshots::RUN_TAG.$run, $part],
            ];
        }
    }

    Process::fake(fn (PendingProcess $process) => Process::result(json_encode(
        in_array('snapshots', $process->command, true) ? $snapshots : ['format' => 1, 'teme' => '1.24.6'],
        JSON_THROW_ON_ERROR,
    )));

    $this->post('/admin/setup/bring', [...$source, 'retry' => true, 'backup' => 'newest', 'site_role' => 'real'])
        ->assertRedirect('/admin/setup/bring/progress');

    Queue::assertPushed(BringSiteJob::class, 1);
    expect($moves->read($id))->toMatchArray(['state' => 'queued', 'backup' => 'chosen', 'copy' => true]);
});

it('takes the storage address as providers show it, adding https:// (issue 1247)', function (): void {
    config(['teme.backups.restic' => PHP_BINARY]);
    $commands = [];
    Process::fake(function (PendingProcess $process) use (&$commands) {
        $commands[] = implode(' ', $process->command).' '.implode(' ', array_values($process->environment ?? []));

        return Process::result(exitCode: 10);
    });

    $token = $this->post(route('first-run.store'), [
        'code' => app(SetupCode::class)->forThisSite(),
        'setup_choice' => 'bring',
    ])->getCookie('teme_move')->getValue();

    $this->withCookie('teme_move', $token)
        ->from('/admin/setup/bring')
        ->post('/admin/setup/bring', [...frStorage(), 'endpoint' => 's3.us-west-004.backblazeb2.com'])
        ->assertSessionHasErrors(['place' => 'The storage answered, but there’s no Teme backup there. Check the bucket and the folder: on the old site, they’re under Tools › Backups.'])
        ->assertSessionDoesntHaveErrors('endpoint');

    expect(implode("\n", $commands))->toContain('https://s3.us-west-004.backblazeb2.com');
});

it('keeps the copy-or-real choice of a move that stopped, and says it on the progress page (issue 1246)', function (): void {
    $moves = app(SiteMoves::class);
    $token = $this->post(route('first-run.store'), [
        'code' => app(SetupCode::class)->forThisSite(),
        'setup_choice' => 'bring',
    ])->getCookie('teme_move')->getValue();
    $id = (string) $moves->authorizedId($token);
    $found = [['id' => 'newest', 'made_at' => now()->toIso8601String(), 'problems' => [], 'content' => 150, 'files' => 1240, 'bytes' => 671088640, 'people' => 9, 'theme' => 'skin', 'plugins' => ['acme/links'], 'missing' => [], 'saved_keys' => true]];
    $moves->saveDiscovery($id, [...frStorage(), 'access_key_id' => 'i'], $found);
    $moves->queue($id, 'newest', false);

    $this->withCredentials()->withCookie('teme_move', $token)
        ->getJson('/admin/setup/bring/progress')
        ->assertOk()
        ->assertJsonPath('copy', false)
        ->assertJsonPath('summary.content', 150)
        ->assertJsonPath('summary.people', 9)
        ->assertJsonMissingPath('summary.access_key_id');

    $moves->finish($id, false, 'The storage stopped answering.', null);
    $moves->saveDiscovery($id, [...frStorage(), 'access_key_id' => 'i'], $found);

    $this->withCookie('teme_move', $token)
        ->get('/admin/setup/bring?review=1')
        ->assertInertia(fn (Assert $page) => $page->component('auth/check-backup')->where('chosen', 'real'));
});

it('writes one line an hour to the security log for an address that tries wrong codes (issue 190)', function (): void {
    $this->post(route('first-run.store'), frForm(['code' => 'wrong']));
    $this->post(route('first-run.store'), ['code' => 'wrong', 'setup_choice' => 'bring']);

    $lines = DB::table('security_events')->where('type', 'site.setup_code_refused')->get();

    expect($lines)->toHaveCount(1)
        ->and((int) $lines[0]->count)->toBe(2)
        ->and($lines[0]->ip)->toBe('127.0.0.1')
        ->and((string) $lines[0]->context)->not->toContain('wrong');
});

it('holds a half-restored site, and lets the browser that moved it try again, until the move is finished (issues 1482 and 1483)', function (): void {
    Storage::fake('local');
    $moves = app(SiteMoves::class);
    $token = $moves->open();
    $id = $moves->authorizedId($token);
    $moves->saveDiscovery($id, frStorage(), [['id' => 'chosen', 'problems' => []]]);
    $moves->queue($id, 'chosen', true);
    $moves->begin($id);
    $moves->finish($id, false, 'The test move stopped.', ['run' => 'chosen', 'safety' => null, 'safety_place' => null, 'since' => now()->toIso8601String()]);

    $this->withCookie('teme_move', $token)->get('/admin/setup/bring/progress')->assertOk()->assertCookie('teme_move', $token);
    $this->travel(3)->days();
    $this->artisan('teme:site-move:prune')->assertSuccessful();

    expect($moves->holdsSite())->toBeTrue()->and($moves->authorizedId($token))->toBe($id);
    $this->get('/')->assertStatus(503);
    $this->withCookie('teme_move', $token)->get('/admin/setup/bring?retry=1')->assertOk();

    // A restore from the terminal finished what the move began.
    $moves->settle();
    expect($moves->holdsSite())->toBeFalse()->and($moves->authorizedId($token))->toBeNull();
});

it('still ends a move that never started after two hours, and doesn’t renew its cookie (issue 1483)', function (): void {
    Storage::fake('local');
    $moves = app(SiteMoves::class);
    $token = $moves->open();

    $this->withCookie('teme_move', $token)->get('/admin/setup/bring')->assertOk()->assertCookieMissing('teme_move');
    $this->travel(121)->minutes();

    expect($moves->authorizedId($token))->toBeNull();
});

it('remembers that the site is half restored when a retry can’t be queued (issue 1572)', function (): void {
    Storage::fake('local');
    $moves = app(SiteMoves::class);
    $token = $moves->open();
    $id = $moves->authorizedId($token);
    $marker = ['run' => 'chosen', 'safety' => null, 'safety_place' => null, 'since' => now()->toIso8601String()];
    $moves->saveDiscovery($id, frStorage(), [['id' => 'chosen', 'problems' => []]]);
    $moves->queue($id, 'chosen', true);
    $moves->begin($id);
    $moves->finish($id, false, 'The test move stopped.', $marker);
    $moves->saveDiscovery($id, frStorage(), [['id' => 'chosen', 'problems' => []]]);
    Queue::shouldReceive('connection')->andThrow(new RuntimeException('The queue refuses new jobs.'));

    app(StartSiteMove::class)->execute(new StartSiteMoveInput($token, 'chosen', true));

    expect($moves->read($id))->toMatchArray(['state' => 'failed', 'unfinished' => $marker])->and($moves->holdsSite())->toBeTrue();
});
