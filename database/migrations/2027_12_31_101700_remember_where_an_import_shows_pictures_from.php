<?php

/**
 * Migration: remembers the other sites an import's posts show pictures from.
 *
 * @package Teme
 * @since   4.10.0
 * @license MIT
 */

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * A picture an old post showed from another site stays a picture, shown from
 * there (issue 1839). The hosts are kept on the source, so the admin's
 * security policy can let the editor show them too.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('import_sources', function (Blueprint $table): void {
            $table->jsonb('picture_hosts')->default(DB::raw("'[]'::jsonb"));
        });
    }

    public function down(): void
    {
        Schema::table('import_sources', function (Blueprint $table): void {
            $table->dropColumn('picture_hosts');
        });
    }
};
