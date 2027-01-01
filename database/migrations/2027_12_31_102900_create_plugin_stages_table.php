<?php

/**
 * The editorial stages plugins make while they run (issue 2041), beside those
 * their manifests declare. They go with the plugin's own row.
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
        Schema::create('plugin_stages', function (Blueprint $table): void {
            $table->foreignUlid('plugin_id')->constrained('plugins')->cascadeOnDelete();
            $table->string('key', 32);
            $table->string('label', 40);
            $table->string('tone', 16);
            $table->unsignedSmallInteger('order');
            $table->string('permission', 64)->nullable();
            $table->primary(['plugin_id', 'key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('plugin_stages');
    }
};
