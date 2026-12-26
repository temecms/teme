<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stylist_banners', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 120);
            $table->boolean('live')->default(true);
            $table->jsonb('data')->default('{}');
        });
    }
};
