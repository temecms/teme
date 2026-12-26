<?php

/**
 * Moves every address to where the settings now put it, 500 targets a run:
 * content, then terms, then authors, each run queueing the next from the
 * last ID. With a term, only the items filed under it or beneath it; with
 * a language, only its items and terms, whose prefix moved (I-3360). It
 * carries the person who changed things (I-392), and RebuildPaths
 * authorizes them. Each rebuild keeps its own cursor and progress in the
 * cache, so rebuilds that overlap both end, and a part the queue hands out
 * again runs and queues nothing (issue 912).
 *
 * @package Teme
 * @since   0.7.0-alpha.2
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Addresses\Jobs;

use App\Domain\Addresses\Operations\Input\RebuildPathsInput;
use App\Domain\Addresses\Operations\RebuildPaths;
use App\Domain\Support\Security\JobActor;
use App\Domain\Taxonomy\Queries\TermTree;
use DateTimeInterface;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Query\Builder;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class RecomputeAddresses implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    /** The cache key Settings › Addresses polls: done, total, running, for the rebuild begun last. */
    public const string PROGRESS = 'addresses.recompute';

    /** One run at a time, as WithoutOverlapping would, but released before the next is queued. */
    public const string LOCK = 'addresses-recompute';

    /** A part stays queued once, by its rebuild and its place, until it has run: a day is far longer than any queue's wait. */
    public int $uniqueFor = 86400;

    /** Real errors before a part fails; waiting for another rebuild is never one (issue 1467). */
    public int $maxExceptions = 3;

    /** The kinds of Paths::KINDS with targets to rebuild; a type's archive page follows its setting. */
    private const array ORDER = ['content', 'term', 'user', 'person'];

    /** Which rebuild this part belongs to: each has its own cursor and progress, so rebuilds that overlap both end. */
    public readonly string $rebuild;

    public function __construct(
        public readonly JobActor $actor,
        public readonly ?string $termId = null,
        public readonly string $afterId = '',
        public readonly string $kind = 'content',
        public readonly ?string $language = null,
        ?string $rebuild = null,
    ) {
        $this->rebuild = $rebuild ?? strtolower((string) Str::ulid());
    }

    /**
     * How long a part may wait for another rebuild to let go: as long as it
     * may stay queued, so a second change made during a long rebuild isn't
     * dropped after a worker's few tries (issue 1467).
     */
    public function retryUntil(): DateTimeInterface
    {
        return now()->addSeconds($this->uniqueFor);
    }

    public function handle(): void
    {
        $this->actor->bind();

        $next = null;

        // The next run is queued only once this one has let go of the lock,
        // so a synchronous queue, which runs it at once, is not refused.
        $ran = Cache::lock(self::LOCK, 300)->get(function () use (&$next): void {
            $next = $this->runBatch();
        });

        if ($ran === false) {
            $this->release(10);

            return;
        }

        // Unique by its rebuild and place, the next part is queued once, however often this part runs.
        if ($next !== null) {
            dispatch($next);
        }
    }

    /**
     * Which part of the rebuild this is: its kind, and the last ID before it.
     */
    public function part(): string
    {
        return $this->kind.'|'.$this->afterId;
    }

    /**
     * The key that keeps a second copy of this part off the queue while one waits or runs (issue 912).
     */
    public function uniqueId(): string
    {
        return $this->rebuildId().'|'.$this->part();
    }

    /**
     * Rebuilds one batch and says what comes after it, or null when done.
     */
    private function runBatch(): ?self
    {
        $rebuild = $this->rebuildId();
        $key = $rebuild === '' ? null : self::PROGRESS.'.'.$rebuild;
        $state = $key === null ? null : Cache::get($key);
        $state = is_array($state) ? $state : null;

        if ($key !== null && $state === null && $this->kind === 'content' && $this->afterId === '') {
            $state = ['done' => 0, 'total' => $this->total(), 'running' => true, 'next' => $this->part()];
            $this->keep($key, $state, shown: true);
        }

        // This part ran already (issue 912): it rebuilds and counts nothing more. Its next part is queued again only
        // while none has run since, and its unique key keeps a copy that waits from being queued twice.
        if ($state !== null && ($state['next'] ?? null) !== $this->part()) {
            return ($state['from'] ?? null) === $this->part() && is_string($state['next'] ?? null) && $state['next'] !== ''
                ? $this->partAt($state['next'])
                : null;
        }

        $ids = $this->nextIds();

        if ($ids !== []) {
            app(RebuildPaths::class)->execute(new RebuildPathsInput($this->kind, $ids, $this->actor->userId));
        }

        $next = $this->nextPart($ids);

        if ($key === null || $state === null) {
            // A part queued before rebuilds had their own cursor, or whose cursor the cache lost: it runs as it did.
            $this->countAsBefore(count($ids), $next === null);

            return $next;
        }

        $done = (int) ($state['done'] ?? 0) + count($ids);

        $this->keep($key, [
            ...$state,
            // Never past the whole: items added since the total was counted are rebuilt, not counted.
            'done' => min($done, (int) ($state['total'] ?? 0)),
            'running' => $next !== null,
            'next' => $next?->part() ?? '',
            'from' => $this->part(),
        ]);

        return $next;
    }

    /**
     * This part's rebuild, or none for a part queued by a release before rebuilds had one.
     */
    private function rebuildId(): string
    {
        // A part serialized by an earlier release has no rebuild at all.
        return isset($this->rebuild) ? $this->rebuild : '';
    }

    /**
     * Keeps the rebuild's cursor and progress, and shows its progress on Settings › Addresses when it is the rebuild
     * begun last, or when $shown says it begins now.
     *
     * @param  array<string, mixed>  $state
     */
    private function keep(string $key, array $state, bool $shown = false): void
    {
        // When the rebuild last moved, and what a part needs to be queued again if a worker dies before queueing it,
        // for the check that finds a stalled one (issue 927). A cursor kept by an earlier release gets it here.
        $state['moved'] = now()->getTimestamp();
        $state['resume'] ??= ['actor' => $this->actor->userId, 'term' => $this->termId, 'language' => $this->language];

        Cache::put($key, $state, now()->addDay());

        $showing = (array) Cache::get(self::PROGRESS, []);

        if ($shown || ($showing['rebuild'] ?? null) === $this->rebuildId()) {
            Cache::put(self::PROGRESS, ['done' => $state['done'], 'total' => $state['total'], 'running' => $state['running'], 'rebuild' => $this->rebuildId()], now()->addDay());
        }
    }

    /**
     * Counts a part with no cursor of its own on the page's progress, as every part did before, when that progress
     * is no later rebuild's.
     */
    private function countAsBefore(int $count, bool $last): void
    {
        $progress = (array) Cache::get(self::PROGRESS, []);

        if (isset($progress['rebuild'])) {
            return;
        }

        $done = (int) ($progress['done'] ?? 0) + $count;
        $total = (int) ($progress['total'] ?? 0);

        Cache::put(self::PROGRESS, [
            ...$progress,
            'done' => $total > 0 ? min($done, $total) : $done,
            'running' => ! $last,
        ], now()->addDay());
    }

    /**
     * The part a rebuild's cursor says comes next, as a job to queue again, or null when the cursor has no next part
     * or no one to run it as (a cursor kept by an earlier release).
     *
     * @param  array<string, mixed>  $state  the rebuild's cursor
     */
    public static function resuming(string $rebuild, array $state): ?self
    {
        $resume = $state['resume'] ?? null;
        $next = $state['next'] ?? null;

        if (! is_array($resume) || ! is_string($next) || $next === '') {
            return null;
        }

        [$kind, $afterId] = explode('|', $next, 2) + [1 => ''];
        $term = is_string($resume['term'] ?? null) ? $resume['term'] : null;
        $language = is_string($resume['language'] ?? null) ? $resume['language'] : null;
        $actor = is_string($resume['actor'] ?? null) ? JobActor::person($resume['actor']) : JobActor::operator();

        // Only the first kind of a rebuild with a term is filed under it, as nextPart() makes it.
        return new self($actor, $kind === 'content' ? $term : null, $afterId, $kind, $language, $rebuild);
    }

    /**
     * The part of this rebuild that part() named.
     */
    private function partAt(string $part): self
    {
        [$kind, $afterId] = explode('|', $part, 2) + [1 => ''];

        return new self($this->actor, $kind === $this->kind ? $this->termId : null, $afterId, $kind, $this->language, $this->rebuildId());
    }

    /**
     * The part after this one, given the IDs it rebuilt, or null when the rebuild is done.
     *
     * @param  list<string>  $ids
     */
    private function nextPart(array $ids): ?self
    {
        if (count($ids) === RebuildPaths::MOST) {
            return new self($this->actor, $this->termId, (string) end($ids), $this->kind, $this->language, $this->rebuildId());
        }

        $following = $this->termId === null ? (self::ORDER[array_search($this->kind, self::ORDER, true) + 1] ?? null) : null;

        // A language's run stops after its terms: of Paths::KINDS, people have no language.
        if ($following !== null && ! ($this->language !== null && $following === 'user')) {
            return new self($this->actor, null, '', $following, $this->language, $this->rebuildId());
        }

        return null;
    }

    /**
     * The next IDs of this kind after the last one done; none for a kind
     * this release doesn't know.
     *
     * @return list<string>
     */
    private function nextIds(): array
    {
        // By kind of ORDER (Paths::KINDS).
        $query = match ($this->kind) {
            'content' => $this->contentQuery()->when($this->afterId !== '', fn ($q) => $q->where('contents.id', '>', $this->afterId))->orderBy('contents.id')->select('contents.id'),
            'term' => $this->termQuery()->when($this->afterId !== '', fn ($q) => $q->where('id', '>', $this->afterId))->orderBy('id')->select('id'),
            'user' => DB::table('users')->where('id', '>', (int) $this->afterId)->orderBy('id')->select('id'),
            // A person with no account has a page of their own; an account's person is its account's (I-3366).
            'person' => DB::table('people')->whereNull('user_id')->when($this->afterId !== '', fn ($q) => $q->where('id', '>', $this->afterId))->orderBy('id')->select('id'),
            // A kind this release doesn't know has no targets here.
            default => null,
        };

        return $query === null ? [] : $query->limit(RebuildPaths::MOST)->pluck('id')->map(fn (mixed $id): string => (string) $id)->all();
    }

    /**
     * Every item, or with a term only those filed under it or beneath it.
     */
    private function contentQuery(): Builder
    {
        $query = DB::table('contents');

        if ($this->language !== null) {
            $query->where('language', $this->language);
        }

        if ($this->termId !== null) {
            $query->whereExists(fn ($sub) => $sub->selectRaw('1')->from('content_terms')
                ->whereColumn('content_terms.content_id', 'contents.id')
                ->where('content_terms.scope', 'published')
                ->whereIn('content_terms.term_id', app(TermTree::class)->descendantIds($this->termId)));
        }

        return $query;
    }

    /**
     * Every term, or a language's only.
     */
    private function termQuery(): Builder
    {
        return DB::table('terms')->when($this->language !== null, fn ($q) => $q->where('language', $this->language));
    }

    /**
     * How many targets the whole recompute will visit.
     */
    private function total(): int
    {
        $content = $this->contentQuery()->count();

        if ($this->termId !== null) {
            return $content;
        }

        return $content + $this->termQuery()->count() + ($this->language === null ? DB::table('users')->count() + DB::table('people')->whereNull('user_id')->count() : 0);
    }
}
