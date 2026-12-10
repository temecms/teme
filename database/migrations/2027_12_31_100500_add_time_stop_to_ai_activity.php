<?php

/**
 * Migration: lets a run that ran out of time stop as `time`, its own reason apart from the
 * round limit.
 *
 * @package Teme
 * @since   1.24.0
 * @license MIT
 */

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement(<<<'SQL'
            ALTER TABLE ai_activity
                DROP CONSTRAINT ai_activity_stop_check,
                ADD CONSTRAINT ai_activity_stop_check CHECK (stop IS NULL OR (rounds > 0 AND stop IN ('finished', 'limit', 'time', 'budget')))
            SQL);
    }

    public function down(): void
    {
        DB::statement("UPDATE ai_activity SET stop = 'limit' WHERE stop = 'time'");
        DB::statement(<<<'SQL'
            ALTER TABLE ai_activity
                DROP CONSTRAINT ai_activity_stop_check,
                ADD CONSTRAINT ai_activity_stop_check CHECK (stop IS NULL OR (rounds > 0 AND stop IN ('finished', 'limit', 'budget')))
            SQL);
    }
};
