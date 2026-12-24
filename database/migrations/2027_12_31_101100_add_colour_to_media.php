<?php

/**
 * A picture's main colour (issue 1215): null until it is worked out, empty
 * for a picture that has none to give, such as one that is all transparent.
 * The index holds only the pictures still to be read.
 *
 * @package Teme
 * @since   3.1.0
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
            $table->string('colour', 7)->nullable();
        });

        DB::statement("CREATE INDEX media_colour_due ON media (id) WHERE colour IS NULL AND kind = 'image' AND processing = 'ready' AND variants <> '{}'::jsonb");
    }

    public function down(): void
    {
        Schema::table('media', function (Blueprint $table): void {
            $table->dropColumn('colour');
        });
    }
};
