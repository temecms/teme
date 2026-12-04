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
    config(['teme.import.file_paths' => [$this->folder]]);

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

it('refuses a path outside the allowed folders', function (): void {
    $outside = sys_get_temp_dir().DIRECTORY_SEPARATOR.'teme-import-outside-'.Str::random(8).'.xml';
    copy(ExportFiles::path('companion-site.xml'), $outside);

    expect(fn () => scElevated(fn (): array => app(AttachImportFile::class)->execute(new AttachImportFileInput($outside, null))))
        ->toThrow(ValidationException::class);

    unlink($outside);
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
