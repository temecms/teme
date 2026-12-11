<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Process;

/*
 * A plugin card's second line in the editor's insert menu (insert-entries.ts),
 * run in Node: the card's own description, then the plugin (issue #1148).
 */

it('shows a plugin card\'s own description, then the plugin, in the insert menu', function (): void {
    if (Process::run(['node', '--version'])->failed()) {
        $this->markTestSkipped('Node is not installed.');
    }

    $run = Process::path(base_path())->timeout(60)->run([
        'node', '--import', './tests/Fixtures/editor-hooks.mjs',
        'resources/js/components/editor/insert-entries.test.mjs',
    ]);

    expect($run->successful())->toBeTrue($run->output().$run->errorOutput())
        ->and($run->output())->toContain('All insert-entries tests passed.')
        ->not->toContain('not ok');
});
