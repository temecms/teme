<?php

/**
 * Migration: each item's target keyword, as Teme SEO last read it from the
 * item, the form two items share when they target the same words, and
 * whether it has one, which the content lists filter by.
 *
 * @package teme/seo
 * @since   1.1.0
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
        Schema::table('seo_items', function (Blueprint $table): void {
            $table->string('keyword', 100)->default('');
            $table->string('keyword_key', 200)->default('');
            $table->string('keyword_state', 8)->default('none');
            // The others an import from Yoast SEO or Rank Math brought, kept unseen.
            $table->jsonb('other_keywords')->default('[]');

            $table->index('keyword_key');
            $table->index('keyword_state');
        });
    }
};
