<?php

/**
 * A picture, a role line, a coverage line and links for a person with no
 * account (issue 1903), as an account has them. Null for an account's
 * person, whose come from the account.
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
        Schema::table('people', function (Blueprint $table): void {
            $table->foreignUlid('picture_media_id')->nullable()->constrained('media')->nullOnDelete();
            $table->jsonb('public_profile')->nullable();
            $table->index('picture_media_id');
        });

        DB::statement("ALTER TABLE people ADD CONSTRAINT people_public_profile_object CHECK (public_profile IS NULL OR jsonb_typeof(public_profile) = 'object')");
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE people DROP CONSTRAINT IF EXISTS people_public_profile_object');

        Schema::table('people', function (Blueprint $table): void {
            $table->dropForeign(['picture_media_id']);
            $table->dropIndex(['picture_media_id']);
            $table->dropColumn(['picture_media_id', 'public_profile']);
        });
    }
};
