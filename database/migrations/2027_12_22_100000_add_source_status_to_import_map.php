<?php

/**
 * Migration: keeps a post's own WordPress status on its import map row.
 *
 * @package Teme
 * @since   1.19.2
 * @license MIT
 */

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * A post in a status Teme has no word for (an editorial plugin's "pitch")
 * comes across as a draft (issue 967). The status's name stays on the map
 * row, in a column of its own, so a workflow plugin built later can read it
 * and bring the status back. Null for every other object.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('import_map', function (Blueprint $table): void {
            $table->string('source_status', 100)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('import_map', function (Blueprint $table): void {
            $table->dropColumn('source_status');
        });
    }
};
