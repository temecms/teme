<?php

/**
 * Whether a plugin stands in the menu of everyone who may use it, in the part
 * it fits (issue 1794). None does until somebody says so.
 *
 * @package Teme
 * @since   4.3.0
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
        Schema::table('plugins', function (Blueprint $table): void {
            $table->boolean('in_menu')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('plugins', function (Blueprint $table): void {
            $table->dropColumn('in_menu');
        });
    }
};
