<?php

/**
 * Queues again the embedding of published items whose vector is missing or
 * of an older text (issue 1711): a job that used up its tries, or was lost
 * with its queue, is caught up, so an item never stays out of search for
 * good.
 *
 * @package Teme
 * @since   5.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Meaning\Jobs;

use App\Domain\Contents\Models\Content;
use App\Domain\Meaning\EmbeddingStore;
use App\Domain\Meaning\MeaningIndex;
use App\Domain\Meaning\MeaningSection;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;

/**
 * Scheduled hourly; each pass looks at the next items by ID, and the walk
 * starts again at most once a day, so an item the provider never takes is
 * asked about daily, not hourly. Asks nothing of the provider itself.
 */
final class EmbedMissingContent implements ShouldQueue
{
    use Queueable;

    /** How many items one pass looks at. */
    public const int PER_PASS = 2_000;

    /** How many it queues at most, so a site that lost many never fills the queue. */
    public const int MOST_QUEUED = 200;

    private const string WALK = 'meaning.missing.walk';

    public function handle(EmbeddingStore $store, MeaningIndex $index): void
    {
        // A run that learns every item is under way: it reaches them itself.
        if (! $store->available() || ! MeaningSection::on() || $store->writableSpaces() === [] || $store->buildingSpace() !== null) {
            return;
        }

        $walk = Cache::get(self::WALK);
        $walk = is_array($walk) && is_int($walk['began'] ?? null) ? $walk : ['began' => 0, 'after' => null];
        $now = now()->getTimestamp();

        if (! is_string($walk['after'] ?? null)) {
            if ($walk['began'] > $now - 86_400) {
                return;
            }

            $walk = ['began' => $now, 'after' => ''];
        }

        $ids = $index->wantedQuery()->where('id', '>', $walk['after'])->orderBy('id')->limit(self::PER_PASS)->pluck('id')
            ->map(fn (mixed $id): string => (string) $id)->all();
        $after = count($ids) === self::PER_PASS ? $ids[self::PER_PASS - 1] : null;
        $queued = 0;

        foreach (Content::query()->whereKey($ids)->orderBy('id')->lazyById(200) as $content) {
            if (! $index->stale($content)) {
                continue;
            }

            EmbedContent::soon((string) $content->id);

            if (++$queued === self::MOST_QUEUED) {
                $after = (string) $content->id;

                break;
            }
        }

        Cache::forever(self::WALK, ['began' => $walk['began'], 'after' => $after]);
    }
}
