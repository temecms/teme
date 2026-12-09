<?php

/**
 * Migration: adds the phase log to import runs.
 *
 * @package Teme
 * @since   1.20.1
 * @license MIT
 */

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
 * One entry per phase a run has been in: when it started and ended, and the
 * count it had reached, so the import page can draw a timeline and work out
 * the time left. It lives on the run's own row: a run has few phases, and a
 * separate table would only be read together with the run (issue 988).
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement("ALTER TABLE import_runs ADD COLUMN phase_log jsonb NOT NULL DEFAULT '[]'::jsonb");
        DB::statement("ALTER TABLE import_runs ADD CONSTRAINT import_runs_phase_log_check CHECK (jsonb_typeof(phase_log) = 'array')");
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE import_runs DROP CONSTRAINT IF EXISTS import_runs_phase_log_check');
        DB::statement('ALTER TABLE import_runs DROP COLUMN IF EXISTS phase_log');
    }
};
