<?php

/**
 * Migration: creates the table of a run's tool calls.
 *
 * @package Teme
 * @since   1.24.0
 * @license MIT
 */

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * One row per tool call a run made, figures only: which tool, in which round,
 * for which item (no foreign key, the item may be deleted), how it ended and
 * how many rows it found. Never the call's arguments or what it returned.
 * Written once, with the run's row, by RecordAiActivity; removed with it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_tool_calls', function (Blueprint $table): void {
            $table->id();
            $table->foreignUlid('activity_id')->constrained('ai_activity')->cascadeOnDelete();
            $table->smallInteger('position');
            $table->smallInteger('round');
            $table->string('tool', 48);
            $table->char('item_id', 26)->nullable();
            $table->string('outcome', 16);
            $table->string('refusal', 32)->nullable();
            $table->integer('count')->nullable();
            // A foreign key to the proposals table is added with that table.
            $table->char('proposal_id', 26)->nullable();
            $table->unique(['activity_id', 'position']);
        });

        DB::statement(<<<'SQL'
            ALTER TABLE ai_tool_calls
                ADD CONSTRAINT ai_tool_calls_outcome_check CHECK (outcome IN ('answered', 'refused', 'proposed')),
                ADD CONSTRAINT ai_tool_calls_refusal_check CHECK ((outcome = 'refused') = (refusal IS NOT NULL) AND (refusal IS NULL OR refusal IN ('not-allowed', 'not-found', 'limit', 'invalid'))),
                ADD CONSTRAINT ai_tool_calls_figures_check CHECK (position >= 1 AND round >= 1 AND (count IS NULL OR count >= 0))
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_tool_calls');
    }
};
