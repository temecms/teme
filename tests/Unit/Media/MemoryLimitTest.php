<?php

declare(strict_types=1);

use App\Domain\Media\MemoryLimit;

it('says whether a limit is below a size', function (string $limit, bool $below): void {
    expect(MemoryLimit::isBelow($limit, 1024 * 1024 * 1024))->toBe($below);
})->with([
    'lower in megabytes' => ['512M', true],
    'the same' => ['1024M', false],
    'higher in gigabytes' => ['2G', false],
    'unlimited' => ['-1', false],
    'plain bytes below' => ['134217728', true],
    'kilobytes below' => ['2048K', true],
]);

it('leaves a higher or unlimited limit alone and raises a lower one', function (): void {
    $original = ini_get('memory_limit');

    try {
        ini_set('memory_limit', '2G');
        MemoryLimit::raiseTo(1024 * 1024 * 1024);
        expect(ini_get('memory_limit'))->toBe('2G');

        ini_set('memory_limit', '-1');
        MemoryLimit::raiseTo(1024 * 1024 * 1024);
        expect(ini_get('memory_limit'))->toBe('-1');

        ini_set('memory_limit', '768M');
        MemoryLimit::raiseTo(1024 * 1024 * 1024);
        expect(ini_get('memory_limit'))->toBe((string) (1024 * 1024 * 1024));
    } finally {
        ini_set('memory_limit', (string) $original);
    }
});
