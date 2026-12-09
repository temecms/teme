<?php

/**
 * The kind of consent each plugin inline script waits for (necessary,
 * preferences, statistics or marketing), so a page holds it while the site
 * has a consent provider. Existing scripts are necessary and always run.
 *
 * @package Teme
 * @since   1.22.0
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
        Schema::table('plugin_scripts', function (Blueprint $table): void {
            $table->string('consent', 16)->default('necessary');
        });

        DB::statement("ALTER TABLE plugin_scripts ADD CONSTRAINT plugin_scripts_consent_check CHECK (consent IN ('necessary', 'preferences', 'statistics', 'marketing'))");
    }

    public function down(): void
    {
        Schema::table('plugin_scripts', function (Blueprint $table): void {
            $table->dropColumn('consent');
        });
    }
};
