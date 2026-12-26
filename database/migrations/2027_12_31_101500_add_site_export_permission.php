<?php

/**
 * Migration: adds the permission to take a copy of the site.
 *
 * @package Teme
 * @since   4.7.0
 * @license MIT
 */

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/*
 * site.export (issue 1372), which lets a person take a copy of the whole
 * site, drafts and people's details included, reaches existing sites here,
 * never by re-running RoleSeeder, which resets every role it names. It only
 * adds, to administrators where that role exists, and a second run changes
 * nothing.
 */
return new class extends Migration
{
    /** The permission this migration adds, with the roles RoleSeeder gives it. */
    private const array GRANTS = [
        'site.export' => ['administrator'],
    ];

    public function up(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (self::GRANTS as $permission => $roles) {
            Permission::findOrCreate($permission);

            foreach ($roles as $role) {
                Role::query()->where('name', $role)->first()?->givePermissionTo($permission);
            }
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        // Nothing, as in the earlier permission migrations: RoleSeeder makes
        // the same rows on a fresh install, so this can't tell which it made.
    }
};
