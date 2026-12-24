<?php

declare(strict_types=1);

use App\Domain\Media\Images\MainColour;

it('picks the strongest colour rather than the average of them all', function (): void {
    // Mostly pale sky and grey road, with a red car: the average would be a muddy grey.
    $pixels = [...array_fill(0, 60, [150, 150, 150]), ...array_fill(0, 25, [220, 30, 30]), ...array_fill(0, 15, [180, 200, 220])];

    expect(MainColour::of($pixels))->toBe('#dc1e1e');
});

it('keeps reds on both sides of the colour wheel together', function (): void {
    $pixels = [...array_fill(0, 30, [200, 0, 10]), ...array_fill(0, 30, [200, 10, 0]), ...array_fill(0, 40, [0, 0, 200])];

    expect(MainColour::of($pixels))->toBe('#c80505');
});

it('gives a grey for a picture with hardly any colour, and nothing for no pixels', function (): void {
    expect(MainColour::of([[0, 0, 0], [200, 200, 200]]))->toBe('#646464')
        ->and(MainColour::of([[120, 121, 120], [120, 120, 121]]))->toBe('#787979')
        ->and(MainColour::of([]))->toBeNull();
});
