<?php

/**
 * Migration: what each token and each connected app changed, with what an
 * undo needs.
 *
 * @package Teme
 * @since   5.0.0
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
        Schema::create('api_changes', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('key_id')->constrained('api_keys')->cascadeOnDelete();
            $table->string('kind', 40);
            // What was changed, by its ID or key, and the name it had: it may be gone when this is read.
            $table->string('subject_id', 191);
            $table->text('subject_name');
            $table->jsonb('parts')->default('[]');
            // What putting it back takes; null when it can't be undone.
            $table->jsonb('undo')->nullable();
            $table->timestampTz('created_at');
            $table->timestampTz('undone_at')->nullable();
            $table->foreignId('undone_by')->nullable()->constrained('users')->nullOnDelete();

            // The newest of one connection, and how many it made in the last hour.
            $table->index(['key_id', 'created_at', 'id']);
        });

        // A site that has tokens already keeps what they could do: the new limit on changes starts at its most, not at 200 an hour.
        if (DB::table('api_keys')->whereNull('revoked_at')->exists()) {
            DB::statement(<<<'SQL'
                INSERT INTO settings (group_key, overrides, version, updated_at) VALUES (?, jsonb_build_object(?::text, ?::int), 1, now())
                ON CONFLICT (group_key) DO UPDATE SET overrides = settings.overrides || excluded.overrides, version = settings.version + 1
                SQL, ['management_api', 'changes_per_hour', 5000]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('api_changes');
        DB::statement("UPDATE settings SET overrides = overrides - 'changes_per_hour' WHERE group_key = 'management_api'");
    }
};
