<?php

/**
 * The tab's title on the pages the server draws whole: the admin's first
 * paint, the standalone error pages and core's own error view, each naming
 * the site (issue 167).
 *
 * @package Teme
 * @license MIT
 */

declare(strict_types=1);

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Route::middleware('web')->get('/admin/_titles-error/{code}', fn (int $code) => abort($code));

    cmSettings(['site_title' => 'The Garden City Ledger'], 'general');
});

it('names the site in the admin\'s first paint', function (): void {
    $this->get('/admin/login')
        ->assertOk()
        ->assertSee('<title>The Garden City Ledger</title>', false)
        ->assertDontSee('<title>Teme</title>', false);
});

it('names Teme in the first paint only while the site has no title', function (): void {
    cmSettings(['site_title' => ''], 'general');

    $this->get('/admin/login')
        ->assertOk()
        ->assertSee('<title>Teme</title>', false);
});

it('ends a standalone error page\'s title with the site\'s name', function (): void {
    $this->get('/admin/_titles-error/404')
        ->assertNotFound()
        ->assertSee('<title>We can’t find that page - The Garden City Ledger</title>', false);
});

it('keeps a standalone error page\'s own title when the site has no name', function (): void {
    cmSettings(['site_title' => ''], 'general');

    $this->get('/admin/_titles-error/404')
        ->assertNotFound()
        ->assertSee('<title>We can’t find that page</title>', false);
});
