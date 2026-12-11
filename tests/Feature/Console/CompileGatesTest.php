<?php

/**
 * Tests for teme:gates:compile before and after the migrations ran.
 *
 * @package Teme
 * @since   next
 * @license MIT
 */

declare(strict_types=1);

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Fixtures\Backups\ScratchSite;
use Tests\Fixtures\Deployment\DeployRun;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    // A database of the test's own, outside the test's transaction, so a failed query doesn't abort the rest.
    $this->site = ScratchSite::open();
    DB::statement('drop table plugins cascade');
});

afterEach(function (): void {
    $this->site->close();
});

it('says nothing while the plugins tables wait for a migration', function (): void {
    app('migrator')->path(DeployRun::migrations('probe'));

    $this->artisan('teme:gates:compile')
        ->doesntExpectOutput()
        ->assertSuccessful();
});

it('still warns when the plugins table is missing on a migrated database', function (): void {
    $this->artisan('teme:gates:compile')
        ->expectsOutputToContain('weren’t compiled')
        ->assertSuccessful();
});
