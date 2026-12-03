<?php

/**
 * The outside websites a plugin's markup may load from, and what a person
 * decided about each (issue 872): a site owner allows one, a plugin only
 * suggests it. Each plugin that inserts markup when this runs keeps, for a
 * while, the websites its markup already loads from, so no site breaks on
 * the update.
 *
 * @package Teme
 * @since   next
 * @license MIT
 */

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('plugin_websites', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->string('plugin_code', 64);
            $table->string('kind', 16);
            $table->string('host', 253);
            $table->string('state', 16);
            $table->string('source', 16);
            $table->string('place', 120)->nullable();
            $table->string('note', 200)->nullable();
            $table->unsignedBigInteger('requested_by')->nullable();
            $table->timestampTz('requested_at');
            $table->unsignedBigInteger('decided_by')->nullable();
            $table->timestampTz('decided_at')->nullable();

            $table->unique(['plugin_code', 'kind', 'host']);
            $table->index(['state', 'plugin_code']);
        });

        DB::statement("ALTER TABLE plugin_websites ADD CONSTRAINT plugin_websites_state_check CHECK (state IN ('waiting', 'allowed', 'refused'))");
        DB::statement("ALTER TABLE plugin_websites ADD CONSTRAINT plugin_websites_kind_check CHECK (kind IN ('script', 'frame', 'img', 'connect'))");
        DB::statement("ALTER TABLE plugin_websites ADD CONSTRAINT plugin_websites_source_check CHECK (source IN ('person', 'plugin', 'page', 'kept'))");

        // Until when, and for which version, a plugin keeps the websites its markup already loads from.
        Schema::table('plugins', function (Blueprint $table): void {
            $table->timestampTz('websites_kept_until')->nullable();
            $table->string('websites_kept_version', 64)->nullable();
        });

        DB::statement(<<<'SQL'
            UPDATE plugins
               SET websites_kept_until = now() + interval '30 days',
                   websites_kept_version = version
             WHERE state = 'enabled'
               AND jsonb_exists_any(consent->'capabilities', array['content.insert', 'pages.insert'])
            SQL);
    }

    public function down(): void
    {
        Schema::table('plugins', function (Blueprint $table): void {
            $table->dropColumn(['websites_kept_until', 'websites_kept_version']);
        });

        Schema::dropIfExists('plugin_websites');
    }
};
