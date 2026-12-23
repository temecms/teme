<?php

/**
 * Which library file an item of a plugin's media source became.
 *
 * @package Teme
 * @since   2.8.0
 * @license MIT
 */

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * The item of a plugin's media source each file came from (issue 1291), so
 * the picker says it is here already and never stores it twice. A file
 * deleted for good takes its row with it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('media_source_items', function (Blueprint $table): void {
            $table->string('plugin', 64);
            $table->string('source', 40);
            $table->string('item_id', 500);
            $table->foreignUlid('media_id')->constrained('media')->cascadeOnDelete();
            $table->timestampTz('created_at')->useCurrent();

            $table->primary(['plugin', 'source', 'item_id']);
            $table->index('media_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('media_source_items');
    }
};
