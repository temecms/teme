<?php

declare(strict_types=1);

use App\Domain\Plugins\Editor\PanelValidator;

it('draws every icon a plugin’s area or panel may name, those Lucide has renamed too (issue 1867)', function (): void {
    expect(guardNode('lucide-icons.mjs', ['names' => PanelValidator::icons()]))->toBe([])
        ->and(guardNode('lucide-icons.mjs', ['names' => ['no-such-icon']]))->toBe(['no-such-icon']);
});
