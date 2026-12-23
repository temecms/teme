<?php

declare(strict_types=1);

use App\Domain\Import\ImportRunState;
use App\Domain\Import\Models\ImportFile;
use App\Domain\Import\Models\ImportRun;
use App\Domain\Import\Models\ImportSource;
use App\Domain\Import\Phases\Content\ContentPhase;
use App\Domain\Import\Phases\Media\MediaPhase;
use App\Domain\Import\Planning\ImportAnalysis;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Pest\Browser\Playwright\Playwright;
use Tests\Fixtures\Import\FakeCompanion;
use Tests\Fixtures\Import\ImportRecords;

uses(RefreshDatabase::class);

/**
 * Waits until the JavaScript expression $condition is true on the page, for
 * as long as the plugin's own timeout: its assertions look once and answer
 * at once. Tools › Import's own copy of the shared wait, under its own name.
 */
function tiWaitUntil(mixed $page, string $condition): mixed
{
    $timeout = Playwright::timeout();
    $met = $page->script("async () => { const until = Date.now() + {$timeout}; while (Date.now() < until) { if ({$condition}) { return true; } await new Promise((resolve) => setTimeout(resolve, 50)); } return false; }");

    expect($met)->toBeTrue("The page did not satisfy [{$condition}] within {$timeout} ms.");

    return $page;
}

/**
 * The condition that an element matching $selector is on the page.
 */
function tiPresent(string $selector): string
{
    return 'document.querySelector('.json_encode($selector).') !== null';
}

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
    config(['teme.theme_paths' => [base_path('tests/Fixtures/themes/good')]]);
    themeActivate('good');
    $this->fake = importFake();
    importPeople();

    // Warm the screen before the browser's first visit (I-638).
    $this->actingAs($this->admin)->get('/admin/tools/import')->assertOk();
});

it('passes axe on Tools › Import and a site’s first steps, every target 24 pixels or more, in the light and dark schemes', function (string $scheme): void {
    lscrPrefer($this->admin, ['appearance.mode' => $scheme]);

    $page = cmSignIn($this->admin)->navigate('/admin/tools/import');
    tiWaitUntil($page, tiPresent('[data-test="import-way-connect"]'));
    $page->click('[data-test="import-way-connect-button"]');
    tiWaitUntil($page, tiPresent('[data-test="import-connect"]'));
    $page->assertSee('Install and activate the Teme Companion plugin');
    cmNoAccessibilityIssues($page, 3);
    $connect = cmSmallTargets($page);

    // The warning drawn too, so axe reads it in both schemes.
    $this->fake->items('analyze', tiReport(['content_types' => ['post_types' => ['idb_movie' => ['counts' => ['publish' => '500']]]]]));
    $source = importSource($this->admin);
    $page->navigate("/admin/tools/import/{$source->id}");
    tiWaitUntil($page, tiPresent('[data-test="import-start"]'));
    $page->assertSeeIn('[data-test="import-analysis"]', 'What comes across')
        ->assertSeeIn('[data-test="import-kinds"]', 'Posts')
        ->assertSeeIn('[data-test="import-warning"]', 'Most of this site’s addresses belong to custom types: 500 of 628 published items.');
    cmNoAccessibilityIssues($page, 3);
    $site = cmSmallTargets($page);

    expect($connect['small'])->toBe([])
        ->and($connect['checked'])->toBeGreaterThan(0)
        ->and($site['small'])->toBe([])
        ->and($site['checked'])->toBeGreaterThan(0);
})->with(['light', 'dark']);

it('connects a site, reads what comes across, confirms the password and starts the import, its choices kept (I-227)', function (): void {
    Queue::fake();

    $page = cmSignIn($this->admin)->navigate('/admin/tools/import');
    tiWaitUntil($page, tiPresent('[data-test="import-way-connect"]'));
    $page->click('[data-test="import-way-connect-button"]');
    tiWaitUntil($page, tiPresent('[data-test="import-connect"]'));
    $page->type('#import-address', FakeCompanion::SITE)
        ->type('#import-user-name', FakeCompanion::USER)
        ->type('#import-application-password', FakeCompanion::PASSWORD)
        ->click('[data-test="import-connect"]');

    tiWaitUntil($page, tiPresent('[data-test="import-start"]'));
    $page->assertSeeIn('[data-test="import-analysis"]', 'Movies')
        ->assertSeeIn('[data-test="import-analysis"]', 'A custom taxonomy. Teme can’t import these yet.')
        ->click('#import-host-0')
        ->click('[data-test="import-start"]');

    tiWaitUntil($page, tiPresent('#password'));
    $page->type('#password', 'password')
        ->click('[data-test="confirm-password-button"]');

    // Back from the password, the start carries on by itself, with the choices kept: no second Start.
    tiWaitUntil($page, tiPresent('[data-test="import-stop"]'));
    $page->assertSee('Started importing old.example.')
        ->assertSeeIn('[data-test="import-step"]', 'Import');

    $run = ImportRun::query()->sole();

    expect($run->state)->toBe(ImportRunState::Running)
        ->and($run->choices['outside_images'])->toBe(['cdn.partner.example']);
});
it('marks one current step on a site’s page, Choose once the plan has arrived', function (): void {
    $page = cmSignIn($this->admin)->navigate('/admin/tools/import');
    tiWaitUntil($page, tiPresent('[data-test="import-way-connect"]'));
    $page->click('[data-test="import-way-connect-button"]');
    tiWaitUntil($page, tiPresent('[data-test="import-connect"]'));
    $page->type('#import-address', FakeCompanion::SITE)
        ->type('#import-user-name', FakeCompanion::USER)
        ->type('#import-application-password', FakeCompanion::PASSWORD)
        ->click('[data-test="import-connect"]');

    tiWaitUntil($page, tiPresent('[data-test="import-start"]'));

    expect($page->script('() => document.querySelector(\'[data-test="import-step"][data-slot="step-bar"]\') !== null'))->toBeTrue()
        ->and($page->script('() => [...document.querySelectorAll(\'[data-test="import-step"] [aria-current="step"]\')].map((step) => step.textContent.trim())'))->toHaveCount(1)
        ->and($page->script('() => document.querySelector(\'[data-test="import-step"] [aria-current="step"]\').textContent'))->toContain('Choose')
        ->and($page->script('() => [...document.querySelectorAll(\'[data-test="import-step"] > li\')].slice(0, 2).map((step) => step.dataset.state)'))->toBe(['done', 'done']);
});

it('marks no step current on a stopped import, the steps it finished still done', function (): void {
    $source = ImportRecords::source(['created_by' => $this->admin->id]);
    ImportRecords::run($source, ['state' => 'stopped', 'phase' => 'fixture-notes', 'stop_reason' => 'by-hand', 'stop_message' => 'Stopped on request. Run it again to carry on from where it stopped.', 'started_by' => $this->admin->id, 'ended_at' => now()]);

    $page = cmSignIn($this->admin)->navigate("/admin/tools/import/{$source}");
    tiWaitUntil($page, tiPresent('[data-test="import-progress-steps"] [data-state="done"]'));

    expect($page->script('() => document.querySelectorAll(\'[data-test="import-progress-steps"] [aria-current]\').length'))->toBe(0)
        ->and($page->script('() => document.querySelectorAll(\'[data-test="import-progress-steps"] [data-state="done"]\').length'))->toBe(1)
        ->and($page->script('() => document.querySelectorAll(\'[data-test="import-progress-steps"] [data-state="stopped"]\').length'))->toBe(1);
});

it('passes axe on a finished import’s report, every target 24 pixels or more, in the light and dark schemes', function (string $scheme): void {
    lscrPrefer($this->admin, ['appearance.mode' => $scheme]);
    ['source' => $source] = ImportRecords::finishedImport($this->admin->id);

    $page = cmSignIn($this->admin)->navigate("/admin/tools/import/{$source}");
    tiWaitUntil($page, tiPresent('[data-test="import-report"]'));
    // The report folds its three errors (a failed download, a refused post, an address answering "not found")
    // into one Failed group; the two warnings keep a plain-named group of their own.
    $page->assertPresent('[data-test="import-message-groups"] [data-test^="import-message-"]')
        ->assertScript("[...document.querySelectorAll('[data-test=\"import-message-groups\"] > li button')].map((row) => row.textContent.replace(/\s+/g, ' ').trim()).some((row) => row.includes('Error') && row.includes('Failed') && row.endsWith('3'))", true);
    cmNoAccessibilityIssues($page, 3);

    $targets = cmSmallTargets($page);

    expect($targets['small'])->toBe([])
        ->and($targets['checked'])->toBeGreaterThan(0);
})->with(['light', 'dark']);

it('saves a suggested other address of this site, and passes axe at 1280 and 375 in light and dark', function (string $scheme): void {
    lscrPrefer($this->admin, ['appearance.mode' => $scheme]);
    $this->fake->items('analyze', tiReport([
        'content' => [
            'html' => [
                'links' => [
                    'external_hosts' => [
                        'stage.old.example' => 143,
                        'other.org' => 50,
                    ],
                ],
            ],
        ],
    ]));
    $source = importSource($this->admin);

    $page = cmSignIn($this->admin)->navigate("/admin/tools/import/{$source->id}");
    tiWaitUntil($page, tiPresent('[data-test="import-other-hosts"]'));
    $page->resize(1280, 800)
        ->assertSee('Other addresses of this site')
        ->assertSee('stage.old.example');
    cmNoAccessibilityIssues($page, 3);
    $wide = cmSmallTargets($page);

    $page->resize(375, 800);
    cmNoAccessibilityIssues($page, 3);
    $narrow = cmSmallTargets($page);

    $page->resize(1280, 800)
        ->click('[data-test="import-other-host-stage.old.example"]')
        ->click('[data-test="import-other-hosts-save"]');

    tiWaitUntil($page, tiPresent('#password'));
    $page->type('#password', 'password')
        ->click('[data-test="confirm-password-button"]');

    // After the password, back on the site page with the tick kept; save again.
    tiWaitUntil($page, tiPresent('[data-test="import-other-hosts-save"]'));
    $page->click('[data-test="import-other-hosts-save"]');

    tiWaitUntil($page, tiPresent('[data-test="import-other-hosts-listed"]'));
    $page->assertSeeIn('[data-test="import-other-hosts-listed"]', 'stage.old.example');

    expect(ImportSource::query()->findOrFail($source->id)->other_hosts)->toBe(['stage.old.example'])
        ->and($wide['small'])->toBe([])
        ->and($narrow['small'])->toBe([]);
})->with(['light', 'dark']);

it('unticks a saved other address and keeps the rest', function (): void {
    $source = importSource($this->admin);
    $source->forceFill(['other_hosts' => ['stage.old.example', 'cdn.old.example']])->save();
    $this->fake->items('analyze', tiReport());

    $page = cmSignIn($this->admin)->navigate("/admin/tools/import/{$source->id}");
    tiWaitUntil($page, tiPresent('[data-test="import-other-host-listed-stage.old.example"]'));
    $page->click('[data-test="import-other-host-listed-stage.old.example"]')
        ->click('[data-test="import-other-hosts-save"]');

    tiWaitUntil($page, tiPresent('#password'));
    $page->type('#password', 'password')
        ->click('[data-test="confirm-password-button"]');

    tiWaitUntil($page, tiPresent('[data-test="import-other-hosts-save"]'));
    $page->click('[data-test="import-other-hosts-save"]');

    tiWaitUntil($page, 'document.querySelector('.json_encode('[data-test="import-other-hosts-listed"]').') !== null && !document.querySelector('.json_encode('[data-test="import-other-host-listed-stage.old.example"]').')');
    $page->assertSeeIn('[data-test="import-other-hosts-listed"]', 'cdn.old.example');

    expect(ImportSource::query()->findOrFail($source->id)->other_hosts)->toBe(['cdn.old.example']);
});

it('forgets a site after asking, and says to revoke its password in WordPress (I-1708)', function (): void {
    ['source' => $source] = ImportRecords::finishedImport($this->admin->id);

    $page = cmSignIn($this->admin)->navigate("/admin/tools/import/{$source}");
    tiWaitUntil($page, tiPresent('[data-test="import-forget"]'));
    $page->click('[data-test="import-forget"]');

    tiWaitUntil($page, tiPresent('[role="dialog"]'));
    $page->assertScript('document.querySelector(\'[role="dialog"]\').textContent.includes("What was imported stays")', true)
        ->click('[role="dialog"] button:text-is("Forget this site")');

    tiWaitUntil($page, tiPresent('#import-application-password'));
    $page->assertSee('Teme has forgotten the application password for https://old.example. Revoke it in WordPress too: Users › Profile › Application Passwords.');

    expect(ImportSource::query()->findOrFail($source)->credential)->toBeNull();
});

it('uploads an export file through the page and shows it being read', function (): void {
    Queue::fake();

    $page = cmSignIn($this->admin)->navigate('/admin/tools/import');
    tiWaitUntil($page, tiPresent('[data-test="import-way-upload"]'));
    $page->click('[data-test="import-way-upload-button"]');
    tiWaitUntil($page, tiPresent('[data-test="import-upload"]'));
    $page->assertSee('Upload an export file')
        ->attach('[data-test="import-upload-input"]', base_path('tests/Fixtures/Import/wxr/small.xml'));

    tiWaitUntil($page, tiPresent('[data-test="import-upload-reading"]'));
    $page->assertSee('Reading the file: counting its posts, pages, media and authors…')
        ->assertNoJavaScriptErrors();

    expect(ImportFile::query()->sole()->state)->toBe('reading');
});

it('imports a site from its export file, from the upload to the report', function (): void {
    $page = cmSignIn($this->admin)->navigate('/admin/tools/import');
    tiWaitUntil($page, tiPresent('[data-test="import-way-upload"]'));
    $page->click('[data-test="import-way-upload-button"]');
    tiWaitUntil($page, tiPresent('[data-test="import-upload"]'));
    $page->attach('[data-test="import-upload-input"]', base_path('tests/Fixtures/Import/wxr/small.xml'));

    // Read, the site's plan opens.
    tiWaitUntil($page, tiPresent('[data-test="import-file-plan"]'));
    $page->assertSeeIn('[data-test="import-step"]', 'Upload')
        ->assertSee('Export file small.xml')
        ->assertSee('What comes across')
        ->assertSee('Not in an export file')
        ->assertSee('To bring these too, connect the live site with Teme Companion instead.');
    cmNoAccessibilityIssues($page, 3)
        ->click('[data-test="import-start"]');

    tiWaitUntil($page, tiPresent('#password'));
    $page->type('#password', 'password')
        ->click('[data-test="confirm-password-button"]');

    // Back from the password, the start carries on by itself.
    tiWaitUntil($page, tiPresent('[data-test="import-upload-newer"]'));
    $page->assertSeeIn('[data-test="import-step"]', 'Report')
        ->assertSee('Bring what changed')
        ->assertSee('Delete the uploaded file')
        ->assertSee('Teme deletes the uploaded file on')
        ->assertNoJavaScriptErrors();

    $run = ImportRun::query()->sole();

    // Once more without the start's toast, which fades in over the page.
    $page->navigate("/admin/tools/import/{$run->source_id}");
    tiWaitUntil($page, tiPresent('[data-test="import-delete-file"]'));
    cmNoAccessibilityIssues($page, 3);

    expect($run->state)->toBe(ImportRunState::Finished)
        ->and($run->file_id)->toBe(ImportFile::query()->sole()->id);
});

it('carries an export file’s start on after the password, and shows the Import step at once', function (): void {
    $page = cmSignIn($this->admin)->navigate('/admin/tools/import');
    tiWaitUntil($page, tiPresent('[data-test="import-way-upload"]'));
    $page->click('[data-test="import-way-upload-button"]');
    tiWaitUntil($page, tiPresent('[data-test="import-upload"]'));
    $page->attach('[data-test="import-upload-input"]', base_path('tests/Fixtures/Import/wxr/small.xml'));
    tiWaitUntil($page, tiPresent('[data-test="import-file-plan"]'));

    // The run waits on the queue, as it does on a site with a worker.
    Queue::fake();
    $page->click('[data-test="import-start"]');
    tiWaitUntil($page, tiPresent('#password'));
    $page->type('#password', 'password')->click('[data-test="confirm-password-button"]');

    tiWaitUntil($page, tiPresent('[data-test="import-timeline"]'));
    $page->assertSeeIn('[data-test="import-step"]', 'Import')
        ->assertNoJavaScriptErrors();

    expect(ImportRun::query()->count())->toBe(1);
});

it('shows the timeline, the whole import and the report together at 1440, names the Failed group, and hides Carry on on an older stopped run', function (): void {
    $source = ImportRecords::source(['created_by' => $this->admin->id]);
    $older = ImportRecords::run($source, [
        'state' => 'stopped',
        'phase' => 'fixture-notes',
        'stop_reason' => 'by-hand',
        'stop_message' => 'Stopped on request.',
        'started_by' => $this->admin->id,
        'started_at' => now()->subDay(),
        'ended_at' => now()->subDay(),
        'created_at' => now()->subDay(),
        'updated_at' => now()->subDay(),
        'failed_count' => 1,
    ]);
    ImportRecords::message($older, null, 'object.refused', 'Teme refused it.', 'error');
    ImportRecords::run($source, [
        'state' => 'finished',
        'phase' => 'check',
        'started_by' => $this->admin->id,
        'started_at' => now()->subHour(),
        'ended_at' => now()->subMinutes(30),
        'created_at' => now()->subHour(),
        'updated_at' => now()->subMinutes(30),
        'created_count' => 2,
        'warning_count' => 1,
        'failed_count' => 1,
    ]);

    $page = cmSignIn($this->admin)->navigate("/admin/tools/import/{$source}?run={$older}");
    $page->resize(1440, 900);
    tiWaitUntil($page, tiPresent('[data-test="import-timeline"]'));

    expect($page->script('() => document.querySelector(\'[data-test="import-carry-on"]\') !== null'))->toBeFalse();

    tiWaitUntil($page, tiPresent('[data-test="import-progress-steps"]'));
    tiWaitUntil($page, tiPresent('[data-test="import-report"]'));
    $page->assertPresent('[data-test="import-message-object.refused"]')
        ->assertPresent('[data-test="import-whole"]')
        ->assertScript("document.querySelector('[data-test=\"import-tab-report\"]') === null && document.querySelector('[data-test=\"import-tab-history\"]') === null", true)
        ->assertNoJavaScriptErrors();
});

it('keeps Connect primary on Import and the host in the crumb of a finished site', function (): void {
    ['source' => $source] = ImportRecords::finishedImport($this->admin->id);

    $page = cmSignIn($this->admin)->navigate('/admin/tools/import');
    tiWaitUntil($page, tiPresent('[data-test="import-way-connect-button"]'));
    $page->resize(1440, 900);

    $look = $page->script(<<<'JS'
        () => {
            const connect = document.querySelector('[data-test="import-way-connect-button"]');
            const upload = document.querySelector('[data-test="import-way-upload-button"]');
            const classes = (el) => (el?.className ?? '').split(/\s+/);
            return {
                connectAccent: classes(connect).includes('bg-accent'),
                uploadSurface: classes(upload).includes('bg-surface-3'),
            };
        }
    JS);

    expect($look['connectAccent'])->toBeTrue()
        ->and($look['uploadSurface'])->toBeTrue();

    $page->navigate("/admin/tools/import/{$source}");
    tiWaitUntil($page, tiPresent('[data-test="import-report"]'));
    $crumb = $page->script('() => document.querySelector(\'[data-test="crumbs"]\')?.innerText.replace(/\\s+/g, " ").trim() ?? ""');

    expect($crumb)->toContain('old.example');
});

it('shows a finished run’s timeline above its report at 1440, the four figures first', function (): void {
    $source = ImportRecords::source(['created_by' => $this->admin->id]);
    $run = ImportRecords::run($source, [
        'state' => 'finished',
        'phase' => 'check',
        'started_by' => $this->admin->id,
        'started_at' => now()->subHour(),
        'ended_at' => now()->subMinutes(30),
        'created_at' => now()->subHour(),
        'updated_at' => now()->subMinutes(30),
        'created_count' => 2,
        'warning_count' => 1,
    ]);
    ImportRecords::message($run, null, 'user.subscriber', 'A subscriber.', 'warning');
    ImportRecords::message($run, null, 'object.refused', 'Teme refused it.', 'error');

    $page = cmSignIn($this->admin)->navigate("/admin/tools/import/{$source}?run={$run}");
    $page->resize(1440, 900);
    tiWaitUntil($page, tiPresent('[data-test="import-counts"]'));
    tiWaitUntil($page, tiPresent('[data-test="import-report"]'));

    $page->assertSeeIn('[data-test="import-counts"]', 'Imported')
        ->assertSeeIn('[data-test="import-counts"]', 'Left')
        ->assertSeeIn('[data-test="timeline-heading"]', 'finished in');
    cmNoAccessibilityIssues($page, 3)
        ->assertNoJavaScriptErrors();
});

it('unticks Tags on Choose and shows the leaving-behind line', function (): void {
    $source = importSource($this->admin);

    $page = cmSignIn($this->admin)->navigate("/admin/tools/import/{$source->id}");
    tiWaitUntil($page, tiPresent('[data-test="import-start"]'));
    tiWaitUntil($page, tiPresent('[data-test="import-kind-tags"]'));

    $page->click('[data-test="import-kind-tags"]');
    tiWaitUntil($page, tiPresent('[data-test="import-kind-effect-tags"]'));

    $page->assertSeeIn('[data-test="import-kind-effect-tags"]', 'Posts come without them')
        ->assertSeeIn('[data-test="import-kinds-summary"]', 'Leaving behind:')
        ->assertSeeIn('[data-test="import-kinds-summary"]', 'Tags')
        ->assertNoJavaScriptErrors();
});

it('asks whose an export file’s items are once People are left behind, under the field’s own name (issue 656)', function (): void {
    $page = cmSignIn($this->admin)->navigate('/admin/tools/import');
    tiWaitUntil($page, tiPresent('[data-test="import-way-upload"]'));
    $page->click('[data-test="import-way-upload-button"]');
    tiWaitUntil($page, tiPresent('[data-test="import-upload"]'));
    $page->attach('[data-test="import-upload-input"]', base_path('tests/Fixtures/Import/file/companion-site.xml'));
    tiWaitUntil($page, tiPresent('[data-test="import-kind-people"]'));

    $page->assertSee('Authors')
        ->assertMissing('#import-owner')
        ->click('[data-test="import-kind-people"]');
    tiWaitUntil($page, tiPresent('#import-owner'));

    $page->assertSee('Items whose author is gone')
        ->assertSee('Every item belongs to this person, because people were left behind.')
        ->assertMissing('#import-author-0')
        ->assertSeeIn('[data-test="import-kind-effect-people"]', 'Every item belongs to the person chosen under “Items whose author is gone”.')
        ->assertSeeIn('[data-test="import-kinds-summary"]', 'People')
        ->assertNoJavaScriptErrors();
});

/**
 * The fake companion's site report with posts in an editorial plugin's
 * statuses, as the given version of the plugin reports them (issue 967).
 *
 * @return array<string, mixed>
 */
function tiOtherStatusesReport(string $version): array
{
    $fixture = (array) json_decode((string) file_get_contents(base_path('tests/Fixtures/Import/Companion/analyze.json')), true, flags: JSON_THROW_ON_ERROR);
    $fixture['report']['plugin_version'] = $version;
    $fixture['report']['sections']['content_types']['post_types']['post']['counts']['pitch'] = 2;
    $fixture['report']['sections']['content_types']['post_statuses'] = [
        'pitch' => ['label' => 'Pitch idea', 'internal' => false, 'public' => false, 'protected' => false, 'private' => false],
    ];

    return $fixture;
}

it('ends a file’s list of what doesn’t come across with the plugins’ data it leaves behind (issue 968)', function (): void {
    $page = cmSignIn($this->admin)->navigate('/admin/tools/import');
    tiWaitUntil($page, tiPresent('[data-test="import-way-upload"]'));
    $page->click('[data-test="import-way-upload-button"]');
    tiWaitUntil($page, tiPresent('[data-test="import-upload"]'));
    $page->attach('[data-test="import-upload-input"]', base_path('tests/Fixtures/Import/file/plugin-leftovers.xml'));
    tiWaitUntil($page, tiPresent('[data-test="import-file-notes"]'));

    $page->assertSeeIn('[data-test="import-file-notes"]', 'Probably Rank Math data on posts')
        ->assertSeeIn('[data-test="import-file-notes"]', 'Other settings on posts')
        ->assertNoJavaScriptErrors();
});

it('asks a site with an older companion to update it, and links to its download page (issue 967)', function (): void {
    $this->fake->items('analyze', tiOtherStatusesReport('0.3.0'));
    $source = importSource($this->admin);
    // The plan reads the companion the site is connected with (issue 982).
    DB::table('import_sources')->where('id', $source->id)->update(['plugin_version' => '0.3.0']);

    $page = cmSignIn($this->admin)->navigate("/admin/tools/import/{$source->id}");
    tiWaitUntil($page, tiPresent('[data-test="import-other-statuses"]'));

    $page->assertSeeIn('[data-test="import-other-statuses"]', 'Pitch idea')
        ->assertSeeIn('[data-test="import-other-statuses"]', 'stay on the old site')
        ->assertAttribute('[data-test="import-companion-releases"]', 'href', 'https://github.com/temecms/teme-companion/releases')
        ->assertNoJavaScriptErrors();
});

it('draws the timeline of a finished articles run and a running pictures run, newest first, with the running step open', function (): void {
    // The page's steps come from the real posts and pictures phases here, not the fixture's two.
    importPhaseAlone(app(ContentPhase::class), app(MediaPhase::class));
    $this->fake->items('analyze', tiReport());
    $source = importSource($this->admin);
    app(ImportAnalysis::class)->read($source->id);
    $articles = ImportRecords::run($source->id, [
        'choices' => '{"media":"later"}',
        'started_at' => now()->subHours(3),
        'ended_at' => now()->subMinutes(25),
        'phase_log' => json_encode([
            ['phase' => 'content', 'started_at' => now()->subHours(3)->toIso8601String(), 'ended_at' => now()->subHours(1)->toIso8601String(), 'done' => 4, 'total' => 4],
        ]),
    ]);
    $pictures = ImportRecords::run($source->id, [
        'kind' => 'media', 'state' => 'running', 'follows_run_id' => $articles, 'choices' => '{"media":"later"}',
        'started_at' => now()->subMinutes(42), 'ended_at' => null, 'phase' => 'media', 'phase_token' => 'test',
        'phase_log' => json_encode([
            ['phase' => 'media', 'started_at' => now()->subMinutes(13)->toIso8601String(), 'ended_at' => null, 'done' => 1250, 'total' => 24172, 'marks' => []],
        ]),
    ]);
    ImportRecords::entry($source->id, $pictures, 'attachment', '12', 'created');
    ImportRecords::entry($source->id, $articles, 'post', '13', 'created', ['facts' => json_encode(['waiting_media' => ['12']])]);

    $page = cmSignIn($this->admin)->navigate("/admin/tools/import/{$source->id}");
    tiWaitUntil($page, tiPresent('[data-test="timeline-running-step"]'));

    expect($page->script("() => [...document.querySelectorAll('[data-test=\"timeline-heading\"]')].map((heading) => heading.textContent.replace(/\\s+/g, ' ').trim().split(' · ')[0])"))->toBe(['Pictures', 'Articles']);

    $page->assertSeeIn('[data-test="timeline-running-step"]', '1,250 of 24,172 pictures')
        ->assertSeeIn('[data-test="timeline-running-step"]', '22,922 to go')
        ->assertSeeIn('[data-test="timeline-running-step"]', 'running 13 min')
        ->assertSeeIn('[data-test="timeline-running-step"]', '1 post still shows pictures from the old site')
        ->assertSeeIn('[data-test="import-counts"]', 'Left')
        ->assertPresent('[data-test="picture-stop"]')
        ->assertPresent('[data-test="import-download-whole"]')
        ->assertPresent('[data-test="import-download-attention"]')
        ->assertNoJavaScriptErrors();
});

it('hides the line about posts that come across as drafts once drafts are unticked (issue 967)', function (): void {
    $this->fake->items('analyze', tiOtherStatusesReport('0.4.0'));
    $source = importSource($this->admin);
    // The plan reads the companion the site is connected with (issue 982).
    DB::table('import_sources')->where('id', $source->id)->update(['plugin_version' => '0.4.0']);

    $page = cmSignIn($this->admin)->navigate("/admin/tools/import/{$source->id}");
    tiWaitUntil($page, tiPresent('[data-test="import-other-statuses"]'));
    $page->assertSeeIn('[data-test="import-other-statuses"]', 'come across as drafts')
        ->click('#import-drafts');
    tiWaitUntil($page, '!('.tiPresent('[data-test="import-other-statuses"]').')');

    $page->click('#import-drafts');
    tiWaitUntil($page, tiPresent('[data-test="import-other-statuses"]'));
    $page->assertNoJavaScriptErrors();
});

it('chooses categories under Posts: a parent ticks those under it, the count follows, and Start waits for one (issue 1325)', function (): void {
    $term = fn (int $id, string $name, int $parent, int $count): array => [
        'id' => $id, 'term_id' => $id, 'taxonomy' => 'category', 'name' => $name, 'slug' => strtolower($name), 'description' => '',
        'parent' => $parent, 'count' => $count, 'link' => FakeCompanion::SITE.'/category/'.strtolower($name).'/', 'seo' => null,
    ];
    $this->fake->items('terms', [$term(1, 'Fishing', 0, 40), $term(2, 'Boats', 0, 5), $term(3, 'Kayaks', 2, 3)]);
    $source = importSource($this->admin);

    $page = cmSignIn($this->admin)->navigate("/admin/tools/import/{$source->id}");
    tiWaitUntil($page, tiPresent('[data-test="import-categories"]'));
    $page->assertMissing('[data-test="import-categories-list"]')
        ->click('#import-categories-chosen');
    tiWaitUntil($page, tiPresent('[data-test="import-categories-list"]'));

    $page->assertSeeIn('[data-test="import-categories-total"]', 'No posts yet: tick a category')
        ->assertSeeIn('[data-test="import-kinds-summary"]', 'Choose at least one category to start')
        ->assertDisabled('[data-test="import-start"]')
        ->click('[data-test="import-category-boats"]');
    tiWaitUntil($page, "document.querySelector('[data-test=\"import-category-kayaks\"]')?.getAttribute('data-state') === 'checked'");

    $page->assertSeeIn('[data-test="import-categories-total"]', 'About 8 of')
        ->assertSeeIn('[data-test="import-kinds-summary"]', 'Bringing posts from 2 of 3 categories')
        ->assertSeeIn('[data-test="import-media-used"]', 'only the pictures the chosen posts and your pages use')
        ->assertEnabled('[data-test="import-start"]')
        ->fill('[data-test="import-categories-find"]', 'fish')
        ->assertMissing('[data-test="import-category-boats"]')
        ->assertVisible('[data-test="import-category-fishing"]');
    cmNoAccessibilityIssues($page, 3);
    $page->resize(390, 844);
    cmNoAccessibilityIssues($page, 3)
        ->assertNoJavaScriptErrors();
});
