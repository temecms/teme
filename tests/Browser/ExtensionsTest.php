<?php

declare(strict_types=1);

use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

// Installing a plugin from the admin (docs/plans/plugin-installer.md, part B).

require_once __DIR__.'/../Feature/Extensions/Admin/support.php';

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

    Cache::flush();
    config(['teme.extensions.packagist' => true]);
    extFolder();
    Http::fake([
        'packagist.org/search.json*' => Http::response(['results' => [
            ['name' => 'acme/link-suggestions', 'description' => 'Suggests links between posts.', 'downloads' => 1234],
        ]]),
        'repo.packagist.org/p2/*' => Http::response(['packages' => ['acme/link-suggestions' => [
            ['version' => '1.4.0'], ['version' => '1.3.2'],
        ]]]),
    ]);
    $this->admin = User::factory()->create()->assignRole('administrator');

    // Warm the screen before the browser's first visit (I-638, B-356).
    $this->actingAs($this->admin)->get(route('plugins.index'))->assertOk();
});

it('asks for the password, records a Packagist install, and follows it in the request sheet, with axe, at each width and scheme', function (int $width, string $scheme): void {
    lscrPrefer($this->admin, ['appearance.mode' => $scheme]);
    $fits = 'document.documentElement.scrollWidth <= document.documentElement.clientWidth';

    $page = cmSignIn($this->admin)->resize($width, $width === 375 ? 812 : 900)->navigate('/admin/plugins/add');
    $page->click('[data-test="add-zip-tab"]')->click('[data-test="add-advanced"]')->click('[data-test="add-packagist"]');
    shellSettled($page, '[data-test="extension-add-sheet"]');
    $page->assertSee('Teme asks for your password, records the request, and the installer carries it out. It stays off until you turn it on.');
    cmNoAccessibilityIssues($page, 3)
        ->assertScript($fits, true);

    foreach (['git', 'composer', 'upload', 'packagist'] as $tab) {
        $page->click("[data-test=\"extension-tab-{$tab}\"]");
        cmWaitUntil($page, "document.querySelector('[data-test=\"extension-tab-{$tab}\"]').dataset.state === 'active'");
        cmNoAccessibilityIssues($page, 3)->assertScript($fits, true);
    }

    $page->type('#extension-search', 'links');
    cmWaitUntil($page, 'document.querySelector(\'[data-test="extension-result"]\') !== null');
    $page->click('[data-test="extension-choose"]');
    cmWaitUntil($page, 'document.querySelector("#extension-version")?.textContent.includes("The newest that fits (1.4.0 now)") === true');
    $page->assertSee('1,234 installs');
    cmNoAccessibilityIssues($page, 3)
        ->assertScript($fits, true);

    if ($width === 375) {
        // As wide as a fixed layer can be: the screen, less any space kept for a scroll bar (PhoneOverlaysTest).
        $page->assertScript('(() => { const probe = document.createElement("div"); probe.style.cssText = "position: fixed; inset: 0; visibility: hidden"; document.body.append(probe); const room = probe.getBoundingClientRect().width; probe.remove(); return Math.round(document.querySelector(\'[data-test="extension-add-sheet"]\').getBoundingClientRect().width) === Math.round(room); })()', true);
    }

    $page->click('[data-test="extension-ask"]');
    cmWaitUntil($page, 'document.querySelector(\'[data-test="fresh-password-input"]\') !== null');
    shellSettled($page, '[data-slot="dialog-content"]');
    $page->type('[data-test="fresh-password-input"]', 'password')->click('[data-test="fresh-password-confirm"]');

    cmWaitUntil($page, 'document.querySelector(\'[data-test="extension-request-status"]\')?.textContent === "Waiting for the installer"');
    shellSettled($page, '[data-test="extension-request-sheet"]');
    $page->assertSee('You can close this sheet: the installer carries on.')
        ->assertPresent('[data-test="extension-commands"]');
    cmNoAccessibilityIssues($page, 3)
        ->assertScript($fits, true);

    expect(DB::table('extension_requests')->where('package', 'acme/link-suggestions')->value('constraint'))->toBe('^1.4.0');
})->with([1280, 375])->with(['light', 'dark']);

it('keeps the fields inside the sheet, and shows the form to add a Git address only when there is no saved source or one asks for it', function (): void {
    DB::table('extension_sources')->insert([
        'id' => strtolower((string) Str::ulid()), 'kind' => 'git', 'label' => 'The maintainers’ repository with a long name',
        'url' => 'https://git.example.com/an/address/that/is/long/enough/to/stretch/a/select/past/the/sheets/edge.git',
        'username' => null, 'credential' => null, 'created_at' => now(), 'updated_at' => now(),
    ]);
    $this->actingAs($this->admin)->get(route('plugins.index'))->assertOk();

    $page = cmSignIn($this->admin)->resize(1920, 1000)->navigate('/admin/plugins/add');
    $page->click('[data-test="add-zip-tab"]')->click('[data-test="add-advanced"]')->click('[data-test="add-packagist"]');
    shellSettled($page, '[data-test="extension-add-sheet"]');
    $page->click('[data-test="extension-tab-git"]');
    cmWaitUntil($page, "document.querySelector('[data-test=\"extension-tab-git\"]').dataset.state === 'active'");

    // Every field ends before the sheet does.
    $inside = <<<'JS'
(() => {
    const sheet = document.querySelector('[data-test="extension-add-sheet"]').getBoundingClientRect().right;
    return [...document.querySelectorAll('[data-test="extension-add-sheet"] [role="tabpanel"] :is(input, button[role="combobox"], select)')]
        .every((field) => field.getBoundingClientRect().right <= sheet - 16);
})()
JS;
    $page->click('#extension-git-source');
    cmWaitUntil($page, 'document.querySelector(\'[role="option"]\') !== null');
    $page->click('[role="option"] >> nth=-1');
    cmWaitUntil($page, 'document.querySelector("#extension-git-source").textContent.includes("long name")');
    $page->assertScript($inside, true)
        ->assertScript('document.querySelector("#extension-git-label") === null', true)
        ->assertScript('document.querySelector(\'[data-test="extension-git-add-another"]\') !== null', true);

    $page->click('[data-test="extension-git-add-another"]');
    cmWaitUntil($page, 'document.querySelector("#extension-git-label") !== null');
    $page->assertScript($inside, true);
});

it('shows a drop zone for a ZIP, and then the name and size of the chosen file', function (): void {
    // The fixture package, zipped as a person would choose it (the ZIP is kept as data, not run).
    $archive = sys_get_temp_dir().'/hello-extension.zip';
    @unlink($archive);
    $zip = new ZipArchive;
    $zip->open($archive, ZipArchive::CREATE | ZipArchive::OVERWRITE);

    $folder = base_path('tests/Fixtures/Extensions/packages/hello-extension');

    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($folder, FilesystemIterator::SKIP_DOTS)) as $file) {
        $zip->addFromString('hello-extension/'.str_replace(DIRECTORY_SEPARATOR, '/', substr($file->getPathname(), strlen($folder) + 1)), (string) file_get_contents($file->getPathname()));
    }

    $zip->close();

    $page = cmSignIn($this->admin)->resize(1280, 900)->navigate('/admin/plugins/add');
    $page->click('[data-test="add-zip-tab"]')->click('[data-test="add-advanced"]')->click('[data-test="add-packagist"]');
    shellSettled($page, '[data-test="extension-add-sheet"]');
    $page->click('[data-test="extension-tab-upload"]');
    cmWaitUntil($page, "document.querySelector('[data-test=\"extension-tab-upload\"]').dataset.state === 'active'");

    $page->assertSee('Drop a ZIP file here')
        ->assertSee('Choose a ZIP file')
        ->assertSee('A plugin made for Teme, up to 32 MB.');
    cmNoAccessibilityIssues($page, 3);

    // Issue 665: the readout (the package and version) waits on the upload fault reported to the
    // maintainers, where the archive's bytes arrive altered. This checks what is on the page only.
    $page->attach('[data-test="extension-upload"]', $archive);
    cmWaitUntil($page, 'document.querySelector(\'[data-test="extension-file"]\') !== null');

    $page->assertSee('hello-extension.zip')
        ->assertSee('1 KB')
        ->assertSee('Choose another file');

    @unlink($archive);
});

it('fills the Upload ZIP panel down to the sheet footer, with no file and with one chosen', function (): void {
    $archive = sys_get_temp_dir().'/hello-extension-fill.zip';
    @unlink($archive);
    $zip = new ZipArchive;
    $zip->open($archive, ZipArchive::CREATE | ZipArchive::OVERWRITE);
    $zip->addFromString('hello-extension/composer.json', (string) file_get_contents(base_path('tests/Fixtures/Extensions/packages/hello-extension/composer.json')));
    $zip->close();

    // The drop zone reaches the footer's buttons: at most one paragraph of footer text between them.
    $fills = <<<'JS'
(() => {
    const box = document.querySelector('[data-test="extension-drop"]').getBoundingClientRect();
    const ask = document.querySelector('[data-test="extension-ask"]').getBoundingClientRect();

    return box.height >= 240 && ask.top - box.bottom <= 96;
})()
JS;

    $page = cmSignIn($this->admin)->resize(1280, 900)->navigate('/admin/plugins/add');
    $page->click('[data-test="add-zip-tab"]')->click('[data-test="add-advanced"]')->click('[data-test="add-packagist"]');
    shellSettled($page, '[data-test="extension-add-sheet"]');
    $page->click('[data-test="extension-tab-upload"]');
    cmWaitUntil($page, "document.querySelector('[data-test=\"extension-tab-upload\"]').dataset.state === 'active'");
    $page->assertScript($fills, true);

    $page->attach('[data-test="extension-upload"]', $archive);
    cmWaitUntil($page, 'document.querySelector(\'[data-test="extension-file"]\') !== null');
    $page->assertScript($fills, true);

    @unlink($archive);
});

it('keeps the five source tabs on one line in the Add theme sheet, and scrolls them sideways at a phone width', function (string $route): void {
    // One row: every tab's top is the same, so none wraps onto a second line (issue 665, option A).
    $oneRow = <<<'JS'
(() => {
    const tabs = [...document.querySelectorAll('[data-test="extension-add-sheet"] [data-slot="tabs-list"] [role="tab"]')];

    return tabs.length === 5 && new Set(tabs.map((tab) => Math.round(tab.getBoundingClientRect().top))).size === 1;
})()
JS;

    // At a phone's width the row scrolls, and its tabs still share one line.
    $scrolls = <<<'JS'
(() => {
    const area = document.querySelector('[data-test="extension-add-sheet"] [data-slot="tabs-list"]').parentElement;

    return area.scrollWidth > area.clientWidth;
})()
JS;

    $page = cmSignIn($this->admin)->resize(1280, 900)->navigate($route);
    $page->click('[data-test="add-zip-tab"]')->click('[data-test="add-advanced"]')->click('[data-test="add-packagist"]');
    shellSettled($page, '[data-test="extension-add-sheet"]');
    $page->assertScript($oneRow, true)
        ->assertSee('Directory')
        ->assertSee('Upload');

    $page->resize(375, 812)->navigate($route);
    $page->click('[data-test="add-zip-tab"]')->click('[data-test="add-advanced"]')->click('[data-test="add-packagist"]');
    shellSettled($page, '[data-test="extension-add-sheet"]');
    $page->assertScript($oneRow, true)
        ->assertScript($scrolls, true)
        ->assertScript('document.documentElement.scrollWidth <= document.documentElement.clientWidth', true);
})->with(['/admin/themes/add', '/admin/plugins/add']);
