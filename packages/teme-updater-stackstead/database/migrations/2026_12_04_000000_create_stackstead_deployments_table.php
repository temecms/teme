<?php

/**
 * The deployments the Stackstead driver asked Stackstead for, one row each, newest last.
 *
 * @package Teme
 * @since   1.13.0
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
        Schema::create('stackstead_deployments', function (Blueprint $table): void {
            $table->id();
            $table->text('deployment_id')->unique();
            $table->text('tag');
            $table->timestampTz('started_at', 6);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stackstead_deployments');
    }
};
