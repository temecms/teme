<?php

/**
 * What a run that edits every match changed on each item, as it was before,
 * so the whole edit can be undone (issue 2046). Null for an item a run moved
 * to the trash, which goes back as it is.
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
        Schema::table('bulk_run_items', function (Blueprint $table): void {
            $table->jsonb('was')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('bulk_run_items', function (Blueprint $table): void {
            $table->dropColumn('was');
        });
    }
};
