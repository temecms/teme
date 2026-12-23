<?php

/**
 * Cell::link for area table columns that open an outside address.
 *
 * @package Teme
 * @since   next
 * @license MIT
 */

declare(strict_types=1);

use Teme\Contracts\Lists\Cell;

it('keeps link text and its address', function (): void {
    $cell = Cell::link('Open report', 'https://ads.example/r/1');

    expect($cell->kind)->toBe(Cell::LINK)
        ->and($cell->value)->toBe('Open report')
        ->and($cell->href)->toBe('https://ads.example/r/1')
        ->and($cell->tone)->toBeNull();
});

it('refuses a link with empty text', function (): void {
    expect(fn () => Cell::link('', 'https://ads.example/r/1'))->toThrow(InvalidArgumentException::class);
});

it('keeps a content type’s key as text that core names', function (): void {
    $cell = Cell::type('post');

    expect($cell->kind)->toBe(Cell::TEXT)
        ->and($cell->value)->toBe('post')
        ->and($cell->isType)->toBeTrue()
        ->and(Cell::text('post')->isType)->toBeFalse();
});
