<?php

/**
 * An import of chosen categories keeps which posts and pages it brings, so
 * its progress counts them and not the site report's older number (issue 1357).
 *
 * @package Teme
 * @since   3.3.1
 * @license MIT
 */

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE import_chosen DROP CONSTRAINT import_chosen_kind_check');
        DB::statement("ALTER TABLE import_chosen ADD CONSTRAINT import_chosen_kind_check CHECK (kind IN ('category', 'user', 'term', 'media', 'left', 'comes'))");
    }

    public function down(): void
    {
        DB::table('import_chosen')->where('kind', 'comes')->delete();
        DB::statement('ALTER TABLE import_chosen DROP CONSTRAINT import_chosen_kind_check');
        DB::statement("ALTER TABLE import_chosen ADD CONSTRAINT import_chosen_kind_check CHECK (kind IN ('category', 'user', 'term', 'media', 'left'))");
    }
};
