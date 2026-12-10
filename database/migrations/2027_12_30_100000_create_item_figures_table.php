<?php

/**
 * Migration: creates the item figures cache and the figures source's state.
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

/*
 * A cache of what the figures provider reported (issue 609): one row per item
 * per day, and one per day with no item for the whole site. Disposable: the
 * scheduled sync fills it again, days older than 400 are pruned daily. Never
 * a meta table; the numbers are the provider's, not content.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('item_figures', function (Blueprint $table): void {
            $table->id();
            $table->ulid('item_id')->nullable();
            $table->date('day');
            $table->unsignedInteger('views')->default(0);
            $table->unsignedInteger('visitors')->nullable();
            $table->timestampTz('fetched_at');
            $table->foreign('item_id')->references('id')->on('contents')->cascadeOnDelete();
            $table->unique(['item_id', 'day']);
            $table->index('day');
        });

        // The site's own rows have no item, and NULLs never collide in a unique index.
        DB::statement('CREATE UNIQUE INDEX item_figures_site_day ON item_figures (day) WHERE item_id IS NULL');

        // How the last ask of each source went, for Home's "as of" line.
        Schema::create('figures_sources', function (Blueprint $table): void {
            $table->string('plugin', 64)->primary();
            $table->timestampTz('as_of')->nullable();
            $table->string('freshness', 16)->nullable();
            $table->timestampTz('last_ok_at')->nullable();
            $table->timestampTz('last_failed_at')->nullable();
            $table->date('backfilled_to')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('figures_sources');
        Schema::dropIfExists('item_figures');
    }
};
