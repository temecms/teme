<?php

/**
 * Migration: adds the permission to set up how the site sends email.
 *
 * @package Teme
 * @since   5.0.0
 * @license MIT
 */

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/*
 * settings.email.manage (issue 646) is one of its own, since whoever sets
 * the mail server sees every password reset pass. It reaches existing sites
 * here, never by re-running RoleSeeder, which resets every role it names. It
 * only adds, to administrators where that role exists, and a second run
 * changes nothing.
 */
return new class extends Migration
{
    public function up(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        Permission::findOrCreate('settings.email.manage');
        Role::query()->where('name', 'administrator')->first()?->givePermissionTo('settings.email.manage');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        // Nothing, as in the earlier permission migrations: RoleSeeder makes
        // the same rows on a fresh install, so this can't tell which it made.
    }
};
