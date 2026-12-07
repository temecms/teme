<?php

/**
 * Migration: indexes the admin comment search on author_email.
 *
 * @package Teme
 * @since   1.19.1
 * @license MIT
 */

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
 * The Comments screen's search matches with ILIKE (issue 941); a trigram
 * index lets a rare word be found without reading every comment, as content
 * search does. The query reads the same expression, so the index matches.
 */
return new class extends Migration
{
    // CONCURRENTLY can't run inside the transaction Laravel wraps a migration in, and comments keep arriving.
    public $withinTransaction = false;

    public function up(): void
    {
        DB::statement('CREATE INDEX CONCURRENTLY IF NOT EXISTS comments_author_email_trgm ON comments USING gin (author_email gin_trgm_ops)');
    }

    public function down(): void
    {
        DB::statement('DROP INDEX CONCURRENTLY IF EXISTS comments_author_email_trgm');
    }
};
