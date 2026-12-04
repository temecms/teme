<?php

/**
 * The websites a site-code entry loads from, by kind (issue 872): each
 * joins only the page policy's directives of the kinds named for it, not
 * all eight. An entry's hosts declared before join every kind they joined
 * then, so no entry breaks on the update; `origins` is left as it was, for
 * the release before this one.
 *
 * @package Teme
 * @since   1.11.0
 * @license MIT
 */

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // A constant default: PostgreSQL 18 adds the column without rewriting the table.
        DB::statement("ALTER TABLE site_code_entries ADD COLUMN websites jsonb NOT NULL DEFAULT '{}'::jsonb");
        DB::statement("ALTER TABLE site_code_entries ADD CONSTRAINT site_code_entries_websites_object CHECK (jsonb_typeof(websites) = 'object')");

        DB::statement(<<<'SQL'
            UPDATE site_code_entries
               SET websites = (
                   SELECT jsonb_object_agg(kind, origins)
                     FROM unnest(array['script', 'style', 'font', 'img', 'media', 'connect', 'frame', 'form']) AS kind
               )
             WHERE jsonb_array_length(origins) > 0
            SQL);
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE site_code_entries DROP CONSTRAINT IF EXISTS site_code_entries_websites_object');
        DB::statement('ALTER TABLE site_code_entries DROP COLUMN IF EXISTS websites');
    }
};
