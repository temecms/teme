<?php

/**
 * Why each job began (issue 2009): asked for, on a plugin's schedule, or by a
 * plugin itself, so a list of what people started holds nothing else. Jobs
 * kept from before that a schedule of a plugin here runs are marked as its.
 *
 * @package Teme
 * @since   5.0.0
 * @license MIT
 */

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tracked_jobs', function (Blueprint $table): void {
            $table->string('cause', 16)->default('asked');
        });

        DB::statement("ALTER TABLE tracked_jobs ADD CONSTRAINT tracked_jobs_cause_check CHECK (cause IN ('asked', 'schedule', 'plugin'))");

        // A plugin's row keeps when each of its schedules last ran, by the job's key.
        DB::statement(<<<'SQL'
            UPDATE tracked_jobs AS j SET cause = 'schedule'
            FROM plugins AS p
            WHERE j.run_type = 'plugin-job' AND j.owner = p.code AND jsonb_exists(p.schedule_runs, j.run_id)
            SQL);

        // Everyone's jobs: a scheduled one only when it failed.
        DB::statement("CREATE INDEX tracked_jobs_shown_index ON tracked_jobs (created_at DESC, id DESC) WHERE cause <> 'schedule' OR state = 'failed'");
        // What a person started, on Tools › Jobs and in the header.
        DB::statement("CREATE INDEX tracked_jobs_asked_index ON tracked_jobs (started_by, created_at DESC, id DESC) WHERE cause = 'asked' AND started_by IS NOT NULL");
        // A schedule's last runs, and which of them to keep.
        DB::statement("CREATE INDEX tracked_jobs_schedule_index ON tracked_jobs (owner, run_id, created_at DESC, id DESC) WHERE cause = 'schedule'");
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS tracked_jobs_schedule_index');
        DB::statement('DROP INDEX IF EXISTS tracked_jobs_asked_index');
        DB::statement('DROP INDEX IF EXISTS tracked_jobs_shown_index');
        DB::statement('ALTER TABLE tracked_jobs DROP CONSTRAINT IF EXISTS tracked_jobs_cause_check');

        Schema::table('tracked_jobs', function (Blueprint $table): void {
            $table->dropColumn('cause');
        });
    }
};
