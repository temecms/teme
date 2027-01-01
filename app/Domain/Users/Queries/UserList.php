<?php

/**
 * The People screen: its views and roles, each counted, and exactly what
 * the screen shows of the people in the view asked for, with the role and
 * the words searched, a page at a time.
 *
 * @package Teme
 * @since   0.7.0-alpha.2
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Users\Queries;

use App\Domain\People\Queries\WritersWithNoAccount;
use App\Domain\Security\SecurityEventType;
use App\Domain\Support\Queries\ListPages;
use App\Domain\Users\Roles;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * @phpstan-type PersonRow array{id: int, name: string, email: string, role: string|null, status: 'active'|'invited'|'suspended', twoFactor: bool, lastSignInAt: string|null, invitationFailed: bool, invitedAt: string|null, invitedBy: string|null, linkWorksUntil: string|null, picture: string|null}
 */
final class UserList
{
    public function __construct(private readonly PersonPictures $pictures, private readonly WritersWithNoAccount $writers) {}

    /** The view of the people articles credit who can't sign in (issue 1903). */
    public const string WRITERS = 'writers';

    /**
     * Every view, in the order its tab is drawn: everyone with an account,
     * the suspended, the invitations waiting, then the writers with none. A
     * role is a filter beside them, so any number of roles fits (issue 1209).
     *
     * @var list<string>
     */
    public const array VIEWS = ['all', 'suspended', 'invited', self::WRITERS];

    /** The longest search read, in characters. */
    private const int SEARCH_MAX = 200;

    /**
     * What an address of the screen asks for: its view, role and search, each
     * only when it is one, and never when it is the usual. A role was a view
     * of its own before 2.3.0, so an address kept from then still finds it.
     *
     * @param  array<array-key, mixed>  $query
     *
     * @return array{view?: string, role?: string, search?: string}
     */
    public static function asked(array $query): array
    {
        $view = $query['view'] ?? null;
        $role = $query['role'] ?? (is_string($view) && isset(Roles::LABELS[$view]) ? $view : null);
        $search = is_string($query['search'] ?? null) ? mb_substr(trim($query['search']), 0, self::SEARCH_MAX) : '';

        return [
            ...(is_string($view) && $view !== 'all' && in_array($view, self::VIEWS, true) ? ['view' => $view] : []),
            ...(is_string($role) && isset(Roles::LABELS[$role]) ? ['role' => $role] : []),
            ...($search !== '' ? ['search' => $search] : []),
        ];
    }

    /**
     * The view asked for, or All; the role and search, '' for none; every
     * view's tab with how many people it has of that role matching the
     * search, and how many of the view each role has; and one page of the
     * people, by name, with its place among the pages.
     *
     * @param  array<array-key, mixed>  $query  the address's: view, role, search and page
     *
     * @return array{view: string, role: string, search: string, roleCounts: array<string, int>, tabs: list<array{key: string, label: string, count: int}>, users: list<PersonRow>, writers: list<array{id: string, name: string, articles: int, picture: string|null}>, paging: array{number: int|null, last: int, more: bool, from: int|null, to: int|null, total: int|null, newer: string|null, older: string|null}}
     */
    public function screen(array $query, int $perPage = 10): array
    {
        $asked = self::asked($query);
        $view = $asked['view'] ?? 'all';
        $role = $asked['role'] ?? '';
        $search = $asked['search'] ?? '';
        $page = $query['page'] ?? 1;
        $counts = [];
        $roleCounts = [];

        foreach (self::VIEWS as $each) {
            // Someone with no account has no role to be narrowed by.
            $counts[$each] = $each === self::WRITERS ? $this->writers->count($search) : $this->in($each, $role, $search)->count();
        }

        foreach (array_keys(Roles::LABELS) as $each) {
            $roleCounts[$each] = $this->in($view, $each, $search)->count();
        }

        $tabs = array_map(fn (string $key): array => ['key' => $key, 'label' => $this->label($key), 'count' => $counts[$key]], self::VIEWS);

        if ($view === self::WRITERS) {
            return ['view' => $view, 'role' => $role, 'search' => $search, 'roleCounts' => $roleCounts, 'tabs' => $tabs, 'users' => [], ...$this->writers->page($search, $page, $perPage)];
        }

        // A page past the last, as after its only person was deleted, is the last.
        $number = ListPages::within(ListPages::requested($page, $perPage), $counts[$view], $perPage);
        $users = $this->rows($this->in($view, $role, $search)
            ->with('roles:id,name')
            ->orderBy('name')
            ->orderBy('id')
            ->offset(($number - 1) * $perPage)
            ->limit($perPage)
            ->get());

        return [
            'view' => $view,
            'role' => $role,
            'search' => $search,
            'roleCounts' => $roleCounts,
            'tabs' => $tabs,
            'users' => $users,
            'writers' => [],
            'paging' => ListPages::describe($number, $perPage, count($users), $counts[$view], 0, null, null),
        ];
    }

    /**
     * Everyone with an account, by name, whatever the view: whom a deleted
     * person's work can go to. Read only when that is asked.
     *
     * @return list<array{value: int, label: string}>
     */
    public function reassignOptions(): array
    {
        return array_values($this->in('all')
            ->orderBy('name')
            ->orderBy('id')
            ->get(['id', 'name'])
            ->map(fn (User $user): array => ['value' => (int) $user->id, 'label' => $user->name])
            ->all());
    }

    /**
     * The people a view lists: an invitation waits under Invited only;
     * anyone else is under All, and under Suspended while suspended. Of
     * those, the ones with the role, and whose name, email or slug holds the
     * search; '' for either leaves nobody out.
     *
     * @return Builder<User>
     */
    private function in(string $view, string $role = '', string $search = ''): Builder
    {
        $people = User::query();

        if ($role !== '') {
            $people->whereHas('roles', fn (Builder $with): Builder => $with->where('name', $role));
        }

        if ($search !== '') {
            $like = '%'.addcslashes($search, '%_\\').'%';
            $people->where(fn (Builder $found): Builder => $found
                ->where('name', 'ilike', $like)
                ->orWhere('email', 'ilike', $like)
                ->orWhere('slug', 'ilike', $like));
        }

        return match ($view) {
            'suspended' => $people->whereNull('invited_at')->whereNotNull('suspended_at'),
            'invited' => $people->whereNotNull('invited_at'),
            default => $people->whereNull('invited_at'),
        };
    }

    private function label(string $view): string
    {
        return __(match ($view) {
            'suspended' => 'Suspended',
            'invited' => 'Invited',
            self::WRITERS => 'Writers with no account',
            default => 'All',
        });
    }

    /**
     * These people, with only what the screen shows of them.
     *
     * @param  Collection<int, User>  $users
     *
     * @return list<PersonRow>
     */
    private function rows(Collection $users): array
    {
        $ids = $users->pluck('id')->all();
        $invited = $users->filter(fn (User $user): bool => $user->invited_at !== null)->values();

        $lastSignIn = $this->latest(SecurityEventType::SignInSucceeded, $ids);
        $invitationFailed = $this->latest(SecurityEventType::InvitationMailFailed, $ids);
        $invitedBy = $this->invitedBy($invited->pluck('id')->all());
        $worksUntil = $this->linksWorkUntil($invited->pluck('email')->all());
        $pictures = $this->pictures->for(array_map(intval(...), $ids));

        return $users->map(function (User $user) use ($lastSignIn, $invitationFailed, $invitedBy, $worksUntil, $pictures): array {
            $failedAt = $invitationFailed[$user->id] ?? null;
            $isInvited = $user->invited_at !== null;

            return [
                'id' => (int) $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'role' => $user->getRoleNames()->first(),
                'status' => match (true) {
                    $user->suspended_at !== null => 'suspended',
                    $isInvited => 'invited',
                    default => 'active',
                },
                'twoFactor' => $user->two_factor_confirmed_at !== null,
                'lastSignInAt' => isset($lastSignIn[$user->id]) ? Carbon::parse($lastSignIn[$user->id])->toIso8601String() : null,
                'invitationFailed' => $isInvited && $failedAt !== null && Carbon::parse($failedAt)->greaterThanOrEqualTo($user->invited_at),
                'invitedAt' => $user->invited_at?->toIso8601String(),
                'invitedBy' => $isInvited ? ($invitedBy[$user->id] ?? null) : null,
                'linkWorksUntil' => $isInvited ? ($worksUntil[$user->email] ?? null) : null,
                // An invitation shows the dashed ring, never a picture.
                'picture' => $isInvited ? null : ($pictures[(int) $user->id] ?? null),
            ];
        })->values()->all();
    }

    /**
     * Who first sent each invitation, by name, read from the security log
     * for display only (I-118): none when the operator sent it, their
     * account is gone, or the log no longer holds it.
     *
     * @param  list<int>  $ids
     *
     * @return array<int, string>
     */
    private function invitedBy(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        // The first sending of each, never a resend; "by" holds an account's ID, or "operator".
        $senders = [];

        foreach (DB::table('security_events')
            ->where('type', SecurityEventType::UserInvited->value)
            ->whereIn('user_id', $ids)
            ->whereRaw("context->>'resent' IS NULL")
            ->orderBy('first_at')
            ->orderBy('id')
            ->selectRaw("user_id, context->>'by' AS sender")
            ->get() as $event) {
            $senders[(int) $event->user_id] ??= (string) $event->sender;
        }

        $names = User::query()
            ->whereIn('id', array_values(array_filter($senders, ctype_digit(...))))
            ->pluck('name', 'id')
            ->all();

        $by = [];

        foreach ($senders as $userId => $sender) {
            if (isset($names[(int) $sender])) {
                $by[$userId] = (string) $names[(int) $sender];
            }
        }

        return $by;
    }

    /**
     * When each invitation's link stops working, by email, while it still
     * works: its token's age plus the invitations broker's lifetime, the
     * reckoning AcceptInvitation's own check makes.
     *
     * @param  list<string>  $emails
     *
     * @return array<string, string>
     */
    private function linksWorkUntil(array $emails): array
    {
        if ($emails === []) {
            return [];
        }

        $minutes = (int) config('auth.passwords.invitations.expire');
        $until = [];

        foreach (DB::table((string) config('auth.passwords.invitations.table'))->whereIn('email', $emails)->pluck('created_at', 'email') as $email => $createdAt) {
            $ends = Carbon::parse((string) $createdAt)->addMinutes($minutes);

            if ($ends->isFuture()) {
                $until[(string) $email] = $ends->toIso8601String();
            }
        }

        return $until;
    }

    /**
     * Reads the security log for display only — never to decide anything.
     *
     * @param  list<int>  $ids
     *
     * @return array<int, string>
     */
    private function latest(SecurityEventType $type, array $ids): array
    {
        /** @var array<int, string> */
        return DB::table('security_events')
            ->where('type', $type->value)
            ->whereIn('user_id', $ids)
            ->groupBy('user_id')
            ->selectRaw('user_id, max(last_at) as at')
            ->pluck('at', 'user_id')
            ->all();
    }
}
