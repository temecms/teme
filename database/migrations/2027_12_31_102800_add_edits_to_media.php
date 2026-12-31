<?php

/**
 * How a picture is turned, flipped and cropped (issue 79), beside the item;
 * null for one shown as it was uploaded. Its width and height are then the
 * edited picture's, and `of` in here the original's.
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
        Schema::table('media', function (Blueprint $table): void {
            $table->jsonb('edits')->nullable();
        });

        DB::statement("ALTER TABLE media ADD CONSTRAINT media_edits_object CHECK (edits IS NULL OR jsonb_typeof(edits) = 'object')");
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE media DROP CONSTRAINT IF EXISTS media_edits_object');

        Schema::table('media', function (Blueprint $table): void {
            $table->dropColumn('edits');
        });
    }
};
