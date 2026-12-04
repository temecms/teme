<?php

/**
 * Migration: the rule set each security plugin gives Teme to refuse visitors
 * with, one JSONB row a plugin, removed with the plugin's own row.
 *
 * @package Teme
 * @since   1.11.0
 * @license MIT
 */

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Creates the table, with the check that keeps its rules an object.
     */
    public function up(): void
    {
        Schema::create('plugin_gate_rules', function (Blueprint $table): void {
            $table->ulid('plugin_id')->primary();
            $table->foreign('plugin_id')->references('id')->on('plugins')->cascadeOnDelete();
            $table->jsonb('rules');
            $table->foreignId('published_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('published_at');
        });

        DB::statement("ALTER TABLE plugin_gate_rules ADD CONSTRAINT plugin_gate_rules_rules_check CHECK (jsonb_typeof(rules) = 'object')");
    }

    /**
     * Drops the table.
     */
    public function down(): void
    {
        Schema::dropIfExists('plugin_gate_rules');
    }
};
