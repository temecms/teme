<?php

/**
 * The order of plugins' parts that share a place of the admin (issue 1362),
 * one row per place, for everyone. No row leaves them as the plugins come.
 *
 * @package Teme
 * @since   2.14.0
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
        Schema::create('plugin_part_orders', function (Blueprint $table): void {
            $table->string('place', 40)->primary();
            $table->jsonb('parts');
            $table->unsignedBigInteger('ordered_by')->nullable();
            $table->timestamp('ordered_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('plugin_part_orders');
    }
};
