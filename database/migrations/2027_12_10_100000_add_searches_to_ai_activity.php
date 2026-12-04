<?php

/**
 * Migration: adds searches to ai activity.
 *
 * @package Teme
 * @since   1.11.0
 * @license MIT
 */

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
 * Web search through the site's AI (issue 862): how many web searches a
 * request ran, and never what was searched for; and search-off, the failure
 * of a service that has its web search switched off. Only additions: every
 * row already written passes the wider checks.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE ai_activity ADD COLUMN searches smallint NOT NULL DEFAULT 0 CONSTRAINT ai_activity_searches_check CHECK (searches >= 0)');

        DB::statement(<<<'SQL'
            ALTER TABLE ai_activity
                DROP CONSTRAINT ai_activity_error_type_check,
                ADD CONSTRAINT ai_activity_error_type_check CHECK (
                    (outcome = 'failed' AND error_type IN ('unavailable', 'rate-limited', 'invalid-output', 'timeout', 'search-off'))
                    OR (outcome = 'refused' AND error_type = 'refused')
                    OR (outcome NOT IN ('failed', 'refused') AND error_type IS NULL)
                )
            SQL);
    }

    public function down(): void
    {
        DB::statement(<<<'SQL'
            ALTER TABLE ai_activity
                DROP CONSTRAINT ai_activity_error_type_check,
                ADD CONSTRAINT ai_activity_error_type_check CHECK (
                    (outcome = 'failed' AND error_type IN ('unavailable', 'rate-limited', 'invalid-output', 'timeout'))
                    OR (outcome = 'refused' AND error_type = 'refused')
                    OR (outcome NOT IN ('failed', 'refused') AND error_type IS NULL)
                )
            SQL);

        DB::statement('ALTER TABLE ai_activity DROP COLUMN searches');
    }
};
