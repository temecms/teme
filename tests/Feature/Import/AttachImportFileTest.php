<?php

declare(strict_types=1);

use App\Domain\Import\Models\ImportFile;
use App\Domain\Import\Operations\AttachImportFile;
use App\Domain\Import\Operations\Input\AttachImportFileInput;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\Fixtures\Import\ExportFiles;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
    $this->admin = User::factory()->create(['name' => 'Ada Admin'])->assignRole('administrator');
    $this->editor = User::factory()->create()->assignRole('editor');
    Storage::disk('local')->deleteDirectory('imports');
    Storage::disk('local')->makeDirectory('imports');

    $this->folder = sys_get_temp_dir().DIRECTORY_SEPARATOR.'teme-import-file-'.Str::random(10);
    mkdir($this->folder);

    $this->export = $this->folder.DIRECTORY_SEPARATOR.'harbour.xml';
    copy(ExportFiles::path('companion-site.xml'), $this->export);
});

afterEach(function (): void {
    Storage::disk('local')->deleteDirectory('imports');

    if (is_file($this->export)) {
        unlink($this->export);
    }

    if (is_dir($this->folder)) {
        rmdir($this->folder);
    }
});

it('writes no import file when an editor attaches one', function (): void {
    $before = DB::table('import_files')->count();

    expect(fn () => app(AttachImportFile::class)->execute(new AttachImportFileInput($this->export, (string) $this->editor->id)))
        ->toThrow(AuthorizationException::class, 'Not permitted to import a site.')
        ->and(DB::table('import_files')->count())->toBe($before);
});

it('refuses a path outside the folders teme:import:uploads allows: the application’s own files (issue 901)', function (): void {
    expect(fn () => scElevated(fn (): array => app(AttachImportFile::class)->execute(new AttachImportFileInput(ExportFiles::path('companion-site.xml'), null))))
        ->toThrow(ValidationException::class, 'That path is among the application’s own files. Keep the export in another folder on this server.')
        ->and(ImportFile::query()->count())->toBe(0);
});

it('attaches an export larger than its memory allows without reading it whole, with no size limit (issue 901)', function (): void {
    Queue::fake();
    config(['teme.import.max_file_mb' => 1]);
    $large = $this->folder.DIRECTORY_SEPARATOR.'large.xml';
    $handle = fopen($large, 'wb');
    fwrite($handle, "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n<rss version=\"2.0\" xmlns:wp=\"http://wordpress.org/export/1.2/\">\n<channel>\n<!--");
    $piece = str_repeat('a quiet harbour at dawn ', 43_691);

    for ($written = 0; $written < 64; $written++) {
        fwrite($handle, $piece);
    }

    fwrite($handle, "-->\n</channel>\n</rss>\n");
    fclose($handle);
    $size = filesize($large);

    gc_collect_cycles();
    memory_reset_peak_usage();
    $before = memory_get_usage();

    scElevated(fn (): array => app(AttachImportFile::class)->execute(new AttachImportFileInput($large, null)));

    $grew = memory_get_peak_usage() - $before;
    $file = ImportFile::query()->sole();
    unlink($large);

    expect($size)->toBeGreaterThan(64 * 1024 * 1024)
        ->and($grew)->toBeLessThan(8 * 1024 * 1024)
        ->and($file->size_bytes)->toBe($size)
        ->and(Storage::disk('local')->size($file->path()))->toBe($size);
});

it('refuses a file that is not a WordPress export', function (): void {
    $plain = $this->folder.DIRECTORY_SEPARATOR.'notes.txt';
    file_put_contents($plain, "hello\n");

    expect(fn () => scElevated(fn (): array => app(AttachImportFile::class)->execute(new AttachImportFileInput($plain, null))))
        ->toThrow(ValidationException::class);

    unlink($plain);
});

it('refuses an export that is already attached', function (): void {
    Queue::fake();

    scElevated(fn (): array => app(AttachImportFile::class)->execute(new AttachImportFileInput($this->export, null)));

    expect(fn () => scElevated(fn (): array => app(AttachImportFile::class)->execute(new AttachImportFileInput($this->export, null))))
        ->toThrow(ValidationException::class)
        ->and(ImportFile::query()->count())->toBe(1);
});

it('attaches an export from the console and reaches the plan once read', function (): void {
    $this->artisan('teme:import:file', ['path' => $this->export])
        ->assertSuccessful();

    $file = ImportFile::query()->sole();

    expect($file->state)->toBe('ready')
        ->and($file->name)->toBe('harbour.xml')
        ->and($file->source_id)->not->toBeNull();

    $this->actingAs($this->admin)
        ->get('/admin/tools/import/'.$file->source_id)
        ->assertOk()
        ->assertInertia(fn ($page) => $page->loadDeferredProps(fn ($reload) => $reload
            ->has('plan.fileForm')));
});
