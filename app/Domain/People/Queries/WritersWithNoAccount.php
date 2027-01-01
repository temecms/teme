<?php

/**
 * The people credited on articles who can't sign in (issue 1903), for the
 * People screen's own view: they left, or came with an import. Each with how
 * many items credit them, in any state, and their picture.
 *
 * @package Teme
 * @since   5.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\People\Queries;

use App\Domain\Addresses\Addresses;
use App\Domain\People\Credit;
use App\Domain\People\Credits;
use App\Domain\People\PublicProfile;
use App\Domain\Site\ViewModels\ProfileLink;
use App\Domain\Support\Queries\ListPages;
use App\Domain\Users\Queries\PersonPictures;
use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * @phpstan-type WriterRow array{id: string, name: string, articles: int, picture: string|null}
 * @phpstan-type ShownProfile array{kind: string, id: string, name: string, bio: string, publicProfile: array{role: string, coverage: string, links: list<array{label: string, url: string}>}, pictureId: string|null, picture: string|null, articles: int, authorPage: array{url: string, path: string}|null, email: string|null, role: string|null}
 */
final readonly class WritersWithNoAccount
{
    public function __construct(private PersonPictures $pictures, private People $people, private Credits $credits) {}

    /**
     * Returns how many there are whose name or address holds the search;
     * '' for everyone.
     */
    public function count(string $search): int
    {
        return $this->matching($search)->count();
    }

    /**
     * Returns one page of them by name, with its place among the pages.
     *
     * @return array{writers: list<WriterRow>, paging: array{number: int|null, last: int, more: bool, from: int|null, to: int|null, total: int|null, newer: string|null, older: string|null}}
     */
    public function page(string $search, mixed $number, int $perPage): array
    {
        $count = $this->count($search);
        $page = ListPages::within(ListPages::requested($number, $perPage), $count, $perPage);
        $rows = $this->matching($search)
            ->select('people.id', 'people.name')
            ->selectRaw('(SELECT count(*) FROM content_bylines b WHERE b.person_id = people.id) AS articles')
            ->orderByRaw('lower(people.name)')
            ->orderBy('people.id')
            ->offset(($page - 1) * $perPage)
            ->limit($perPage)
            ->get();
        $pictures = $this->pictures->forPeople(array_values($rows->map(fn (object $row): string => (string) $row->id)->all()));

        return [
            'writers' => array_values($rows->map(fn (object $row): array => ['id' => (string) $row->id, 'name' => (string) $row->name, 'articles' => (int) $row->articles, 'picture' => $pictures[(string) $row->id] ?? null])->all()),
            'paging' => ListPages::describe($page, $perPage, $rows->count(), $count, 0, null, null),
        ];
    }

    /**
     * Returns what one person's profile form holds, with or without an
     * account, or null when there is no such person.
     *
     * @return ShownProfile|null
     */
    public function profile(Credit $credit): ?array
    {
        $shown = $this->people->shown([$credit])[$credit->key()] ?? null;

        if ($shown === null) {
            return null;
        }

        $account = $credit->kind === Credit::ACCOUNT ? User::query()->with('roles:id,name')->find($credit->id) : null;
        $profile = PublicProfile::shown($shown->profile ?? []);
        $path = $shown->path === null ? null : Addresses::toUrl($shown->path);

        return [
            'kind' => $credit->kind,
            'id' => $credit->id,
            'name' => $shown->name,
            'bio' => $shown->bio ?? '',
            'publicProfile' => [
                'role' => $profile['role'] ?? '',
                'coverage' => $profile['coverage'] ?? '',
                'links' => array_map(fn (ProfileLink $link): array => ['label' => $link->label, 'url' => $link->url], $profile['links']),
            ],
            'pictureId' => ($id = DB::table($account === null ? 'people' : 'users')->where('id', $credit->id)->value('picture_media_id')) === null ? null : (string) $id,
            'picture' => $account === null ? ($this->pictures->forPeople([$credit->id])[$credit->id] ?? null) : $this->pictures->of((int) $credit->id),
            'articles' => $this->credits->itemCount($credit),
            'authorPage' => $path === null ? null : ['url' => rtrim(url('/'), '/').$path, 'path' => $path],
            'email' => $account?->email,
            'role' => $account?->getRoleNames()->first(),
        ];
    }

    private function matching(string $search): Builder
    {
        $people = DB::table('people')->whereNull('people.user_id');

        if ($search === '') {
            return $people;
        }

        $like = '%'.addcslashes($search, '%_\\').'%';

        return $people->where(fn (Builder $found): Builder => $found->where('people.name', 'ilike', $like)->orWhere('people.slug', 'ilike', $like));
    }
}
