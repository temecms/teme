<?php

declare(strict_types=1);

use App\Domain\Import\File\ContentBlocks;
use App\Domain\Import\File\Jobs\ReadImportFile;
use App\Domain\Import\Models\ImportFile;
use App\Domain\Support\Security\JobActor;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Fixtures\Import\ExportFiles;
use Tests\Fixtures\Import\FileImports;
use Tests\Fixtures\Updates\UpdateDrill;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
    $this->admin = User::factory()->create()->assignRole('administrator');
    Storage::fake('local');
    app()->instance(ContentBlocks::class, ExportFiles::blocks());
});

/**
 * A file's rows, by list and object, without the file's own ID.
 *
 * @return array<string, array<int, mixed>>
 */
function surviveFileRows(ImportFile $file): array
{
    $rows = [];

    foreach (DB::table('import_file_rows')->where('file_id', $file->id)->orderBy('list')->orderBy('object_id')->get() as $row) {
        $rows[$row->list][(int) $row->object_id] = json_decode($row->payload, true);
    }

    return $rows;
}

it('reads an export file the update meets part way to the same rows as a read nothing met', function (string $way): void {
    $whole = FileImports::ready('companion-site.xml', $this->admin);

    // Each item's blocks take half a minute, so a part reads two items and queues the next.
    $clock = CarbonImmutable::parse('2026-11-22 10:00:00');
    CarbonImmutable::setTestNow($clock);
    app()->instance(ContentBlocks::class, ContentBlocks::using(function (string $html) use (&$clock): array {
        $clock = $clock->addSeconds(30);
        CarbonImmutable::setTestNow($clock);

        return ExportFiles::blocks()->parsed($html);
    }, fn (string $html): string => '<p>'.trim($html).'</p>'));

    $drill = UpdateDrill::onTheQueue();
    $file = FileImports::uploaded('companion-site.xml', $this->admin);
    dispatch(new ReadImportFile($file->id, JobActor::person($this->admin->id)));

    expect($drill->run($way, 2))->toBeTrue()
        ->and($drill->met)->toBe($way === UpdateDrill::BETWEEN ? [] : [ReadImportFile::class]);
    CarbonImmutable::setTestNow();

    expect($file->refresh()->state)->toBe('ready')
        ->and($file->read_items)->toBe($whole->read_items)
        ->and(surviveFileRows($file))->toBe(surviveFileRows($whole))
        ->and(DB::table('jobs')->count())->toBe(0)
        ->and(DB::table('failed_jobs')->count())->toBe(0);
})->with(UpdateDrill::ways());
