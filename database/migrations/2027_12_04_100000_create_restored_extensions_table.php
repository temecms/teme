<?php

/**
 * Migration: creates the restored extensions table.
 *
 * @package Teme
 * @since   1.12.0
 * @license MIT
 */

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * The plugins and themes a restored backup listed (issue 643), asked for one
 * at a time because only one extension request may be open. Written only by
 * the extension Operations; the installer's own pass asks for the next.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('restored_extensions', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->text('run_id');
            $table->text('package');
            $table->text('kind');
            $table->text('action');
            $table->text('constraint');
            $table->text('source_kind')->nullable();
            $table->foreignUlid('source_id')->nullable()->constrained('extension_sources')->nullOnDelete();
            $table->foreignUlid('upload_id')->nullable()->constrained('extension_uploads')->nullOnDelete();
            $table->text('state');
            $table->text('error')->nullable();
            $table->foreignUlid('request_id')->nullable()->constrained('extension_requests')->nullOnDelete();
            $table->timestampsTz();
            $table->unique(['run_id', 'package']);
        });
        DB::statement("ALTER TABLE restored_extensions ADD CONSTRAINT restored_extensions_state CHECK (state IN ('pending', 'asked', 'failed'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('restored_extensions');
    }
};
