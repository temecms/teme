<?php

/**
 * Migration: adds the worker-safety declaration to plugins.
 *
 * @package Teme
 * @since   1.18.0
 * @license MIT
 */

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Whether a plugin declared itself safe for long-running workers when it was
 * last enabled, and the version of the code scan that passed it then; null
 * when it didn't declare (issue 946).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('plugins', function (Blueprint $table): void {
            $table->boolean('worker_safe')->default(false);
            $table->unsignedSmallInteger('worker_scan')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('plugins', function (Blueprint $table): void {
            $table->dropColumn(['worker_safe', 'worker_scan']);
        });
    }
};
