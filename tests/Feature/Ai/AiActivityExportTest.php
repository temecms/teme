<?php

declare(strict_types=1);

use App\Domain\Ai\AiFailureType;
use App\Domain\Ai\AiOutcome;
use App\Domain\Ai\AiUsage;
use App\Domain\Ai\Queries\AiActivityList;
use App\Domain\Support\Csv;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

// Tools › AI activity as a CSV file (issue 206).

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
    aiFake();
    aiTask('tidy');
    aiTask('outline');
    $this->ada = User::factory()->create(['name' => 'Ada Admin'])->assignRole('administrator');
    $this->eze = User::factory()->create(['name' => 'Eze Editor'])->assignRole('editor');
    cmSettings(['timezone' => 'Africa/Lagos'], 'general');

    // The file's lines as cells, its headings first.
    $this->file = function (string $query = ''): array {
        $file = (string) $this->actingAs($this->ada)->get('/admin/tools/ai-activity/export'.$query)
            ->assertOk()
            ->assertHeader('Content-Type', 'text/csv; charset=UTF-8')
            ->streamedContent();

        expect($file)->toStartWith(Csv::START);
        $lines = explode("\n", rtrim(substr($file, strlen(Csv::START)), "\n"));

        return array_map(fn (string $line): array => str_getcsv($line, escape: ''), $lines);
    };
});

it('writes each request as a line, newest first, at the site’s own time', function (): void {
    $item = lifecycleDraft($this->eze, 'Boats, nets and "quays"');
    $this->travelTo(CarbonImmutable::parse('2026-11-12 14:03:22', 'UTC'));
    actvRow($this->eze, ['subjectId' => $item->id, 'usage' => new AiUsage(input: 1_200, output: 80, cacheRead: 300, cacheWrite: 20, searches: 2)]);
    $this->travelTo(CarbonImmutable::parse('2026-11-12 14:05:00', 'UTC'));
    actvRow($this->ada, ['subjectId' => $item->id, 'task' => 'outline', 'variant' => null, 'outcome' => AiOutcome::Failed, 'failure' => AiFailureType::Timeout, 'usage' => new AiUsage, 'costMicrounits' => null, 'latencyMs' => 60_000]);

    expect(($this->file)())->toBe([
        ['When (Africa/Lagos)', 'Person', 'Task', 'Option', 'Plugin', 'Item', 'Result', 'Service', 'Model', 'Tokens in', 'Tokens out', 'Web searches', 'Cost (US dollars)', 'Seconds'],
        ['2026-11-12 15:05:00', 'Ada Admin', 'Outline', '', '', 'Boats, nets and "quays"', 'Failed', aiFake()->label(), 'fake-text', '0', '0', '0', '0.000000', '60.0'],
        ['2026-11-12 15:03:22', 'Eze Editor', 'Tidy', 'Shorter', '', 'Boats, nets and "quays"', 'Suggested', aiFake()->label(), 'fake-text', '1520', '80', '2', '0.001400', '2.3'],
    ]);
});

it('holds only what the screen’s filters leave', function (): void {
    actvRow($this->eze);
    actvRow($this->ada);
    actvRow($this->ada, ['task' => 'outline']);

    expect(($this->file)())->toHaveCount(4)
        ->and(array_column(($this->file)('?person='.$this->ada->id), 1))->toBe(['Person', 'Ada Admin', 'Ada Admin'])
        ->and(array_column(($this->file)('?task=outline'), 2))->toBe(['Task', 'Outline'])
        ->and(($this->file)('?month=2020-01'))->toHaveCount(1);
});

it('names the file by the month it holds', function (): void {
    $this->actingAs($this->ada)->get('/admin/tools/ai-activity/export')->assertDownload('ai-activity.csv');
    $this->actingAs($this->ada)->get('/admin/tools/ai-activity/export?month=2026-11')->assertDownload('ai-activity-2026-11.csv');
});

it('writes every request of a long record once', function (): void {
    actvFiller($this->eze, AiActivityList::MOST + 5);

    $lines = ($this->file)();
    $times = array_column(array_slice($lines, 1), 0);
    $sorted = $times;
    rsort($sorted);

    expect($times)->toHaveCount(AiActivityList::MOST + 5)
        ->and(array_unique($times))->toHaveCount(AiActivityList::MOST + 5)
        ->and($times)->toBe($sorted);
});

it('leaves the cost empty for a model with no price, never 0', function (): void {
    actvRow($this->eze, ['model' => 'fake-unpriced', 'costMicrounits' => null]);

    expect(($this->file)()[1][12])->toBe('');
});

it('never lets a title run as a formula in a spreadsheet', function (): void {
    $item = lifecycleDraft($this->eze, '=HYPERLINK("https://example.org")');
    actvRow($this->eze, ['subjectId' => $item->id]);

    expect(($this->file)()[1][5])->toBe('\'=HYPERLINK("https://example.org")');
});

it('is for whoever may see the record', function (): void {
    $this->actingAs($this->eze)->get('/admin/tools/ai-activity/export')->assertForbidden();
});
