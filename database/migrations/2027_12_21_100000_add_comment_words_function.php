<?php

/**
 * Migration: adds the function that reads a comment's words.
 *
 * @package Teme
 * @since   1.19.1
 * @license MIT
 */

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
 * The words readers see in a comment, as the admin search reads them (issue
 * 941): the text of its text nodes in document order, never a key or an
 * attribute. IMMUTABLE so an index can use it; every search reads through the
 * same function, so the index always matches.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement(<<<'SQL'
            CREATE OR REPLACE FUNCTION comment_words(body jsonb) RETURNS text
            LANGUAGE sql IMMUTABLE PARALLEL SAFE
            AS $$
                SELECT string_agg(t.value #>> '{}', '' ORDER BY t.n)
                FROM jsonb_path_query(body, 'strict $.**.text', '{}', true) WITH ORDINALITY AS t(value, n)
            $$
            SQL);
    }

    public function down(): void
    {
        DB::statement('DROP FUNCTION IF EXISTS comment_words(jsonb)');
    }
};
