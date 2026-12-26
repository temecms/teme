<?php

/**
 * Migration: lets a failed install's notice be closed.
 *
 * @package Teme
 * @since   4.9.0
 * @license MIT
 */

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * A failed install stands at the top of Plugins or Themes until someone
 * closes it (issue 1751). Those that failed over a week before this update
 * were readable on the Install requests tab, so they start out closed.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('extension_requests', function (Blueprint $table): void {
            $table->timestampTz('dismissed_at')->nullable();
        });
        DB::table('extension_requests')->where('status', 'failed')->where('requested_at', '<', now()->subWeek())->update(['dismissed_at' => now()]);
    }

    public function down(): void
    {
        Schema::table('extension_requests', function (Blueprint $table): void {
            $table->dropColumn('dismissed_at');
        });
    }
};
