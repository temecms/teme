<?php

/**
 * Migration: adds the most rounds a run was held to to ai activity.
 *
 * @package Teme
 * @since   1.24.0
 * @license MIT
 */

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
 * A run with tools records the most rounds it was held to (the site's setting
 * or the run's own lower ask, as it stood when the run began), so the activity
 * screen shows that and not today's setting. Only an addition: a row with no
 * limit recorded is shown against the setting as before.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement(<<<'SQL'
            ALTER TABLE ai_activity
                ADD COLUMN max_rounds smallint,
                ADD CONSTRAINT ai_activity_max_rounds_check CHECK (max_rounds IS NULL OR (rounds > 0 AND max_rounds BETWEEN 1 AND 20))
            SQL);
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE ai_activity DROP COLUMN max_rounds');
    }
};
