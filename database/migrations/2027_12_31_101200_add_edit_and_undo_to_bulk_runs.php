<?php

/**
 * A run over every matching item can edit them, and one that moved items to
 * the trash can be undone (issue 1376): what an edit changes, the items a
 * trash run moved, and the run an undo puts back.
 *
 * @package Teme
 * @since   3.2.0
 * @license MIT
 */

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bulk_runs', function (Blueprint $table): void {
            $table->jsonb('changes')->nullable();
            // One undo for a run, whoever asks twice.
            $table->foreignUlid('undoes')->nullable()->unique()->constrained('bulk_runs')->cascadeOnDelete();
        });

        Schema::create('bulk_run_items', function (Blueprint $table): void {
            $table->foreignUlid('run_id')->constrained('bulk_runs')->cascadeOnDelete();
            // No foreign key: an item deleted for good is skipped by the undo, and deleting it shouldn't look here.
            $table->ulid('content_id');
            $table->primary(['run_id', 'content_id']);
        });

        DB::statement(<<<'SQL'
            ALTER TABLE bulk_runs
                DROP CONSTRAINT bulk_runs_action_check,
                ADD CONSTRAINT bulk_runs_action_check CHECK (action IN ('trash', 'restore', 'delete', 'edit')),
                ADD CONSTRAINT bulk_runs_changes_check CHECK ((action = 'edit') = (changes IS NOT NULL)),
                ADD CONSTRAINT bulk_runs_undoes_check CHECK (undoes IS NULL OR action = 'restore')
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('bulk_run_items');
        DB::table('bulk_runs')->where('action', 'edit')->delete();
        DB::statement(<<<'SQL'
            ALTER TABLE bulk_runs
                DROP CONSTRAINT bulk_runs_action_check,
                DROP CONSTRAINT bulk_runs_changes_check,
                DROP CONSTRAINT bulk_runs_undoes_check,
                ADD CONSTRAINT bulk_runs_action_check CHECK (action IN ('trash', 'restore', 'delete'))
            SQL);
        Schema::table('bulk_runs', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('undoes');
            $table->dropColumn('changes');
        });
    }
};
