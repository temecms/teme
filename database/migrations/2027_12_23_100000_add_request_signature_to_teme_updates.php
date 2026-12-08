<?php

/**
 * Migration: keeps the app key's signature on each update request the admin recorded.
 *
 * @package Teme
 * @since   1.19.4
 * @license MIT
 */

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * A request recorded from the admin already emailed every administrator,
 * so the updater skips the "has begun" email for it. A row with no valid
 * signature, written into the database another way, still gets that email
 * (issue 981). Null for requests recorded before this column.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('teme_updates', function (Blueprint $table): void {
            $table->string('request_signature', 64)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('teme_updates', function (Blueprint $table): void {
            $table->dropColumn('request_signature');
        });
    }
};
