<?php

/**
 * Migration: creates media regenerations table.
 *
 * @package Teme
 * @since   1.20.1
 * @license MIT
 */

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Every run of Regenerate copies (issue 1012): one row a run, never one an
 * image, with the format it was started under, how far it got and the
 * tracked job that shows it on Tools › Jobs. Only the regeneration
 * Operations write it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('media_regenerations', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->unsignedBigInteger('requested_by')->nullable();
            $table->string('format', 16);
            $table->string('state', 16);
            $table->integer('done')->default(0);
            $table->integer('total');
            $table->char('cursor', 26)->nullable();
            $table->ulid('tracked_job_id')->nullable();
            $table->timestampTz('started_at');
            $table->timestampTz('ended_at')->nullable();
            $table->index('state');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('media_regenerations');
    }
};
