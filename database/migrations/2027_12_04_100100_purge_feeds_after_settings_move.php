<?php

/**
 * Migration: clears the stored feeds once the feed settings have moved to Reading.
 *
 * The feeds' stored pages were made from the settings' old group, so a site that
 * ran a feed before the move gets it built again on its next request, without
 * anyone running teme:cache:clear. The purge runs after the commit, as the other
 * purges do.
 *
 * @package Teme
 * @since   0.7.0-alpha.2
 * @license MIT
 */

declare(strict_types=1);

use App\Domain\Cache\PageCache;
use App\Domain\Feeds\FeedBuilder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // Only where the move recorded a change: a fresh install has no stored feed to clear.
        $moved = DB::table('settings_changes')
            ->where('group_key', 'reading')
            ->where('origin', 'system')
            ->whereRaw("jsonb_exists_any(changed_keys, array['feed_items', 'feed_content'])")
            ->exists();

        if (! $moved) {
            return;
        }

        DB::afterCommit(fn () => app(PageCache::class)->purge([FeedBuilder::TAG]));
    }

    public function down(): void
    {
        // Nothing to undo: the stored feeds rebuild on the next request.
    }
};
