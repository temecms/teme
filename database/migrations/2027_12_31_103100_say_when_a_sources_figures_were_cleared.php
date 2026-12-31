<?php

/**
 * When a source's cached figures were last cleared (issue 1902), so an
 * answer it gave before then is never kept after.
 *
 * @package Teme
 * @since   5.0.0
 * @license MIT
 */

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('figures_sources', function (Blueprint $table): void {
            $table->timestampTz('cleared_at', 6)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('figures_sources', function (Blueprint $table): void {
            $table->dropColumn('cleared_at');
        });
    }
};
