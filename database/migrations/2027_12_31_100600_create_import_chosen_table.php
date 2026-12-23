<?php

/**
 * Migration: creates import chosen table.
 *
 * @package Teme
 * @since   2.7.0
 * @license MIT
 */

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * What an import of chosen categories brings, by the old site's own
 * numbers (issue 1325): the categories ticked, the people and terms its
 * posts use, the pictures its settings use, and the posts it leaves.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('import_chosen', function (Blueprint $table): void {
            $table->foreignUlid('source_id')->constrained('import_sources')->cascadeOnDelete();
            $table->string('kind', 16);
            $table->bigInteger('object_id');

            $table->primary(['source_id', 'kind', 'object_id']);
        });

        DB::statement("ALTER TABLE import_chosen ADD CONSTRAINT import_chosen_kind_check CHECK (kind IN ('category', 'user', 'term', 'media', 'left'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('import_chosen');
    }
};
