<?php

declare(strict_types=1);

it('names every plugin table filter\'s empty choice by its label and all, never Any or All plus the label (#505, #1273)', function (): void {
    $source = file_get_contents(resource_path('js/components/plugins/area/area-table.tsx'));

    expect($source)->toContain("emptyLabel={__(':label: all'")
        ->and($source)->not->toContain("__('All :label'")
        ->and($source)->not->toContain("__('Any :filter'");
});
