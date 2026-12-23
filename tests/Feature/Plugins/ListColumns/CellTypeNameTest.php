<?php

/**
 * A plugin's cell that holds a content type's key shows the type's name.
 *
 * @package Teme
 * @since   next
 * @license MIT
 */

declare(strict_types=1);

use App\Domain\Plugins\Columns\CellText;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Teme\Contracts\Lists\Cell;

uses(RefreshDatabase::class);

it('shows a type’s name for its key, a key no type has as it is, and leaves plain text alone (issue 506)', function (): void {
    expect(CellText::of(Cell::type('post')))->toBe('Post')
        ->and(CellText::of(Cell::type('page')))->toBe('Page')
        ->and(CellText::of(Cell::type('gone')))->toBe('gone')
        ->and(CellText::of(Cell::text('post')))->toBe('post');
});
