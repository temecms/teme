<?php

/**
 * Migration: the month rows of content_counts again, by the date each list
 * shows, as its order and Date filter now read (issue 2119). What the release
 * before writes meanwhile, teme:counts:rebuild puts right each week.
 *
 * @package Teme
 * @since   5.0.1
 * @license MIT
 */

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $this->count("CASE WHEN deleted_at IS NOT NULL THEN updated_at WHEN status = 'published' THEN COALESCE(published_at, updated_at) WHEN status = 'scheduled' THEN COALESCE(scheduled_for, updated_at) ELSE updated_at END");
    }

    public function down(): void
    {
        $this->count('updated_at');
    }

    private function count(string $date): void
    {
        // The site's zone as Settings › General holds it, UTC when never set.
        $zone = (string) DB::scalar("SELECT COALESCE((SELECT overrides->>'timezone' FROM settings WHERE group_key = 'general'), 'UTC')");

        DB::statement('LOCK TABLE content_counts IN SHARE ROW EXCLUSIVE MODE');
        DB::table('content_counts')->where('bucket', 'like', 'u:%')->delete();
        DB::statement(<<<SQL
            INSERT INTO content_counts (type, bucket, author_id, count)
            WITH items AS (
                SELECT type, author_id,
                    CASE WHEN deleted_at IS NOT NULL THEN 'trash' WHEN status = 'published' AND visibility = 'private' THEN 'private' ELSE status END AS state,
                    to_char(({$date}) AT TIME ZONE ?, 'YYYY-MM') AS month
                FROM contents
            )
            SELECT type, 'u:' || state || ':' || month, 0, count(*) FROM items WHERE month IS NOT NULL GROUP BY 1, 2
            UNION ALL
            SELECT type, 'u:' || state || ':' || month, author_id, count(*) FROM items WHERE month IS NOT NULL AND author_id IS NOT NULL GROUP BY 1, 2, 3
            SQL, [$zone]);
    }
};
