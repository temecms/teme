<?php

/**
 * The people the site's published items credit, each with how many (issue
 * 1404): accounts and people without one, by their bylines, or by who owns an
 * item that has none, as an author's page counts them. Someone credited on
 * nothing published isn't listed.
 *
 * @package Teme
 * @since   3.1.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\People\Queries;

use App\Domain\Addresses\ListingTypes;
use App\Domain\People\Credit;
use App\Domain\Site\ListingViews;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final readonly class Writers
{
    /** The most one read lists. */
    public const int MOST = 200;

    /** The orders they can be listed in. */
    public const array ORDERS = ['name', 'published'];

    public function __construct(private People $people) {}

    /**
     * Returns the first of them, by name or most published first.
     *
     * @param  'name'|'published'  $order
     * @param  string|false|null  $language  only what is published in this stored language, null being the site's own; false for every language
     *
     * @return list<array{shown: object{kind: string, id: string, name: string, slug: string, bio: string|null, path: string|null, profile: array<mixed>|null}, published: int}>
     */
    public function first(int $limit, string $order = 'name', string|false|null $language = false): array
    {
        $counts = $this->counts($language);
        $names = DB::query()->fromSub($counts, 'w')
            ->leftJoin('users as u', fn ($join) => $join->on(DB::raw('u.id::text'), '=', 'w.id')->where('w.kind', Credit::ACCOUNT))
            ->leftJoin('people as p', fn ($join) => $join->on(DB::raw('p.id::text'), '=', 'w.id')->where('w.kind', Credit::PERSON))
            ->select('w.kind', 'w.id', 'w.published');

        if ($order === 'published') {
            $names->orderByDesc('w.published');
        }

        return $this->shown($names->orderByRaw('lower(COALESCE(u.name, p.name))')->orderBy('w.id')->limit(max(1, min(self::MOST, $limit)))->get()->all());
    }

    /**
     * Returns those after one, in an order that never changes, for reading them all a page at a time.
     *
     * @return list<array{shown: object{kind: string, id: string, name: string, slug: string, bio: string|null, path: string|null, profile: array<mixed>|null}, published: int}>
     */
    public function after(?Credit $after, int $limit): array
    {
        $rows = DB::query()->fromSub($this->counts(false), 'w')
            ->when($after !== null, fn (Builder $q) => $q->whereRaw('(w.kind COLLATE "C", w.id COLLATE "C") > (?, ?)', [$after?->kind, $after?->id]))
            ->orderByRaw('w.kind COLLATE "C", w.id COLLATE "C"')
            ->limit(max(1, min(self::MOST + 1, $limit)))
            ->get(['w.kind', 'w.id', 'w.published']);

        return $this->shown($rows->all());
    }

    /**
     * Everyone the published items credit, with how many each: in one statement, however many there are.
     */
    private function counts(string|false|null $language): Builder
    {
        $live = ListingViews::archive(ListingTypes::withArchive())->select('contents.id', 'contents.author_id');

        if ($language !== false) {
            ListingViews::inLanguage($live, $language);
        }

        $named = DB::query()->fromSub(clone $live, 'c')
            ->join('content_bylines as b', 'b.content_id', '=', 'c.id')->join('people as p', 'p.id', '=', 'b.person_id')
            ->selectRaw("CASE WHEN p.user_id IS NULL THEN '".Credit::PERSON."' ELSE '".Credit::ACCOUNT."' END AS kind, COALESCE(p.user_id::text, p.id::text) AS id");
        $owned = DB::query()->fromSub($live, 'c')
            ->whereNotNull('c.author_id')
            ->whereNotExists(fn (Builder $b) => $b->selectRaw('1')->from('content_bylines as o')->whereColumn('o.content_id', 'c.id'))
            ->selectRaw("'".Credit::ACCOUNT."' AS kind, c.author_id::text AS id");

        return DB::query()->fromSub($named->unionAll($owned), 'credited')->groupBy('kind', 'id')->selectRaw('kind, id, count(*) AS published');
    }

    /**
     * @param  array<int, object>  $rows
     *
     * @return list<array{shown: object{kind: string, id: string, name: string, slug: string, bio: string|null, path: string|null, profile: array<mixed>|null}, published: int}>
     */
    private function shown(array $rows): array
    {
        $credits = array_map(fn (object $row): Credit => $row->kind === Credit::ACCOUNT ? Credit::account((int) $row->id) : Credit::person((string) $row->id), $rows);
        $people = $this->people->shown($credits);
        $writers = [];

        foreach ($rows as $index => $row) {
            $person = $people[$credits[$index]->key()] ?? null;

            if ($person !== null) {
                $writers[] = ['shown' => $person, 'published' => (int) $row->published];
            }
        }

        return $writers;
    }
}
