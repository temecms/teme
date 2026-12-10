<?php

/**
 * Migration: adds rounds and stop to ai activity, for a run with tools.
 *
 * @package Teme
 * @since   1.24.0
 * @license MIT
 */

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
 * A run with tools is one row, as a plugin's request is: how many rounds it
 * took (0 means the row is not a run) and how it stopped when it did not
 * simply finish. Figures only. Only additions: every row already written has
 * no rounds and passes the checks.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement(<<<'SQL'
            ALTER TABLE ai_activity
                ADD COLUMN rounds smallint NOT NULL DEFAULT 0,
                ADD COLUMN stop varchar(16),
                ADD CONSTRAINT ai_activity_rounds_check CHECK (rounds >= 0),
                ADD CONSTRAINT ai_activity_stop_check CHECK (stop IS NULL OR (rounds > 0 AND stop IN ('finished', 'limit', 'budget')))
            SQL);
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE ai_activity DROP COLUMN stop, DROP COLUMN rounds');
    }
};
