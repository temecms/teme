<?php

/**
 * Migration: indexes the old attachment pages in the import map.
 *
 * @package Teme
 * @since   1.12.0
 * @license MIT
 */

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
 * An old attachment page's path to its media item, as the public fallback
 * asks for it when no other address answers (issue 650): only the rows of
 * attachments that have a page.
 */
return new class extends Migration
{
    // CONCURRENTLY can't run inside the transaction Laravel wraps a migration in, and an existing table keeps taking writes.
    public $withinTransaction = false;

    public function up(): void
    {
        DB::statement("CREATE INDEX CONCURRENTLY IF NOT EXISTS import_map_attachment_page_index ON import_map ((facts->>'page_path') COLLATE \"C\") WHERE object_type = 'attachment' AND facts->>'page_path' IS NOT NULL");
    }

    public function down(): void
    {
        DB::statement('DROP INDEX CONCURRENTLY IF EXISTS import_map_attachment_page_index');
    }
};
