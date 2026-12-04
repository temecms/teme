<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('writes the export reference from the kinds', function (): void {
    $path = storage_path('framework/testing/export-reference.md');

    $this->artisan('teme:docs:export', ['--output' => $path])->assertSuccessful();

    expect(file_get_contents($path))
        ->toContain('# Export format reference')
        ->toContain('## `contents.ndjson`')
        ->toContain('## `manifest.json`');
});

it('keeps the committed export reference in step with the command', function (): void {
    $path = storage_path('framework/testing/export-reference-drift.md');

    $this->artisan('teme:docs:export', ['--output' => $path])->assertSuccessful();

    expect(file_get_contents($path))->toBe(file_get_contents(base_path('docs/reference/export.md')));
});
