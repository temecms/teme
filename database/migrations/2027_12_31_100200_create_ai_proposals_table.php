<?php

/**
 * Migration: creates the AI proposals table and links tool calls to it.
 *
 * @package Teme
 * @since   1.24.0
 * @license MIT
 */

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * What a run with tools proposed for a person to approve: a change to an
 * item or a new draft. The text of a proposal (`changes`) is kept only while
 * it waits; when it settles, or lapses after seven days, it is set to null
 * and only the figures in `summary` stay. Written by RecordAiActivity with
 * its run, settled by UseAiProposal, DiscardAiProposal and ExpireAiProposals.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_proposals', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('activity_id')->constrained('ai_activity')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('plugin', 64);
            $table->string('kind', 8);
            $table->string('content_type', 64);
            $table->foreignUlid('content_id')->nullable()->constrained('contents')->cascadeOnDelete();
            $table->foreignUlid('base_revision_id')->nullable()->constrained('content_revisions')->nullOnDelete();
            $table->jsonb('changes')->nullable();
            $table->jsonb('summary');
            $table->string('state', 16)->default('waiting');
            $table->foreignUlid('revision_id')->nullable()->constrained('content_revisions')->nullOnDelete();
            $table->timestampTz('created_at');
            $table->timestampTz('settled_at')->nullable();
            $table->timestampTz('expires_at');

            $table->index(['user_id', 'plugin', 'state', 'created_at'], 'ai_proposals_person_index');
            $table->index(['state', 'expires_at'], 'ai_proposals_expiry_index');
        });

        DB::statement(<<<'SQL'
            ALTER TABLE ai_proposals
                ADD CONSTRAINT ai_proposals_kind_check CHECK (kind IN ('draft', 'change')),
                ADD CONSTRAINT ai_proposals_state_check CHECK (state IN ('waiting', 'used', 'discarded', 'stale', 'denied', 'expired')),
                ADD CONSTRAINT ai_proposals_text_check CHECK ((state = 'waiting') = (changes IS NOT NULL)),
                ADD CONSTRAINT ai_proposals_settled_check CHECK ((state = 'waiting') = (settled_at IS NULL)),
                ADD CONSTRAINT ai_proposals_change_item_check CHECK (kind = 'draft' OR content_id IS NOT NULL OR state <> 'waiting')
            SQL);

        Schema::table('ai_tool_calls', function (Blueprint $table): void {
            $table->foreign('proposal_id')->references('id')->on('ai_proposals')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('ai_tool_calls', function (Blueprint $table): void {
            $table->dropForeign(['proposal_id']);
        });

        Schema::dropIfExists('ai_proposals');
    }
};
