<?php

/**
 * Migration: creates the imported block conversions table.
 *
 * @package Teme
 * @since   1.21.0
 * @license MIT
 */

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Every run of Convert all for imported plugin blocks (issue 970): one row a
 * run, never one an article, saying which plugin takes over which block or
 * shortcode, who started it, how far it got and the tracked job that shows it
 * on Tools › Jobs. Only the conversion Operations write it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('imported_block_conversions', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->string('plugin', 40);
            $table->string('kind', 16);
            $table->string('name', 200);
            $table->unsignedBigInteger('requested_by')->nullable();
            $table->string('state', 16);
            $table->integer('done')->default(0);
            $table->integer('total');
            $table->integer('failed')->default(0);
            $table->char('after', 26)->nullable();
            $table->ulid('tracked_job_id')->nullable();
            $table->timestampTz('started_at');
            $table->timestampTz('ended_at')->nullable();
            $table->index(['plugin', 'kind', 'name']);
            $table->index('state');
        });

        DB::statement(<<<'SQL'
            ALTER TABLE imported_block_conversions
                ADD CONSTRAINT imported_block_conversions_kind_check CHECK (kind IN ('block', 'shortcode')),
                ADD CONSTRAINT imported_block_conversions_state_check CHECK (state IN ('running', 'stopped', 'finished')),
                ADD CONSTRAINT imported_block_conversions_counts_check CHECK (done >= 0 AND total >= 0 AND failed >= 0)
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('imported_block_conversions');
    }
};
