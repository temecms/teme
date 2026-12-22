<?php

declare(strict_types=1);

use App\Domain\Plugins\Area\AreaForms;
use App\Domain\Plugins\Queries\PluginAreaScreen;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

// What a plugin's record form and area page take from a request (issue 428).

/** One declared field, filled with the keys DeclaredArea gives. @return array<string, mixed> */
function strictField(string $type): array
{
    return [
        'key' => 'at', 'type' => $type, 'label' => 'Amount', 'description' => '', 'required' => false,
        'default' => null, 'options' => [], 'min' => null, 'max' => null, 'maxLength' => null, 'taxonomy' => null, 'storeAs' => null,
        'choices' => null, 'fields' => [], 'minItems' => 0, 'maxItems' => 20, 'itemLabel' => '', 'itemTitle' => null,
        'visibleWhen' => [], 'scripts' => false, 'multiple' => false,
    ];
}

it('refuses a number that is not finite', function (string $sent): void {
    expect(fn () => AreaForms::validated([strictField('number')], ['at' => $sent]))->toThrow(ValidationException::class, 'Amount must be a number.');
})->with(['1e400', '-1e400']);

it('keeps every finite number', function (string $sent, int|float $kept): void {
    expect(AreaForms::validated([strictField('number')], ['at' => $sent])['at'])->toBe($kept);
})->with([['12', 12], ['-0.5', -0.5], ['1e3', 1000.0]]);

it('refuses words and dates that do not exist as a date and time', function (string $sent): void {
    expect(fn () => AreaForms::validated([strictField('datetime')], ['at' => $sent]))->toThrow(ValidationException::class, 'Amount must be a date and time.');
})->with(['tomorrow', 'now', '+1 week', 'first monday of january 2027', '2026-02-31T09:00', '2026-12-22T25:00', '22/12/2026 09:00']);

it('takes a date and time as the form writes it, in the site’s zone, and as one is stored', function (string $sent, string $kept): void {
    cmSettings(['timezone' => 'Africa/Lagos'], 'general');

    expect(AreaForms::validated([strictField('datetime')], ['at' => $sent])['at'])->toBe($kept);
})->with([
    ['2026-12-22T09:30', '2026-12-22T09:30:00+01:00'],
    ['2026-12-22T09:30:15', '2026-12-22T09:30:15+01:00'],
    ['2026-12-22T09:30:00+00:00', '2026-12-22T09:30:00+00:00'],
    ['2028-02-29T09:30:00Z', '2028-02-29T09:30:00+00:00'],
]);

it('gives an area page back only what its own tables ask', function (): void {
    $blocks = [['id' => 'ads', 'type' => 'table', 'filters' => [['id' => 'place']]], ['id' => 'views', 'type' => 'figures']];

    expect(PluginAreaScreen::asks($blocks, [
        'ads' => ['page' => '2', 'search' => 'tea', 'sort' => ['x'], 'filters' => ['place' => 'top', 'other' => 'y'], 'made-up' => 'z'],
        'views' => ['page' => '3'],
        'nobody' => ['page' => '4'],
    ]))->toBe(['ads' => ['page' => '2', 'search' => 'tea', 'filters' => ['place' => 'top']]])
        ->and(PluginAreaScreen::asks($blocks, 'words'))->toBe([])
        ->and(PluginAreaScreen::asks($blocks, ['ads' => 'words']))->toBe([]);
});
