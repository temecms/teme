<?php

/**
 * The newer versions the installer found for the plugins and themes installed
 * from the admin (issue 1373), when it last looked, and which finished updates
 * still have their agreement or database changes to carry out.
 *
 * @package Teme
 * @since   3.0.0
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
        Schema::create('extension_updates', function (Blueprint $table): void {
            $table->text('package')->primary();
            $table->text('kind');
            $table->text('installed');
            $table->text('latest');
            $table->timestampTz('released_at')->nullable();
            $table->text('notes')->nullable();
            $table->text('blocked')->nullable();
            $table->text('core');
            $table->timestampTz('found_at');
        });

        Schema::create('extension_update_checks', function (Blueprint $table): void {
            $table->smallInteger('id')->primary();
            $table->timestampTz('asked_at')->nullable();
            $table->timestampTz('checked_at')->nullable();
            $table->text('error')->nullable();
        });

        // Who asked for a run of updates; a restore's are the operator's.
        Schema::table('restored_extensions', function (Blueprint $table): void {
            $table->unsignedBigInteger('requested_by')->nullable();
        });

        Schema::table('extension_requests', function (Blueprint $table): void {
            $table->timestampTz('settled_at')->nullable();
        });

        // Turned off with every other, to find a fault, so one button can turn on again what was on.
        DB::statement('ALTER TABLE plugins DROP CONSTRAINT plugins_reason');
        DB::statement("ALTER TABLE plugins ADD CONSTRAINT plugins_reason CHECK ((state = 'enabled' AND disabled_reason IS NULL) OR (state = 'disabled' AND disabled_reason IN ('by_user', 'quarantined', 'with_all')))");

        // What ended before this version had nothing left to carry out.
        DB::statement('UPDATE extension_requests SET settled_at = finished_at WHERE finished_at IS NOT NULL');
    }

    public function down(): void
    {
        DB::statement("UPDATE plugins SET disabled_reason = 'by_user' WHERE disabled_reason = 'with_all'");
        DB::statement('ALTER TABLE plugins DROP CONSTRAINT plugins_reason');
        DB::statement("ALTER TABLE plugins ADD CONSTRAINT plugins_reason CHECK ((state = 'enabled' AND disabled_reason IS NULL) OR (state = 'disabled' AND disabled_reason IN ('by_user', 'quarantined')))");
        Schema::table('extension_requests', function (Blueprint $table): void {
            $table->dropColumn('settled_at');
        });
        Schema::table('restored_extensions', function (Blueprint $table): void {
            $table->dropColumn('requested_by');
        });
        Schema::dropIfExists('extension_update_checks');
        Schema::dropIfExists('extension_updates');
    }
};
