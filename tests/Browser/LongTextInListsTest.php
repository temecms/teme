<?php

declare(strict_types=1);

use App\Domain\Backups\BackupRunKind;
use App\Domain\Plugins\LoadedPlugins;
use App\Domain\Plugins\Operations\EnablePlugin;
use App\Domain\Plugins\Operations\Input\EnablePluginInput;
use App\Domain\Plugins\PluginLoader;
use App\Domain\Support\Security\Elevation;
use App\Domain\Support\Security\OperatorElevation;
use App\Domain\Users\Operations\Input\InviteUserInput;
use App\Domain\Users\Operations\InviteUser;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Symfony\Component\Finder\Finder;
use Tests\Fixtures\Backups\FixedRecoveryKeys;
use Tests\Fixtures\Backups\ScreenRecords;
use Tests\Fixtures\Import\ImportRecords;
use Tests\Fixtures\Jobs\JobsFixtures;
use Tests\Fixtures\Jobs\RecordingJobKind;
use Tests\Fixtures\Languages\LanguageSite;
use Tests\Fixtures\People\Credited;
use Tests\Fixtures\Plugins\Placard\PlacardArea;
use Tests\Fixtures\Plugins\PluginFixtures;
use Tests\Fixtures\Plugins\Workbench\Workbench;

uses(RefreshDatabase::class);

require_once __DIR__.'/../Fixtures/Accounts/helpers.php';

foreach (['placard', 'workbench'] as $plugin) {
    foreach (glob(dirname(__DIR__)."/Fixtures/plugins/{$plugin}/src/*.php") ?: [] as $file) {
        require_once $file;
    }
}

// Every list in the admin with long text in it (issues 2008 and 2010): a
// name of 200 characters or an address with no space must never push a
// button away, whatever the list and whatever wrote the text.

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

    app()->instance(Elevation::class, new OperatorElevation);
    app()->instance(LoadedPlugins::class, new LoadedPlugins);
    $this->admin = User::factory()->create(['name' => 'Ada Admin'])->assignRole('administrator');
});

afterEach(function (): void {
    Workbench::reset();
    PlacardArea::reset();
    PluginFixtures::forget();
});

/** Turns one of the fixture plugins on. */
function ltPlugin(string $folder): void
{
    PluginFixtures::use($folder);
    $manifest = PluginFixtures::manifest($folder);
    app(EnablePlugin::class)->execute(new EnablePluginInput("tests/{$folder}", $manifest['version'], $manifest['capabilities'], [], [], null));
    app(PluginLoader::class)->load();
}

/** The theme with a region and a menu's place, beside one with neither. */
function ltTheme(): void
{
    config(['teme.theme_paths' => [base_path('tests/Fixtures/themes/good'), base_path('tests/Fixtures/themes/plain')]]);
    themeActivate('good');
}

/**
 * Every list: the file that draws it, then what puts a row in it and answers
 * its address. A file that draws a DataTable and isn't here fails the last test.
 *
 * @return array<string, array{string, Closure(User): string}>
 */
function ltLists(): array
{
    return [
        'posts' => ['pages/content/index.tsx', function (User $admin): string {
            lifecycleDraft($admin, 'Harbour news');

            return '/admin/posts';
        }],
        'media' => ['pages/media/index.tsx', function (User $admin): string {
            mediaUpload($admin, mediaPdf(), 'fares.pdf');

            return '/admin/media?view=list';
        }],
        'comments' => ['pages/comments/index.tsx', function (User $admin): string {
            cmNext(cmItem($admin), attributes: ['author_name' => 'Bola Ade', 'author_email' => 'bola@example.com']);

            return '/admin/comments?view=all';
        }],
        'categories' => ['pages/terms/index.tsx', function (User $admin): string {
            typesTerm($admin, 'category', 'Ferries');

            return '/admin/categories';
        }],
        'types' => ['pages/types/index.tsx', function (User $admin): string {
            ctCreate($admin, ['taxonomies' => []]);

            return '/admin/types';
        }],
        'taxonomies' => ['pages/taxonomies/index.tsx', function (User $admin): string {
            txCreate($admin, [], ['post']);

            return '/admin/taxonomies';
        }],
        'menus' => ['pages/navigation/index.tsx', function (User $admin): string {
            ltTheme();
            navCreate($admin, 'Main');

            return '/admin/navigation';
        }],
        'regions' => ['pages/regions/index.tsx', function (User $admin): string {
            // The list holds what themes not in use left behind.
            ltTheme();
            regionCreate($admin);
            themeActivate('plain');

            return '/admin/regions';
        }],
        'people' => ['pages/users/index.tsx', fn (User $admin): string => '/admin/users'],
        'invitations' => ['pages/users/index.tsx', function (User $admin): string {
            app(InviteUser::class)->execute(new InviteUserInput(name: 'Ivy Invited', email: 'ivy@example.com', role: 'contributor', actorId: (string) $admin->id, deliver: false));

            return '/admin/users?view=invited';
        }],
        'writers with no account' => ['components/people/writers-list.tsx', function (): string {
            Credited::guest('Hanne Brandt', 'hanne-brandt');

            return '/admin/users?view=writers';
        }],
        'connected accounts' => ['pages/settings/connected-accounts.tsx', function (User $admin): string {
            makeAccount(['connected_by' => $admin->id]);

            return '/admin/settings/connected_accounts';
        }],
        'languages' => ['pages/settings/languages.tsx', function (): string {
            LanguageSite::build();

            return '/admin/settings/languages';
        }],
        'jobs' => ['pages/tools/jobs.tsx', function (User $admin): string {
            RecordingJobKind::register();
            JobsFixtures::job(['label' => 'Rebuild the link index', 'state' => 'failed', 'ended_at' => now(), 'message' => 'Stopped at a file.', 'created_at' => now()->subHour()]);
            JobsFixtures::job(['starter' => 'person', 'started_by' => $admin->id]);

            return '/admin/tools/jobs?whose=everyone';
        }],
        'redirects' => ['pages/tools/redirects.tsx', function (): string {
            rdSaved('/old-fares', '/fares/');
            DB::table('redirects')->update(['note' => 'From the old site', 'hits' => 1284, 'last_hit_at' => now()]);

            return '/admin/tools/redirects';
        }],
        'not found' => ['pages/tools/not-found.tsx', function (): string {
            rdLogged(['news/ferry-fares-2025' => 312], 'old.example');

            return '/admin/tools/redirects?tab=not-found';
        }],
        'AI activity' => ['pages/tools/ai-activity.tsx', function (User $admin): string {
            aiFake();
            aiTask('tidy');
            actvRow($admin, ['subjectId' => lifecycleDraft($admin, 'Harbour news')->id]);

            return '/admin/tools/ai-activity';
        }],
        'imported sites' => ['pages/tools/import/index.tsx', function (User $admin): string {
            ImportRecords::finishedImport($admin->id);

            return '/admin/tools/import';
        }],
        'an import’s report' => ['components/import/run-report.tsx', function (User $admin): string {
            return '/admin/tools/import/'.ImportRecords::finishedImport($admin->id)['source'];
        }],
        'an import’s runs' => ['components/import/import-timeline.tsx', function (User $admin): string {
            ['source' => $source] = ImportRecords::finishedImport($admin->id);
            ImportRecords::run($source, ['started_by' => $admin->id]);

            return '/admin/tools/import/'.$source;
        }],
        'backups' => ['components/backups/kept-backups.tsx', function (): string {
            config(['teme.backups.cache_path' => '']);
            FixedRecoveryKeys::bind([3, 7]);
            $folder = ScreenRecords::place('This server', ['location' => ['path' => '/srv/teme/backups']]);
            $backup = ScreenRecords::backup($folder, now()->subHours(3)->format('Y-m-d H:i'), figures: ['seconds' => 845, 'database_bytes' => 52_000_000, 'media_files' => 1_204, 'media_bytes' => 3_400_000_000, 'bytes_added' => 38_000_000]);
            ScreenRecords::check(BackupRunKind::Check, $folder, now()->subHours(2)->format('Y-m-d H:i'), parent: $backup);

            return '/admin/tools/backups';
        }],
        'a plugin’s records' => ['components/plugins/area/area-table.tsx', function (): string {
            ltPlugin('placard');
            DB::table('placard_ads')->insert(['name' => 'Ad 01', 'status' => 'active', 'impressions' => 10, 'data' => json_encode(['location' => 'between_items', 'versions' => [['label' => 'Wide', 'code' => '<div>Ad</div>', 'weight' => 1]], 'types' => [], 'terms' => []]), 'created_at' => now(), 'updated_at' => now()]);

            return '/admin/plugin/placard/ads';
        }],
        'a plugin’s own list' => ['components/plugins/area/settings-parts.tsx', function (): string {
            ltPlugin('workbench');

            return '/admin/plugin/workbench/settings';
        }],
    ];
}

/**
 * Puts long text in every place of every row that holds text, then answers
 * what is wrong with the page: a button or a link that is not wholly inside
 * its list, text past the edge of its card, or a page that scrolls sideways.
 */
function ltWrong(mixed $page): array
{
    return cmScriptArray($page, <<<'JS'
        async () => {
            const words = 'Update the photographs, the captions and the prices of every ferry on the harbour page before the summer, and ';
            const long = `${words}${'a'.repeat(100)}`;
            const skip = 'button, [role="group"], [data-slot="status-pill"], .sr-only, svg, [role="tooltip"], time, [data-holds]:not([data-holds="text"])';
            const rows = [...document.querySelectorAll('[data-slot="table-frame"] tbody tr, [data-slot="list-card"]')];
            let filled = 0;

            for (const row of rows) {
                for (const place of row.querySelectorAll('[data-holds="text"], [data-slot="long-text"]')) {
                    const walker = document.createTreeWalker(place, NodeFilter.SHOW_TEXT);
                    const texts = [];

                    while (walker.nextNode()) {
                        texts.push(walker.currentNode);
                    }

                    for (const text of texts) {
                        if (text.nodeValue.trim().length > 1 && text.parentElement.closest(skip) === null) {
                            text.nodeValue = long;
                            filled += 1;
                        }
                    }
                }
            }

            // Two frames: the texts are measured, then drawn with their "…".
            await new Promise((done) => requestAnimationFrame(() => requestAnimationFrame(done)));
            await new Promise((done) => setTimeout(done, 100));

            const wrong = [];

            if (rows.length === 0) wrong.push('no rows');
            if (filled === 0) wrong.push('no text to fill');

            const root = document.documentElement;

            if (root.scrollWidth > root.clientWidth) wrong.push(`the page scrolls sideways by ${root.scrollWidth - root.clientWidth}`);

            for (const row of rows) {
                // People on a phone are cards with no frame around them.
                const list = (row.closest('[data-slot="table-frame"]') ?? row).getBoundingClientRect();
                const card = row.matches('[data-slot="list-card"]') ? row.getBoundingClientRect() : list;

                for (const control of row.querySelectorAll('button, a, [role="switch"], [role="checkbox"]')) {
                    // A link in the middle of a text is cut with it.
                    if (control.closest('[data-slot="long-text"]') !== null) continue;

                    const box = control.getBoundingClientRect();

                    if (box.width > 0 && (box.left < card.left - 1 || box.right > card.right + 1)) {
                        wrong.push(`outside: ${control.getAttribute('aria-label') ?? control.textContent.slice(0, 40)}`);
                    }
                }

                if (row.matches('[data-slot="list-card"]') && row.scrollWidth > row.clientWidth + 1) {
                    wrong.push(`a card is ${row.scrollWidth - row.clientWidth} too wide`);
                }
            }

            return [...new Set(wrong)];
        }
        JS, 'LongTextInListsTest');
}

it('keeps every button in view beside long text, on a wide screen and on a phone', function (string $file, Closure $row): void {
    $address = $row($this->admin);
    // Warm the screen before the browser's first visit (I-638).
    $this->actingAs($this->admin)->get($address)->assertOk();

    $drawn = 'document.querySelector(\'[data-slot="table-frame"] tbody tr\') !== null';
    $cards = 'document.querySelector(\'[data-slot="list-card"]\') !== null';

    $page = cmNavigate(cmSignIn($this->admin)->resize(1280, 900), $address);
    cmWaitUntil($page, $drawn);
    expect(ltWrong($page))->toBe([]);

    $page->resize(375, 812);
    cmNavigate($page, $address);
    cmWaitUntil($page, $cards);
    expect(ltWrong($page))->toBe([]);
})->with(fn (): array => ltLists());

it('shows the whole of a cut text with a tap, and Cancel and Retry beside a job’s long name (issue 2008)', function (int $width): void {
    RecordingJobKind::register();
    // 200 characters, the most a job's name has.
    $name = 'Update the photographs, the captions and the prices of every ferry on the harbour page, and also '.str_repeat('x', 103);
    JobsFixtures::job(['label' => $name, 'state' => 'failed', 'ended_at' => now(), 'message' => 'Stopped at a file that is missing from storage.']);

    $page = cmNavigate(cmSignIn($this->admin)->resize($width, 900), '/admin/tools/jobs?whose=everyone');
    cmWaitUntil($page, "document.querySelector('[data-slot=\"long-text\"][data-cut]') !== null");
    $retry = cmScriptArray($page, "(() => { const box = document.querySelector('[aria-label^=\"Retry Update\"]').getBoundingClientRect(); return [box.width > 0, box.left >= 0, box.right <= window.innerWidth]; })()");
    expect($retry)->toBe([true, true, true]);
    // Before a tooltip opens: each is drawn at the end of the page, outside its landmarks.
    cmNoAccessibilityIssues($page, 3);

    $page->click('[data-slot="long-text"][data-cut]');
    cmWaitUntil($page, 'document.querySelector(\'[data-slot="tooltip-content"]\')?.textContent.includes('.json_encode($name, JSON_THROW_ON_ERROR).') === true');

    $page->assertScript("(() => { const box = document.querySelector('[data-slot=\"tooltip-content\"]').getBoundingClientRect(); return box.left >= 0 && box.right <= window.innerWidth; })()", true);

    // Wide again, the same text is still measured: given the room, it is whole.
    $page->script("document.querySelector('[data-slot=\"long-text\"][data-cut]').style.setProperty('-webkit-line-clamp', 'none')");
    cmWaitUntil($page, "document.querySelector('[data-slot=\"long-text\"][data-cut]') === null");
})->with([1280, 375]);

it('has every list of the admin above', function (): void {
    $drawing = collect(Finder::create()->files()->in(resource_path('js'))->name('*.tsx')->contains('<DataTable'))
        ->map(fn (SplFileInfo $file): string => str_replace(resource_path('js').'/', '', $file->getPathname()))
        ->reject(fn (string $file): bool => $file === 'components/list/data-table.tsx')
        ->sort()->values()->all();

    expect($drawing)->toBe(collect(ltLists())->pluck(0)->unique()->sort()->values()->all());
});
