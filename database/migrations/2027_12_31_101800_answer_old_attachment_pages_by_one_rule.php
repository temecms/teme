<?php

/**
 * Migration: old attachment pages are answered by one rule, not a redirect
 * for each picture.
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
 * An import wrote a redirect for each old attachment page, ten thousand of
 * them for as many pictures, though RedirectLookup::oldAttachmentPage()
 * answers every one from the import map (issue 1860). The rows an import
 * made and nobody changed go: each still leads where that rule sends it. One
 * a person switched off, pointed elsewhere, gave a note or another status
 * stays, and comes before the rule. Its switch is kept on the import's
 * source, null while the import's own choice stands.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('import_sources', function (Blueprint $table): void {
            $table->boolean('attachment_pages_on')->nullable();
        });

        DB::statement(<<<'SQL'
            DELETE FROM redirects r
            USING import_map a
            JOIN media m ON m.id = a.teme_id AND m.deleted_at IS NULL
            LEFT JOIN import_map p ON p.source_id = a.source_id AND p.object_type = 'post'
                AND p.object_id = (a.facts->>'parent') COLLATE "C" AND p.teme_id IS NOT NULL
            WHERE a.object_type = 'attachment' AND a.facts->>'page_path' IS NOT NULL
                AND r.source = (a.facts->>'page_path') COLLATE "C"
                AND r.origin = 'import' AND r.kind = 'exact' AND r.enabled AND r.status = 301 AND COALESCE(r.note, '') = ''
                AND ((r.target_kind = 'media' AND r.target = a.teme_id) OR (r.target_kind = 'content' AND r.target = p.teme_id))
            SQL);
    }

    /**
     * The rows aren't written again: the rule answers for them in the
     * releases before this one too.
     */
    public function down(): void
    {
        Schema::table('import_sources', function (Blueprint $table): void {
            $table->dropColumn('attachment_pages_on');
        });
    }
};
