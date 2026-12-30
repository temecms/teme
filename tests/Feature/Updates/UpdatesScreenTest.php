<?php

declare(strict_types=1);

use App\Domain\Support\Security\Elevation;
use App\Domain\Updates\CheckForUpdates;
use App\Domain\Updates\Operations\AskForReleaseCheck;
use App\Domain\Updates\ReleaseNotes;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Fixtures\Backups\HealthyBackups;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
    $this->admin = User::factory()->create()->assignRole('administrator');
    config([
        'teme.version' => '0.1.0-rc.13', 'teme.tagged' => true, 'teme.revision' => '102fb4f937d05d3bce9744d0f3bb00c590c45a7f',
        'teme.updates.channel' => null, 'teme.updates.check' => true, 'teme.updates.token' => 'github_pat_read_only',
    ]);
    updOperator();
    updFake(Http::response([
        updItem('0.1.0-rc.15', ['body' => "Two.\n\n### Security\n\n- **Sign-in** says less\n\n<!-- teme-release {\"format\":1,\"security\":true,\"maintenance\":false} -->"]),
        updItem('0.1.0-rc.14'),
        updItem('0.1.0-rc.13'),
    ], 200));
    app(CheckForUpdates::class)->run();
    app()->forgetInstance(Elevation::class);
});

it('shows administrators the version running, every newer release, the check and the deploys', function (): void {
    DB::table('deploy_runs')->insert([
        'id' => strtolower((string) Str::ulid()), 'version' => '0.1.0-rc.13', 'revision' => null,
        'outcome' => 'deployed', 'exit_code' => 0, 'sentence' => 'Deployed: no migration was waiting.', 'backup_run_id' => null,
        'report' => '{}', 'started_at' => now()->subMinute(), 'finished_at' => now(),
    ]);

    $this->actingAs($this->admin)->get('/admin/tools/updates')->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('tools/updates')
            ->where('running', ['version' => '0.1.0-rc.13', 'tagged' => true, 'revision' => '102fb4f937d0', 'channel' => 'prerelease', 'channelSet' => false])
            ->where('newer.0.version', '0.1.0-rc.15')
            ->where('newer.0.security', true)
            ->missing('newer.0.notes')
            ->where('newer.0.said', null)
            ->where('newer.0.changes', ['intro' => 'Two.', 'groups' => [['heading' => 'Security', 'items' => [['title' => 'Sign-in says less', 'words' => '']]]]])
            ->where('current', null)
            ->where('newer.1.version', '0.1.0-rc.14')
            ->has('newer', 2)
            ->where('newest.version', '0.1.0-rc.15')
            ->where('check.enabled', true)
            ->where('check.error', null)
            ->where('check.tokenSet', true)
            ->has('check.checkedAt')
            ->where('deploys.0.version', '0.1.0-rc.13')
            ->where('deploys.0.outcome', 'deployed')
            ->where('deploys.0.sentence', 'Deployed: no migration was waiting.')
            ->has('deploys.0.startedAt')
            ->has('deploys.0.migrations'));
});

it('refuses everyone without updates.manage', function (string $role): void {
    $this->actingAs(User::factory()->create()->assignRole($role))->get('/admin/tools/updates')->assertForbidden();
})->with(['editor', 'author', 'contributor']);

it('lists Updates on the Tools hub, after Jobs, for administrators', function (): void {
    $this->actingAs($this->admin)->get('/admin/tools')->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('tools.1', [
            'key' => 'updates',
            'label' => 'Updates',
            'icon' => 'download',
            'description' => 'The Teme this site runs, what is new, and updating from here.',
            'href' => '/admin/tools/updates',
        ]));
});

it('turns a release’s notes into plain text in sections, whatever markup they hold', function (): void {
    expect(ReleaseNotes::outline("Intro line one\nand two.\n\n## [x]\n\n### Added (1.13z)\n\n- `teme:x`, **bold** and [a link](https://example.org)\n* <script>alert(1)</script>\n\nAfter."))->toBe([
        ['heading' => null, 'paragraphs' => ['Intro line one and two.'], 'items' => []],
        ['heading' => '[x]', 'paragraphs' => [], 'items' => []],
        ['heading' => 'Added (1.13z)', 'paragraphs' => ['After.'], 'items' => ['teme:x, bold and a link', '<script>alert(1)</script>']],
    ])
        ->and(ReleaseNotes::outline(''))->toBe([]);
});

it('reads what a release brings from the changelog: its opening words, then each heading’s items, without the issues’ numbers (issue 1918)', function (): void {
    expect(ReleaseNotes::changes("Intro (#1).\n\n### Added\n\n- **Use several at once.** In a panel, tick **some** (#12, #34 and #56).\n- **Change a `word`:** as [here](https://example.org).\n\n### Fixed\n\n- A fix (#7)."))->toBe([
        'intro' => 'Intro.',
        'groups' => [
            ['heading' => 'Added', 'items' => [['title' => 'Use several at once', 'words' => 'In a panel, tick some.'], ['title' => 'Change a word: as here', 'words' => '']]],
            ['heading' => 'Fixed', 'items' => [['title' => 'A fix', 'words' => '']]],
        ],
    ])
        ->and(ReleaseNotes::changes(''))->toBe(['intro' => null, 'groups' => []])
        ->and(ReleaseNotes::changes('Only words.'))->toBe(['intro' => 'Only words.', 'groups' => []]);
});

it('asks the scheduler for a look at the releases, says that it waits, and has it looked once (issue 1920)', function (): void {
    $asked = fn (bool $asked) => $this->actingAs($this->admin)->get('/admin/tools/updates')->assertInertia(fn (Assert $page) => $page->where('check.asked', $asked));
    $asked(false);

    $this->actingAs($this->admin)->post('/admin/tools/updates/check')->assertRedirect('/admin/tools/updates');
    $asked(true);
    // This server asks nothing itself: the scheduler does, which has the token.
    Http::assertSentCount(1);

    updOperator();
    app(CheckForUpdates::class)->run();
    app()->forgetInstance(Elevation::class);
    $asked(false);
});

it('refuses Check now to anyone who may not update, and while checks are off', function (): void {
    $this->actingAs(User::factory()->create()->assignRole('editor'))->post('/admin/tools/updates/check')->assertForbidden();
    expect(AskForReleaseCheck::waiting())->toBeFalse();

    config(['teme.updates.check' => false]);
    $this->actingAs($this->admin)->post('/admin/tools/updates/check')->assertRedirect('/admin/tools/updates');
    expect(AskForReleaseCheck::waiting())->toBeFalse();
});

it('loads before the first check, with nothing known', function (): void {
    DB::table('update_checks')->delete();
    DB::table('teme_releases')->delete();

    $this->actingAs($this->admin)->get('/admin/tools/updates')->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('tools/updates')
            ->where('check.enabled', true)
            ->where('check.checkedAt', null)
            ->where('check.succeededAt', null)
            ->where('check.error', null)
            ->where('check.tokenSet', false)
            ->where('newest', null)
            ->has('newer', 0));
});

it('loads with the checks off', function (): void {
    config(['teme.updates.check' => false]);
    DB::table('update_checks')->delete();
    DB::table('teme_releases')->delete();

    $this->actingAs($this->admin)->get('/admin/tools/updates')->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('tools/updates')
            ->where('check.enabled', false)
            ->where('check.checkedAt', null)
            ->where('newest', null));
});

it('counts the migrations a deploy ran from its report', function (): void {
    DB::table('deploy_runs')->insert([
        'id' => strtolower((string) Str::ulid()), 'version' => '0.1.0-rc.13', 'revision' => null,
        'outcome' => 'deployed', 'exit_code' => 0, 'sentence' => 'Deployed.', 'backup_run_id' => null,
        'report' => json_encode(['migrations' => ['ran' => ['2027_01_01_000001_a', '2027_01_01_000002_b', '2027_01_01_000003_c']]]),
        'started_at' => now()->subMinute(), 'finished_at' => now(),
    ]);

    $this->actingAs($this->admin)->get('/admin/tools/updates')->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('deploys.0.migrations', 3));
});

it('carries no link on the banner while Tools › Updates itself is open, and keeps it elsewhere', function (): void {
    // Backups that are fine, so their own banner never outranks the update's.
    HealthyBackups::seed();

    $this->actingAs($this->admin)->get('/admin/tools/updates')->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('siteStatus.0.level', 'warning')
            ->where('siteStatus.0.message', 'Teme 0.1.0-rc.15 is available, with security fixes. This site runs 0.1.0-rc.13.')
            ->where('siteStatus.0.actionLabel', null)
            ->where('siteStatus.0.actionUrl', null));

    $this->actingAs($this->admin)->get('/admin/tools')->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('siteStatus.0.actionLabel', 'See the update')
            ->where('siteStatus.0.actionUrl', route('tools.updates.index')));
});

it('gives the screen what it needs to say an older release carries security fixes', function (): void {
    DB::table('teme_releases')->where('version', '0.1.0-rc.15')->update(['security' => false]);
    DB::table('teme_releases')->where('version', '0.1.0-rc.14')->update(['security' => true]);

    $this->actingAs($this->admin)->get('/admin/tools/updates')->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('newest.version', '0.1.0-rc.15')
            ->where('newest.security', false)
            ->where('newer.1.version', '0.1.0-rc.14')
            ->where('newer.1.security', true));
});

it('names the newest pre-release on an untagged build, which follows the pre-release channel', function (): void {
    config(['teme.tagged' => false, 'teme.version' => '0.1.0']);

    $this->actingAs($this->admin)->get(route('tools.updates.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('running.tagged', false)
            ->where('running.channel', 'prerelease')
            ->where('newest.version', '0.1.0-rc.15'));
});

it('says a backup comes first only where one does: with backups set up, and not the host’s (issue 1917)', function (): void {
    $says = fn (bool $first) => $this->actingAs($this->admin)->get('/admin/tools/updates')->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('backsUpFirst', $first));

    $says(false);
    HealthyBackups::seed();
    $says(true);
    config(['teme.backup_mode' => 'host']);
    $says(false);
});

it('gives how long the last update that went through took here, in whole minutes, and nothing before the first (issue 2006)', function (): void {
    $took = fn (?int $minutes) => $this->actingAs($this->admin)->get('/admin/tools/updates')->assertInertia(fn (Assert $page) => $page->where('lastTookMinutes', $minutes));
    $ran = fn (string $status, int $daysAgo, int $seconds) => DB::table('teme_updates')->insert([
        'id' => strtolower((string) Str::ulid()), 'kind' => 'update', 'from_version' => '0.1.0-rc.12', 'to_version' => '0.1.0-rc.13', 'status' => $status, 'steps' => '[]',
        'requested_at' => now()->subDays($daysAgo)->subHour(), 'started_at' => now()->subDays($daysAgo)->subSeconds($seconds), 'finished_at' => now()->subDays($daysAgo),
    ]);

    $took(null);
    $ran('failed', 1, 30);
    $took(null);
    $ran('done', 40, 60);
    $took(1);
    $ran('done', 20, 369);
    $took(7);
});

it('says the host keeps a restore point, and that no backup runs before a migration, under TEME_BACKUPS=host', function (): void {
    $this->actingAs($this->admin)->get('/admin/tools/updates')->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('tools/updates')->where('hostKeepsRestorePoint', false));

    config(['teme.backup_mode' => 'host']);

    $this->actingAs($this->admin)->get('/admin/tools/updates')->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('tools/updates')->where('hostKeepsRestorePoint', true));
});
