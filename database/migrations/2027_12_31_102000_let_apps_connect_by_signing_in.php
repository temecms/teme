<?php

/**
 * Migration: an app may connect by signing in, as well as with a token.
 *
 * @package Teme
 * @since   5.0.0
 * @license MIT
 */

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * An app that signs in has no token of its own to keep (issue 1880).
 * Laravel Passport's tables hold the apps that registered, their one-time
 * codes and their tokens; what a connected app may do is a row of api_keys
 * like a token's, which names the app and has no secret of its own. The key
 * pair that signs the tokens is the database's, so every container of the
 * site has the same one.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('oauth_clients', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->nullableMorphs('owner');
            $table->string('name');
            $table->string('secret')->nullable();
            $table->string('provider')->nullable();
            $table->text('redirect_uris');
            $table->text('grant_types');
            $table->boolean('revoked');
            $table->timestamps();
        });

        Schema::create('oauth_auth_codes', function (Blueprint $table): void {
            $table->char('id', 80)->primary();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('client_id')->constrained('oauth_clients')->cascadeOnDelete();
            $table->text('scopes')->nullable();
            $table->boolean('revoked');
            $table->dateTime('expires_at')->nullable();
        });

        Schema::create('oauth_access_tokens', function (Blueprint $table): void {
            $table->char('id', 80)->primary();
            $table->foreignId('user_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignUuid('client_id')->constrained('oauth_clients')->cascadeOnDelete();
            $table->string('name')->nullable();
            $table->text('scopes')->nullable();
            $table->boolean('revoked');
            $table->timestamps();
            $table->dateTime('expires_at')->nullable();

            $table->index(['client_id', 'user_id']);
        });

        Schema::create('oauth_refresh_tokens', function (Blueprint $table): void {
            $table->char('id', 80)->primary();
            $table->char('access_token_id', 80)->index();
            $table->boolean('revoked');
            $table->dateTime('expires_at')->nullable();
        });

        Schema::create('app_signing_keys', function (Blueprint $table): void {
            $table->smallInteger('id')->primary();
            $table->text('public_key');
            $table->text('private_key');
            $table->timestampTz('created_at');
        });

        DB::statement('ALTER TABLE api_keys ALTER COLUMN token_hash DROP NOT NULL, ALTER COLUMN token_start DROP NOT NULL');

        Schema::table('api_keys', function (Blueprint $table): void {
            // The app that signed in; null for a token, which has a hash instead.
            $table->foreignUuid('app_id')->nullable()->constrained('oauth_clients')->nullOnDelete();
        });

        DB::statement('CREATE UNIQUE INDEX api_keys_live_app_unique ON api_keys (app_id, user_id) WHERE app_id IS NOT NULL AND revoked_at IS NULL');
    }

    public function down(): void
    {
        DB::table('api_keys')->whereNull('token_hash')->delete();
        DB::statement('DROP INDEX api_keys_live_app_unique');
        Schema::table('api_keys', fn (Blueprint $table) => $table->dropConstrainedForeignId('app_id'));
        DB::statement('ALTER TABLE api_keys ALTER COLUMN token_hash SET NOT NULL, ALTER COLUMN token_start SET NOT NULL');

        foreach (['app_signing_keys', 'oauth_refresh_tokens', 'oauth_access_tokens', 'oauth_auth_codes', 'oauth_clients'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
