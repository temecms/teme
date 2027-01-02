<?php

/**
 * Migration: the content lists' order by the date they show (issue 2119).
 *
 * @package Teme
 * @since   5.0.1
 * @license MIT
 */

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
 * All and Mine mix published, scheduled and unpublished items, and order them
 * by the date each shows: the expression is App\Domain\Contents\ContentDate's,
 * written out here, since a migration never changes. Built concurrently so a
 * large contents table stays writable, which cannot run inside a transaction,
 * so this migration holds nothing else (.ai/rules/migrations.md). The indexes
 * by updated_at stay, for the other tabs and for a release gone back to.
 */
return new class extends Migration
{
    public $withinTransaction = false;

    private const string SHOWN = "(CASE status WHEN 'published' THEN COALESCE(published_at, updated_at) WHEN 'scheduled' THEN COALESCE(scheduled_for, updated_at) ELSE updated_at END)";

    public function up(): void
    {
        DB::statement('CREATE INDEX CONCURRENTLY IF NOT EXISTS contents_list_shown ON contents (type, '.self::SHOWN.', id) WHERE deleted_at IS NULL');
        DB::statement('CREATE INDEX CONCURRENTLY IF NOT EXISTS contents_list_author_shown ON contents (type, author_id, '.self::SHOWN.', id) WHERE deleted_at IS NULL');
    }

    public function down(): void
    {
        DB::statement('DROP INDEX CONCURRENTLY IF EXISTS contents_list_author_shown');
        DB::statement('DROP INDEX CONCURRENTLY IF EXISTS contents_list_shown');
    }
};
