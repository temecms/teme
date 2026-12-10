<?php

/**
 * Migration: creates the connected accounts and app keys tables.
 *
 * @package Teme
 * @since   1.23.0
 * @license MIT
 */

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/*
 * Accounts on other services that plugins post to or send through (issue 455).
 * One row an account: its access and renewal keys encrypted, its state, who
 * connected it and when, and a jsonb object for what a provider needs beyond
 * that. The site owner's own app for a provider (client id and secret) is one
 * row of account_app_keys, with the secret encrypted. Neither is a key-value
 * table: each column is typed and named. settings.accounts.manage reaches
 * existing sites here, granted to administrators where that role exists.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('connected_accounts', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->string('provider', 32);
            $table->text('label');
            $table->text('handle');
            $table->string('server', 253)->nullable();
            $table->text('token')->nullable();
            $table->text('refresh_token')->nullable();
            $table->timestampTz('expires_at')->nullable();
            $table->string('state', 16)->default('connected');
            $table->foreignId('connected_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('connected_at');
            $table->timestampTz('last_used_at')->nullable();
            $table->jsonb('meta')->default('{}');
            $table->timestampsTz();

            $table->index(['provider', 'state']);
            $table->index('expires_at');
        });

        DB::statement("ALTER TABLE connected_accounts ADD CONSTRAINT connected_accounts_state_known CHECK (state IN ('connected', 'reconnect', 'revoked'))");
        DB::statement("ALTER TABLE connected_accounts ADD CONSTRAINT connected_accounts_meta_object CHECK (jsonb_typeof(meta) = 'object')");
        // One account of a provider on a server is one row, however many times it is connected.
        DB::statement("CREATE UNIQUE INDEX connected_accounts_identity_unique ON connected_accounts (provider, coalesce(server, ''), handle)");

        Schema::create('account_app_keys', function (Blueprint $table): void {
            $table->string('provider', 32)->primary();
            $table->text('client_id');
            $table->text('client_secret');
            $table->foreignId('changed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();
        });

        // A service that registers apps on request (Mastodon): one app per
        // server, made by Teme the first time an account connects there.
        Schema::create('account_app_registrations', function (Blueprint $table): void {
            $table->id();
            $table->string('provider', 32);
            $table->string('server', 253);
            $table->text('client_id');
            $table->text('client_secret');
            $table->timestampTz('registered_at');
            $table->unique(['provider', 'server']);
        });

        app(PermissionRegistrar::class)->forgetCachedPermissions();
        Permission::findOrCreate('settings.accounts.manage');
        Role::query()->where('name', 'administrator')->first()?->givePermissionTo('settings.accounts.manage');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        // The permission stays, as in the earlier permission migrations:
        // RoleSeeder makes the same row on a fresh install.
        Schema::dropIfExists('account_app_registrations');
        Schema::dropIfExists('account_app_keys');
        Schema::dropIfExists('connected_accounts');
    }
};
