<?php

/**
 * Migration: records when a used AI proposal was taken back with Undo.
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
 * The proposal stays used, as what happened, but a second Undo has nothing
 * left to take back.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ai_proposals', function (Blueprint $table): void {
            $table->timestampTz('undone_at')->nullable();
        });

        DB::statement(<<<'SQL'
            ALTER TABLE ai_proposals
                ADD CONSTRAINT ai_proposals_undone_check CHECK (undone_at IS NULL OR (state = 'used' AND kind = 'change'))
            SQL);
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE ai_proposals DROP CONSTRAINT ai_proposals_undone_check');

        Schema::table('ai_proposals', function (Blueprint $table): void {
            $table->dropColumn('undone_at');
        });
    }
};
