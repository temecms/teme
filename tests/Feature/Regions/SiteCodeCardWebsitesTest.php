<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Process;

/*
 * A Custom HTML card's websites by kind as its settings write them
 * (site-code-websites.ts, issue 883), run in Node: a host kept from before
 * kinds stays as it was until a person changes it, so an old card never
 * meets the newer rules for hosts nobody touched.
 */

it('keeps an old card\'s hosts as they were until a person changes them, and names the rest by kind', function (): void {
    if (Process::run(['node', '--version'])->failed()) {
        $this->markTestSkipped('Node is not installed.');
    }

    $run = Process::path(base_path())->timeout(60)->run([
        'node', '--import', './tests/Fixtures/editor-hooks.mjs',
        'resources/js/components/editor/cards/site-code-websites.test.mjs',
    ]);

    expect($run->successful())->toBeTrue($run->output().$run->errorOutput())
        ->and($run->output())->toContain('All site-code-websites tests passed.')
        ->not->toContain('not ok');
});
