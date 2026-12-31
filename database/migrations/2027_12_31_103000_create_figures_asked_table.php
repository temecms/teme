<?php

/**
 * The last day each item's figures were asked for, by source, and when
 * (issues 1514 and 1515): an item a source has nothing to say about is not
 * asked first for ever, one never asked before is asked 30 days back, and
 * one missed during an outage from where it stopped. Disposable, as the
 * figures are.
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
        Schema::create('figures_asked', function (Blueprint $table): void {
            $table->string('plugin', 64);
            $table->foreignUlid('item_id')->constrained('contents')->cascadeOnDelete();
            $table->date('asked_to');
            $table->timestampTz('asked_at');
            $table->primary(['plugin', 'item_id']);
            $table->index('item_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('figures_asked');
    }
};
