<?php

/**
 * Migration: adds an editorial stage to contents.
 *
 * @package Teme
 * @since   1.20.0
 * @license MIT
 */

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
 * A stage is a kind of draft a plugin names, stored as "code:key" (issue 972).
 * Only a draft has one: the CHECK keeps a published, scheduled or in-review
 * item from carrying a stage, so the list never shows a stage on a live item.
 * The column is nullable with no default, so no existing row is rewritten, and
 * the index holds only the staged rows, which are few.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE contents ADD COLUMN stage varchar(64) NULL');
        DB::statement("ALTER TABLE contents ADD CONSTRAINT contents_stage_draft_check CHECK (stage IS NULL OR status = 'draft')");
        DB::statement('CREATE INDEX contents_type_stage_index ON contents (type, stage) WHERE stage IS NOT NULL');
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS contents_type_stage_index');
        DB::statement('ALTER TABLE contents DROP CONSTRAINT IF EXISTS contents_stage_draft_check');
        DB::statement('ALTER TABLE contents DROP COLUMN IF EXISTS stage');
    }
};
