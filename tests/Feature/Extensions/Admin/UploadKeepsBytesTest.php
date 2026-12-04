<?php

declare(strict_types=1);

use App\Domain\Support\Security\Elevation;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

require_once __DIR__.'/support.php';

uses(RefreshDatabase::class);

/**
 * A plugin ZIP as a person would choose it from disk: the fixture package inside its one top-level folder,
 * plus a deflated file of random bytes, so the archive holds bytes that are not valid text.
 */
function uploadFixtureZip(): string
{
    $path = tempnam(sys_get_temp_dir(), 'teme-upload-keeps-').'.zip';
    $zip = new ZipArchive;
    $zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);
    $folder = base_path('tests/Fixtures/Extensions/packages/hello-extension');

    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($folder, FilesystemIterator::SKIP_DOTS)) as $file) {
        $zip->addFromString('hello-extension/'.str_replace(DIRECTORY_SEPARATOR, '/', substr($file->getPathname(), strlen($folder) + 1)), (string) file_get_contents($file->getPathname()));
    }

    $zip->addFromString('hello-extension/noise.bin', random_bytes(4096).str_repeat("\xff\xfe\x00\x80", 512));
    $zip->close();

    return $path;
}

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
    config(['teme.extensions.path' => null]);
    $this->admin = User::factory()->create()->assignRole('administrator');
    app()->forgetInstance(Elevation::class);
    $this->path = uploadFixtureZip();
    $this->file = fn () => new UploadedFile($this->path, 'hello-extension.zip', 'application/zip', null, true);
});

afterEach(function (): void {
    @unlink($this->path);
});

it('stores an uploaded ZIP with the size and SHA-256 of the file as chosen, byte for byte', function (): void {
    $this->actingAs($this->admin)->withSession(scConfirmed())->from('/admin/plugins')
        ->post('/admin/extensions/uploads', ['archive' => ($this->file)()], ['X-Teme-Ask-In-Place' => '1'])
        ->assertInertiaFlash('extensionUpload.package', 'fixtures/hello-extension')
        ->assertInertiaFlash('extensionUpload.version', '1.0.0');

    $row = DB::selectOne('SELECT size, sha256, encode(bytes, \'base64\') AS bytes, encode(sha256(bytes), \'hex\') AS stored_hash FROM extension_uploads');

    expect($row->size)->toBe(filesize($this->path))
        ->and($row->sha256)->toBe(hash_file('sha256', $this->path))
        ->and($row->stored_hash)->toBe(hash_file('sha256', $this->path))
        ->and(base64_decode(str_replace("\n", '', $row->bytes), true))->toBe((string) file_get_contents($this->path));
});

it('keeps the same bytes when the request is sent again after the password was asked for in place', function (): void {
    $first = $this->actingAs($this->admin)->from('/admin/plugins')
        ->post('/admin/extensions/uploads', ['archive' => ($this->file)()], ['X-Teme-Ask-In-Place' => '1']);

    $first->assertStatus(423);
    expect(DB::table('extension_uploads')->count())->toBe(0);

    $this->withSession(scConfirmed())->from('/admin/plugins')
        ->post('/admin/extensions/uploads', ['archive' => ($this->file)()], ['X-Teme-Ask-In-Place' => '1'])
        ->assertInertiaFlash('extensionUpload.package', 'fixtures/hello-extension');

    $row = DB::selectOne('SELECT size, sha256, encode(sha256(bytes), \'hex\') AS stored_hash FROM extension_uploads');

    expect(DB::table('extension_uploads')->count())->toBe(1)
        ->and($row->size)->toBe(filesize($this->path))
        ->and($row->sha256)->toBe(hash_file('sha256', $this->path))
        ->and($row->stored_hash)->toBe(hash_file('sha256', $this->path));
});
