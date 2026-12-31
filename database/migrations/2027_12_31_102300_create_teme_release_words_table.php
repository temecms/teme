<?php

/**
 * What each newer Teme release says of itself (issue 1918), downloaded by the
 * update check: the file's address, how often it was tried, and, once read,
 * the words and their pictures, apart so a page reads the words alone.
 *
 * @package Teme
 * @since   5.0.0
 * @license MIT
 */

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('teme_release_words', function (Blueprint $table): void {
            $table->text('version')->primary();
            $table->text('source');
            $table->smallInteger('tries')->default(0);
            $table->jsonb('words')->nullable();
            $table->jsonb('pictures')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('teme_release_words');
    }
};
