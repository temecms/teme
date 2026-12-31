<?php

/**
 * The content reader's queue (docs/plans/plugin-sockets-3.md): unpublished
 * items, draft, in review or scheduled, and published ones when asked for,
 * that one person may edit, oldest first, one page at a time by an opaque
 * cursor. Who may edit what is
 * ContentAbilities' restatement of ContentPolicy::update, type by type.
 *
 * @package Teme
 * @since   1.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Contents\Queries;

use App\Domain\Api\Cursor;
use App\Domain\Contents\Models\Content;
use App\Domain\Contents\Visibility;
use App\Domain\Hooks\Payloads;
use App\Domain\Plugins\Stages\StageDeclarations;
use App\Domain\Types\ContentTypeRegistry;
use App\Models\User;
use Carbon\CarbonImmutable;
use DateTimeZone;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Teme\Contracts\Content\QueuedItem;
use Teme\Contracts\Content\QueuePage;
use Teme\Contracts\Content\QueueQuery;
use Throwable;

final readonly class QueuedItems
{
    /** What a query may name; `published` only when it does (issue 1419). */
    public const array STATUSES = ['draft', 'review', 'scheduled', 'published'];

    public const int MOST_ITEMS = 200;

    public const int MOST_TYPES = 10;

    public const string SORT_BY_ID = 'id';

    public const string SORT_BY_SCHEDULE = 'scheduledFor';

    public const int MOST_SEARCH_WORDS = 5;

    public const int MOST_SEARCH_CHARS = 100;

    /** The most items count() reports; a larger queue reports this. */
    public const int MOST_COUNTED = 10000;

    private const string SORT = 'queue';

    private const string SORT_SCHEDULE = 'queue-scheduled';

    public function __construct(private ContentTypeRegistry $types) {}

    /**
     * Returns one page of the items the person may edit, with when each is
     * scheduled for, and the cursor for the next page, or null on the last.
     *
     * @throws InvalidArgumentException for a cursor this list didn't give, an unknown status or sort, or a value outside the query's bounds
     */
    public function page(QueueQuery $query, User $person): QueuePage
    {
        $this->refuseOutOfBounds($query);
        $bySchedule = $query->sort === self::SORT_BY_SCHEDULE;
        $after = $query->after === null ? null : self::decode($query->after, $bySchedule, $query->descending);

        $rows = $this->filtered($query, $person)
            ->select('contents.*')
            ->when($bySchedule, fn (Builder $q) => $q
                ->when($after !== null, fn (Builder $later) => $later->whereRaw('(contents.scheduled_for, contents.id) '.($query->descending ? '<' : '>').' (CAST(? AS timestamptz), ?)', [$after['at'], $after['id']]))
                ->orderBy('contents.scheduled_for', $query->descending ? 'desc' : 'asc')
                ->orderBy('contents.id', $query->descending ? 'desc' : 'asc'))
            ->when(! $bySchedule, fn (Builder $q) => $q
                ->when($after !== null, fn (Builder $later) => $later->where('contents.id', $query->descending ? '<' : '>', $after['id']))
                ->orderBy('contents.id', $query->descending ? 'desc' : 'asc'))
            ->limit($query->limit + 1)
            ->get();

        $more = $rows->count() > $query->limit;
        $page = $rows->take($query->limit)->values();
        $last = $page->last();
        $items = Payloads::items($page);

        return new QueuePage(
            $page->map(fn (Content $item): QueuedItem => new QueuedItem(
                $items[(string) $item->id],
                $item->scheduled_for === null ? null : Payloads::date(CarbonImmutable::parse($item->scheduled_for)),
                $item->stage === null ? null : (string) $item->stage,
            ))->all(),
            $more && $last instanceof Content ? self::cursorAfter($last, $bySchedule, $query->descending) : null,
        );
    }

    /**
     * How many items the queue would list for this query and person, up to
     * MOST_COUNTED, ignoring its cursor and limit.
     *
     * @throws InvalidArgumentException for a value outside the query's bounds
     */
    public function count(QueueQuery $query, User $person): int
    {
        $this->refuseFilters($query);

        $counted = $this->filtered($query, $person)->select('contents.id')->limit(self::MOST_COUNTED);

        return (int) DB::query()->fromSub($counted, 'counted')->count();
    }

    /**
     * The unpublished items the person may edit, narrowed by status, type,
     * schedule and title words.
     *
     * @return Builder<Content>
     */
    private function filtered(QueueQuery $query, User $person): Builder
    {
        return Content::query()
            ->whereIn('contents.status', $query->statuses)
            ->whereNotNull('contents.working_revision_id')
            ->where(function (Builder $editable) use ($query, $person): void {
                // No type the person may edit leaves the group empty, and an empty OR group lists nothing.
                $editable->whereRaw('false');

                foreach ($query->types === [] ? $this->types->keys() : array_values(array_unique($query->types)) as $type) {
                    [$sql, $bindings] = ContentAbilities::forUser($person, $type)->canEditSql('contents.author_id', (int) $person->id);

                    if ($sql !== 'false') {
                        $editable->orWhere(fn (Builder $ofType) => $ofType->where('contents.type', $type)->whereRaw($sql, $bindings));
                    }
                }
            })
            ->when($query->visibility !== [], fn (Builder $q) => $q->whereIn('contents.visibility', $query->visibility))
            // '' stands for the items in no stage, as every item but a draft is (issue 2041).
            ->when($query->stages !== [], fn (Builder $q) => $q->where(fn (Builder $staged) => $staged
                ->whereIn('contents.stage', $query->stages)
                ->when(in_array('', $query->stages, true), fn (Builder $none) => $none->orWhereNull('contents.stage'))))
            // What visitors sent, by itself or left out (issue 1310).
            ->when($query->submissions !== null, fn (Builder $q) => $query->submissions ? $q->whereNotNull('contents.submitted_via') : $q->whereNull('contents.submitted_via'))
            // Only the list sorted by schedule leaves out unscheduled items; the count of it must leave them out too.
            ->when($query->sort === self::SORT_BY_SCHEDULE, fn (Builder $q) => $q->whereNotNull('contents.scheduled_for'))
            // The database compares times in UTC, so a range built in another zone is converted first.
            ->when($query->scheduledFrom !== null, fn (Builder $q) => $q->where('contents.scheduled_for', '>=', $query->scheduledFrom->setTimezone(new DateTimeZone('UTC'))))
            ->when($query->scheduledTo !== null, fn (Builder $q) => $q->where('contents.scheduled_for', '<=', $query->scheduledTo->setTimezone(new DateTimeZone('UTC'))))
            ->when($query->search !== null && trim($query->search) !== '', function (Builder $q) use ($query): void {
                foreach (self::words((string) $query->search) as $word) {
                    $q->where('contents.title', 'ilike', '%'.addcslashes($word, '%_\\').'%');
                }
            });
    }

    /**
     * The search's words, separated by spaces.
     *
     * @return list<string>
     */
    private static function words(string $search): array
    {
        return array_values(array_filter(preg_split('/\s+/', trim($search)) ?: [], fn (string $word): bool => $word !== ''));
    }

    /**
     * The cursor naming the position after this item, for the list's sort.
     */
    private static function cursorAfter(Content $last, bool $bySchedule, bool $descending): string
    {
        if (! $bySchedule) {
            return Cursor::after(self::named(self::SORT, $descending), (string) $last->id, (string) $last->id);
        }

        $at = CarbonImmutable::parse((string) $last->scheduled_for)->utc()->format('Y-m-d H:i:s.uP');

        return Cursor::after(self::named(self::SORT_SCHEDULE, $descending), $at, (string) $last->id);
    }

    /** A cursor of one direction is never read in the other. */
    private static function named(string $sort, bool $descending): string
    {
        return $descending ? $sort.'-desc' : $sort;
    }

    private function refuseOutOfBounds(QueueQuery $query): void
    {
        $this->refuseFilters($query);

        if ($query->limit < 1 || $query->limit > self::MOST_ITEMS) {
            throw new InvalidArgumentException('A page lists 1 to '.self::MOST_ITEMS.' items.');
        }
    }

    private function refuseFilters(QueueQuery $query): void
    {
        if ($query->statuses === [] || array_diff($query->statuses, self::STATUSES) !== []) {
            throw new InvalidArgumentException('A queue lists items by draft, review, scheduled or published.');
        }

        if (array_diff($query->visibility, array_column(Visibility::cases(), 'value')) !== []) {
            throw new InvalidArgumentException('An item is public, private or protected.');
        }

        if (count($query->stages) > StageDeclarations::MOST) {
            throw new InvalidArgumentException('A query names at most '.StageDeclarations::MOST.' stages.');
        }

        if (count($query->types) > self::MOST_TYPES) {
            throw new InvalidArgumentException('A query names at most '.self::MOST_TYPES.' types.');
        }

        if (! in_array($query->sort, [self::SORT_BY_ID, self::SORT_BY_SCHEDULE], true)) {
            throw new InvalidArgumentException('A queue sorts by id or by scheduledFor.');
        }

        if ($query->search !== null && (mb_strlen($query->search) > self::MOST_SEARCH_CHARS || count(self::words($query->search)) > self::MOST_SEARCH_WORDS)) {
            throw new InvalidArgumentException('A search holds at most '.self::MOST_SEARCH_WORDS.' words and '.self::MOST_SEARCH_CHARS.' characters.');
        }

        if ($query->scheduledFrom !== null && $query->scheduledTo !== null && $query->scheduledFrom > $query->scheduledTo) {
            throw new InvalidArgumentException('A date range ends after it starts.');
        }
    }

    /**
     * The position a cursor names: the ID for the list by id, or the time and
     * ID for the list by schedule.
     *
     * @return array{at: string, id: string}|array{id: string}
     *
     * @throws InvalidArgumentException for anything this list couldn't have given
     */
    private static function decode(string $cursor, bool $bySchedule, bool $descending): array
    {
        if (! $bySchedule) {
            $position = Cursor::read($cursor, self::named(self::SORT, $descending));

            if ($position === null || $position->key !== $position->id) {
                throw new InvalidArgumentException('That cursor wasn’t given by this list.');
            }

            return ['id' => $position->id];
        }

        $position = Cursor::read($cursor, self::named(self::SORT_SCHEDULE, $descending));

        if ($position === null) {
            throw new InvalidArgumentException('That cursor wasn’t given by this list.');
        }

        try {
            CarbonImmutable::parse($position->key);
        } catch (Throwable) {
            throw new InvalidArgumentException('That cursor wasn’t given by this list.');
        }

        return ['at' => $position->key, 'id' => $position->id];
    }
}
