<?php

/**
 * Queues the embedding of each item whose published date has arrived since
 * the last pass (issue 948): a published item dated in the future is kept
 * from the AI provider until visitors can read it, and nothing else tells
 * Teme when that moment comes.
 *
 * @package Teme
 * @since   1.19.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Meaning\Jobs;

use App\Domain\Contents\Models\Content;
use App\Domain\Meaning\EmbeddingStore;
use App\Domain\Meaning\MeaningIndex;
use App\Domain\Meaning\MeaningSection;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;

/**
 * Scheduled every five minutes; queues EmbedContent for each item that
 * became readable since the last pass and whose text a space lacks.
 */
final class EmbedDueContent implements ShouldQueue
{
    use Queueable;

    /** How far back the first pass, or one after the cache was cleared, looks. */
    public const int FIRST_LOOK_HOURS = 24;

    private const string SINCE = 'meaning.due.since';

    public function handle(EmbeddingStore $store, MeaningIndex $index): void
    {
        $now = CarbonImmutable::now();
        $since = Cache::get(self::SINCE);
        $from = is_int($since) ? CarbonImmutable::createFromTimestamp($since) : $now->subHours(self::FIRST_LOOK_HOURS);

        if ($store->available() && MeaningSection::on() && $store->writableSpaces() !== []) {
            $ids = $index->wantedQuery()
                ->where('published_at', '>', $from)
                ->orderBy('id')
                ->pluck('id')
                ->map(fn (mixed $id): string => (string) $id)
                ->all();

            foreach (Content::query()->whereKey($ids)->orderBy('id')->lazyById() as $content) {
                if ($index->stale($content)) {
                    EmbedContent::soon((string) $content->id);
                }
            }
        }

        Cache::forever(self::SINCE, $now->getTimestamp());
    }
}
