<?php

declare(strict_types=1);

use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\File;
use Tests\Fixtures\Plugins\PluginFixtures;

// Upload ZIP on Plugins > Add plugin: the chosen file reaches the server unchanged, and the sheet reads it back.

require_once __DIR__.'/../Feature/Extensions/Admin/support.php';

uses(RefreshDatabase::class);

/**
 * A plugin ZIP of the fixture package, kept free of any byte above 0x7F: padded in its description until its
 * checksum and sizes are all ASCII too. Before version 5.2 of the browser plugin, its test server read an
 * upload's multipart body as text and turned every byte above 0x7F into a question mark (issue 954). The binary
 * archive below checks that is fixed; this one keeps the older test as it was.
 */
function uploadAsciiZip(): string
{
    $path = sys_get_temp_dir().'/teme-upload-check-'.bin2hex(random_bytes(4)).'.zip';
    $name = 'hello-extension/composer.json';

    for ($pad = 0; $pad < 60000; $pad++) {
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $zip->addFromString($name, (string) json_encode([
            'name' => 'tests/hello', 'version' => '1.1.0', 'type' => 'teme-plugin',
            'description' => 'pad-'.$pad.str_repeat('x', $pad % 600),
        ], JSON_UNESCAPED_SLASHES));
        $zip->setCompressionName($name, ZipArchive::CM_STORE);
        $zip->setMtimeName($name, mktime(0, 0, 0, 1, 1, 2026));
        $zip->setExternalAttributesName($name, ZipArchive::OPSYS_DOS, 0);
        $zip->close();

        if (preg_match('/[\x80-\xff]/', (string) file_get_contents($path)) !== 1) {
            return $path;
        }
    }

    throw new RuntimeException('No ASCII-only archive found.');
}

/**
 * A plugin ZIP of the fixture package plus a stored entry of random bytes, so the archive holds many bytes above 0x7F.
 */
function uploadBinaryZip(): string
{
    $path = sys_get_temp_dir().'/teme-upload-binary-'.bin2hex(random_bytes(4)).'.zip';
    $zip = new ZipArchive;
    $zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);
    $zip->addFromString('hello-extension/composer.json', (string) json_encode([
        'name' => 'tests/hello', 'version' => '1.1.0', 'type' => 'teme-plugin',
    ], JSON_UNESCAPED_SLASHES));
    $zip->addFromString('hello-extension/noise.bin', random_bytes(4096)."\xff\xfe\x00\x80");
    $zip->setCompressionName('hello-extension/noise.bin', ZipArchive::CM_STORE);
    $zip->close();

    return $path;
}

beforeEach(function (): void {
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

    // Version 1.0.0 of the same package is installed from the admin, so the readout says what the upload replaces.
    $root = extFolder(['tests/hello' => ['type' => 'teme-plugin', 'version' => '1.0.0']]);
    $release = $root.'/releases/'.basename((string) readlink($root.'/current'));
    File::copyDirectory(PluginFixtures::path('hello'), "{$release}/vendor/tests/hello");
    PluginFixtures::use("{$release}/vendor/tests/hello");
    $this->admin = User::factory()->create()->assignRole('administrator');
    $this->actingAs($this->admin)->get(route('plugins.index'))->assertOk();

    $this->archive = uploadAsciiZip();
});

afterEach(function (): void {
    @unlink($this->archive);
});

/**
 * Opens the Upload ZIP tab and chooses the archive.
 */
function uploadChoose($page, string $archive): void
{
    $page->navigate('/admin/plugins');
    $page->click('[data-test="plugins-add"]');
    shellSettled($page, '[data-test="extension-add-sheet"]');
    $page->click('[data-test="extension-tab-upload"]');
    cmWaitUntil($page, "document.querySelector('[data-test=\"extension-tab-upload\"]').dataset.state === 'active'");
    $page->attach('[data-test="extension-upload"]', $archive);
}

/**
 * Checks the sheet's readout of the archive: its package and version, and the installed version it replaces.
 */
function uploadReadBack($page): void
{
    $page->assertSeeIn('[data-test="extension-uploaded"]', 'Package tests/hello')
        ->assertSeeIn('[data-test="extension-uploaded"]', 'Version 1.1.0')
        ->assertSeeIn('[data-test="extension-replaces"]', 'Installed now 1.0.0')
        ->assertSeeIn('[data-test="extension-replaces"]', 'This replaces it');
}

it('keeps the chosen ZIP byte for byte and reads it back, asking for the password in place and then with it fresh', function (): void {
    $page = cmSignIn($this->admin)->resize(1280, 900);
    $sha = hash_file('sha256', $this->archive);

    // The confirmation has lapsed: the first send is answered 423, the password is asked for in place and the same file is sent again.
    uploadChoose($page, $this->archive);
    cmWaitUntil($page, 'document.querySelector(\'[data-test="fresh-password-input"]\') !== null');
    shellSettled($page, '[data-slot="dialog-content"]');
    $page->type('[data-test="fresh-password-input"]', 'password')->click('[data-test="fresh-password-confirm"]');
    cmWaitUntil($page, 'document.querySelector(\'[data-test="extension-uploaded"]\') !== null');

    uploadReadBack($page);

    $lapsed = DB::table('extension_uploads')->first();
    expect(DB::table('extension_uploads')->count())->toBe(1)
        ->and((int) $lapsed->size)->toBe(filesize($this->archive))
        ->and($lapsed->sha256)->toBe($sha)
        ->and(DB::selectOne('SELECT encode(sha256(bytes), \'hex\') AS hash FROM extension_uploads')->hash)->toBe($sha);

    // The confirmation is fresh now: the file goes straight through, with no password asked for.
    uploadChoose($page, $this->archive);
    cmWaitUntil($page, 'document.querySelector(\'[data-test="extension-uploaded"]\') !== null');

    $page->assertDontSee('Confirm your password');
    uploadReadBack($page);

    expect(DB::table('extension_uploads')->count())->toBe(2)
        ->and(DB::table('extension_uploads')->pluck('sha256')->unique()->all())->toBe([$sha])
        ->and(DB::selectOne('SELECT count(*) AS total FROM extension_uploads WHERE encode(sha256(bytes), \'hex\') = ? AND size = ?', [$sha, filesize($this->archive)])->total)->toBe(2);
});

it('reads a real binary ZIP, with bytes above 0x7F, unchanged', function (): void {
    $archive = uploadBinaryZip();
    $page = cmSignIn($this->admin)->resize(1280, 900);

    expect(preg_match_all('/[\x80-\xff]/', (string) file_get_contents($archive)))->toBeGreaterThan(1000);

    uploadChoose($page, $archive);
    cmWaitUntil($page, 'document.querySelector(\'[data-test="fresh-password-input"]\') !== null');
    shellSettled($page, '[data-slot="dialog-content"]');
    $page->type('[data-test="fresh-password-input"]', 'password')->click('[data-test="fresh-password-confirm"]');
    cmWaitUntil($page, 'document.querySelector(\'[data-test="extension-uploaded"]\') !== null');

    uploadReadBack($page);

    expect(DB::selectOne('SELECT encode(sha256(bytes), \'hex\') AS hash FROM extension_uploads')->hash)->toBe(hash_file('sha256', $archive));

    @unlink($archive);
});
