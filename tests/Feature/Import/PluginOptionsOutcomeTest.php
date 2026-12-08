<?php

declare(strict_types=1);

use App\Domain\Import\ImportRunKind;
use App\Domain\Import\Models\ImportMapEntry;
use App\Domain\Import\Models\ImportMessageRecord;
use App\Domain\Import\PluginData\PluginDataGoneStep;
use App\Domain\Import\PluginData\PluginDataPhase;
use App\Domain\Import\PluginData\PluginOptionsStep;
use App\Domain\Import\Queries\ImportScreen;
use App\Domain\Plugins\Operations\EnablePlugin;
use App\Domain\Plugins\Operations\Input\EnablePluginInput;
use App\Domain\Plugins\PluginLoader;
use App\Domain\Support\Security\Elevation;
use App\Domain\Support\Security\OperatorElevation;
use App\Domain\Taxonomy\Models\Term;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Teme\Contracts\Import\ImportOutcome;
use Tests\Fixtures\Plugins\ImporterReporting\ReportingImporter;
use Tests\Fixtures\Plugins\PluginFixtures;

uses(RefreshDatabase::class);

require_once dirname(__DIR__, 2).'/Fixtures/plugins/importer-reporting/src/ReportingImporter.php';

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
    app()->instance(Elevation::class, new OperatorElevation);
    ReportingImporter::$answer = null;
    ReportingImporter::$refuses = false;
    $this->companion = importFake();
    $this->companion->items('probe', ['name' => 'teme-companion', 'version' => '0.3.0', 'api' => 2, 'application_passwords' => true]);
    ReportingImporter::$received = [];
    PluginFixtures::use('importer-reporting');
    $manifest = PluginFixtures::manifest('importer-reporting');
    app(EnablePlugin::class)->execute(new EnablePluginInput('tests/importer-reporting', $manifest['version'], $manifest['capabilities'], [], [], null));
    app(PluginLoader::class)->load();
    $this->companion->wordpress(options: ['importer_mode' => 'a:1:{s:4:"open";b:1;}'], posts: [], users: []);
    importPhaseAlone(app(PluginOptionsStep::class), app(PluginDataPhase::class), app(PluginDataGoneStep::class));
    $this->source = importSource();
});

afterEach(fn () => PluginFixtures::forget());

/** The importer's row for its options in the run's report. */
function optionsRow(string $runId): ?array
{

    return collect(app(ImportScreen::class)->report($runId)['types'])->firstWhere('type', 'plugin:importer');
}

it('asks an importer that reports its options for its outcome, and the report has its row', function (): void {
    $run = importRun($this->source);

    expect(optionsRow($run->id))->toMatchArray(['label' => 'Importer (plugin)', 'created' => 1, 'updated' => 0, 'skipped' => 0, 'failed' => 0])
        ->and(ImportMapEntry::query()->where('object_type', 'plugin-options')->pluck('object_id')->all())->toBe(['importer']);

    // A second run updates the row, it doesn't add one.
    $again = importRun($this->source, kind: ImportRunKind::CatchUp);

    expect(optionsRow($again->id))->toMatchArray(['created' => 0, 'updated' => 1]);
});

it('reports a skipped or failed options outcome with its sentence', function (): void {
    ReportingImporter::$answer = ImportOutcome::skipped('Nothing to bring across.');
    $run = importRun($this->source);

    expect(optionsRow($run->id))->toMatchArray(['skipped' => 1, 'failed' => 0])
        ->and(ImportMessageRecord::query()->where('run_id', $run->id)->where('code', 'plugin-data.options-skipped')->value('message'))->toBe('Nothing to bring across.');

    ReportingImporter::$answer = ImportOutcome::failed('The endpoint is gone.');
    $failed = importRun($this->source);

    expect(optionsRow($failed->id))->toMatchArray(['failed' => 1])
        ->and(ImportMessageRecord::query()->where('run_id', $failed->id)->where('code', 'plugin-data.options-failed')->value('message'))->toBe('The endpoint is gone.');
});

it('says which key a refused write was about, and why', function (): void {
    ReportingImporter::$refuses = true;
    $run = importRun($this->source);
    $message = (string) ImportMessageRecord::query()->where('run_id', $run->id)->where('code', 'plugin-data.options-refused')->value('message');

    expect($message)->toContain('“endpoint”')->toContain('It must be an https address.');
});

it('tells the importer the person the run runs as, and the term a WordPress term became', function (): void {
    $term = Term::query()->create(['taxonomy' => 'category', 'name' => 'News', 'slug' => 'news']);
    ImportMapEntry::query()->create([
        'source_id' => $this->source->id, 'object_type' => 'term', 'object_id' => '11', 'teme_type' => 'term', 'teme_id' => (string) $term->id,
        'status' => 'imported', 'outcome' => 'created', 'source_hash' => str_repeat('0', 64), 'facts' => [], 'imported_at' => now(),
    ]);

    // The operator is no person a plugin can write for.
    importRun($this->source);
    $operator = ReportingImporter::$received;

    expect($operator['person'])->toBeNull()
        ->and($operator['term'])->toBe((string) $term->id)
        ->and($operator['otherTaxonomy'])->toBeNull();

    $person = User::factory()->create()->assignRole('administrator');
    importRun($this->source, $person, ImportRunKind::CatchUp);
    $received = ReportingImporter::$received;

    expect($received['person'])->toBe((string) $person->id);
});
