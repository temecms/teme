<?php

declare(strict_types=1);

use App\Domain\Export\ExportContext;
use App\Domain\Export\ExportFailed;
use App\Domain\Export\ExportKind;
use App\Domain\Export\ExportKinds;
use App\Domain\Export\ExportSnapshot;
use App\Domain\Updates\Queries\RunningWork;
use Database\Seeders\RoleSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Fixtures\Export\ExportAs;
use Tests\Fixtures\Export\ProbeKind;
use Tests\Fixtures\Export\SampleSite;
use Tests\Fixtures\Updates\UpdateDrill;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
    $this->folder = ExportAs::freshFolder();
});

afterEach(function (): void {
    ExportAs::remove($this->folder);

    if (isset($this->again)) {
        ExportAs::remove($this->again);
    }

    DB::setDefaultConnection('pgsql');
    DB::purge('export_update_probe');
});

/**
 * An export kind that does $during once the kinds before it are written, as an update arriving mid-export, and
 * writes one line.
 */
function surviveExportKind(Closure $during): ExportKind
{
    return new class($during) implements ExportKind
    {
        public function __construct(private readonly Closure $during) {}

        public function name(): string
        {
            return 'update_probe';
        }

        public function version(): int
        {
            return 1;
        }

        public function description(): string
        {
            return 'A line written after the update came.';
        }

        public function noun(): string
        {
            return 'probe|probes';
        }

        public function fields(): array
        {
            return ['n' => 'A number.'];
        }

        public function lines(ExportContext $context): iterable
        {
            ($this->during)();

            yield ['n' => 1];
        }
    };
}

it('finishes an export the update meets part way, from the moment it began, while the update waits to change what it read', function (): void {
    // The export runs as teme:export does, outermost on a session of its own; the update runs on the test's.
    $update = DB::connection();
    $probe = DB::connectUsing('export_update_probe', [...$update->getConfig(), 'name' => 'export_update_probe'], force: true);
    $seen = [];

    app()->instance(ExportKinds::class, new ExportKinds([...(new ExportKinds)->all(), surviveExportKind(function () use ($update, &$seen): void {
        $seen['running'] = app(RunningWork::class)->kinds();
        $seen['users'] = DB::table('users')->count();

        // The release's migration, and the workers told to restart, while the export runs.
        DB::setDefaultConnection('pgsql');
        UpdateDrill::onTheQueue()->update();
        $seen['probe'] = Schema::hasTable('deploy_probe');

        try {
            // A migration that changes a table the export read waits for it: here, only a second.
            $update->transaction(function () use ($update): void {
                $update->statement("SET LOCAL lock_timeout = '1s'");
                $update->statement('ALTER TABLE users ADD COLUMN update_probe integer');
            });
            $seen['altered'] = true;
        } catch (QueryException $waited) {
            $seen['altered'] = $waited->getCode();
        }

        DB::setDefaultConnection('export_update_probe');
    })]));

    // One moment of the database, as teme:export's outermost transaction holds it; rolled back after, so the
    // security event the export records never outlives the test.
    $probe->beginTransaction();
    ExportSnapshot::hold($probe);
    DB::setDefaultConnection('export_update_probe');

    try {
        $exported = ExportAs::operator($this->folder);
    } finally {
        DB::setDefaultConnection('pgsql');
        $probe->rollBack();
    }

    expect($seen['running'])->toBe([['kind' => 'exports', 'count' => 1]])
        ->and($seen['probe'])->toBeTrue()
        ->and($seen['altered'])->toBe('55P03')
        ->and(count(ExportAs::lines($this->folder, 'people')))->toBe($seen['users'])
        ->and(array_column(ExportAs::lines($this->folder, 'update_probe'), 'n'))->toBe([1])
        ->and($exported->folder)->toBe($this->folder)
        ->and(app(RunningWork::class)->kinds())->toBe([]);
});

it('leaves nothing behind when the update cuts an export off part way, and the next export writes the whole site', function (): void {
    SampleSite::make();
    app()->instance(ExportKinds::class, new ExportKinds([...(new ExportKinds)->all(), new ProbeKind('probes', [['n' => 1], ['n' => 2]], failAfter: 1)]));

    expect(fn () => ExportAs::operator($this->folder))->toThrow(ExportFailed::class);
    expect(file_exists($this->folder))->toBeFalse()
        ->and(ExportAs::leftovers($this->folder))->toBe([]);

    UpdateDrill::onTheQueue()->update();
    app()->instance(ExportKinds::class, new ExportKinds([...(new ExportKinds)->all(), new ProbeKind('probes', [['n' => 1], ['n' => 2]])]));
    ExportAs::operator($this->folder);
    // The same site exported again, never met by an update: the one to compare with.
    $this->again = ExportAs::freshFolder();
    ExportAs::operator($this->again);

    $lines = fn (string $folder): array => array_column(ExportAs::manifest($folder)['files'], 'lines', 'kind');

    expect(array_column(ExportAs::lines($this->folder, 'probes'), 'n'))->toBe([1, 2])
        ->and($lines($this->folder))->toBe($lines($this->again))
        ->and($lines($this->folder)['contents'])->toBeGreaterThan(0);
});
