import { Head, Link, router, setLayoutProps } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { useEffect, useState } from 'react';
import { DataTable } from '@/components/list/data-table';
import type { Column } from '@/components/list/data-table';
import { EmptyState } from '@/components/list/empty-state';
import { NumberedPager } from '@/components/list/numbered-pager';
import { SearchField } from '@/components/list/search-field';
import { InPageNav } from '@/components/patterns/in-page-nav';
import { ListPage } from '@/components/patterns/list-page';
import { DeleteDialog } from '@/components/people/delete-dialog';
import { InviteDialog } from '@/components/people/invite-dialog';
import { PeopleCards } from '@/components/people/people-cards';
import { PersonCell } from '@/components/people/person-cell';
import { RoleDialog } from '@/components/people/role-dialog';
import {
    accountActions,
    accountMoreActions,
    invitationActions,
    invitationMoreActions,
    MoreActions,
} from '@/components/people/row-actions';
import type { Managing } from '@/components/people/row-actions';
import { WritersList } from '@/components/people/writers-list';
import { Button } from '@/components/ui/button';
import { SelectField } from '@/components/ui/select-field';
import { StatusPill } from '@/components/ui/status-pill';
import { useShellWidth } from '@/hooks/use-shell-width';
import { useSectionCrumb } from '@/lib/crumbs';
import { __, __n } from '@/lib/i18n';
import { index as usersIndex } from '@/routes/users';
import type { RoleOption, UserRow, UsersIndexPage } from '@/types';
import { formatDate, formatRecent } from '@/lib/dates';

/** A role's label, as the role choices name it; "—" for none. */
function roleLabel(roles: RoleOption[], role: string | null): string {
    return roles.find((option) => option.value === role)?.label ?? '—';
}

/** A person's state: active or suspended, and two-factor sign-in when on. */
function AccountPills({ user }: { user: UserRow }) {
    return (
        <>
            {user.status === 'suspended' ? (
                <StatusPill tone="danger">{__('Suspended')}</StatusPill>
            ) : (
                <StatusPill tone="ok">{__('Active')}</StatusPill>
            )}
            {user.twoFactor && (
                <StatusPill tone="neutral" flat>
                    {__('Two-factor')}
                </StatusPill>
            )}
        </>
    );
}

/** An invitation's state: until when its link works, and what went wrong. */
function InvitationPills({ user }: { user: UserRow }) {
    return (
        <>
            {user.linkWorksUntil ? (
                <span className="text-ink-2">
                    {__('Works until :date', {
                        date: formatDate(user.linkWorksUntil),
                    })}
                </span>
            ) : (
                <StatusPill tone="danger">{__('Expired')}</StatusPill>
            )}
            {user.invitationFailed && (
                <StatusPill tone="danger">
                    {__('Invitation email failed')}
                </StatusPill>
            )}
            {user.status === 'suspended' && (
                <StatusPill tone="danger">{__('Suspended')}</StatusPill>
            )}
        </>
    );
}

/**
 * People: everyone who can sign in, by view, by role and by a search, with
 * their pictures; cards on a phone; inviting, changing a role and deleting each in a dialog that
 * asks for the password in place.
 */
export default function UsersIndex({
    view,
    role,
    search,
    roleCounts,
    tabs,
    users,
    writers,
    paging,
    roles,
    reassignOptions,
    invitationDays,
    currentUserId,
}: UsersIndexPage) {
    const manageCrumb = useSectionCrumb('manage');

    setLayoutProps({
        breadcrumbs: [manageCrumb, { title: __('People'), href: usersIndex() }],
    });

    /** The screen's address with these; the usual view, no role and no search are left out. */
    const at = (
        to: { view?: string; role?: string; search?: string },
        paged: Record<string, string | number | null | undefined> = {},
    ) => {
        const place = { view, role, search, ...to };

        return usersIndex({
            query: {
                ...(place.view === 'all' ? {} : { view: place.view }),
                ...(place.role === '' ? {} : { role: place.role }),
                ...(place.search === '' ? {} : { search: place.search }),
                ...paged,
            },
        }).url;
    };

    // The search filters as it is typed, a moment after the last key, as Categories' does.
    const [words, setWords] = useState(search);
    // The search the page last came with, and the one the field last asked for.
    const [came, setCame] = useState(search);
    const [asked, setAsked] = useState(search);

    if (came !== search) {
        setCame(search);
        setAsked(search);

        // Changed by something other than the field, such as an invitation landing on Invited.
        if (search !== asked) {
            setWords(search);
        }
    }

    const show = (to: { role?: string; search?: string }) => {
        setAsked(to.search ?? search);
        router.get(
            at(to),
            {},
            { preserveState: true, preserveScroll: true, replace: true },
        );
    };

    useEffect(() => {
        if (words.trim() === search) {
            return;
        }

        const timer = window.setTimeout(
            () => show({ search: words.trim() }),
            250,
        );

        return () => window.clearTimeout(timer);
    });

    const [inviting, setInviting] = useState(false);
    // Holds the row a dialog is for, and keeps it after the dialog closes, so
    // its words stay as it fades, even once the view's list has lost the row.
    const [managing, setManaging] = useState<Managing | null>(null);
    const [open, setOpen] = useState(false);
    const manage = (next: Managing) => {
        setManaging(next);
        setOpen(true);

        // Who can receive the person's work: everyone, so read only now.
        if (next.task === 'delete') {
            router.reload({ only: ['reassignOptions'] });
        }
    };
    const close = () => setOpen(false);
    const small = useShellWidth() === 'small';
    const invited = view === 'invited';
    const inviteButton = (
        <Button type="button" onClick={() => setInviting(true)}>
            {__('Invite someone')}
        </Button>
    );
    const isYou = (user: UserRow) => user.id === currentUserId;
    const lineActions = (user: UserRow) =>
        invited
            ? invitationActions(user, manage)
            : accountActions(user, manage);
    // Your own row has no menu: each of its actions is refused for yourself.
    const moreActions = (user: UserRow) =>
        isYou(user)
            ? []
            : invited
              ? invitationMoreActions(user)
              : accountMoreActions(user, manage);

    const clear = (kind: 'neutral' | 'ghost') => (
        <Button variant={kind} asChild>
            <Link href={at({ role: '', search: '' })}>
                {role === '' ? __('Clear the search') : __('Clear filters')}
            </Link>
        </Button>
    );

    const empty = (() => {
        if (search !== '') {
            // The other view that has them: who waits under Invited is not under All.
            const other = tabs.find(
                (tab) =>
                    tab.key !== view &&
                    tab.key !== 'suspended' &&
                    tab.count > 0,
            );

            return (
                <EmptyState
                    kind="nothing-matches"
                    title={__('Nobody here matches “:search”', { search })}
                    description={
                        other !== undefined
                            ? __n(
                                  'There is :count match under :view.|There are :count matches under :view.',
                                  other.count,
                                  { view: other.label },
                              )
                            : role !== ''
                              ? __('Try all roles, or another view.')
                              : __(
                                    'Check the spelling, or search for part of the name or email.',
                                )
                    }
                    action={
                        other !== undefined ? (
                            <div className="flex flex-wrap justify-center gap-2">
                                <Button variant="neutral" asChild>
                                    <Link href={at({ view: other.key })}>
                                        {__('Show :view', {
                                            view: other.label,
                                        })}
                                    </Link>
                                </Button>
                                {clear('ghost')}
                            </div>
                        ) : (
                            clear('neutral')
                        )
                    }
                />
            );
        }

        if (view === 'writers') {
            return (
                <EmptyState
                    kind="nothing-yet"
                    title={__('Every writer has an account')}
                    description={__(
                        'Someone you delete stays here while articles credit them, and so does a writer who comes with an import.',
                    )}
                />
            );
        }

        if (role !== '' && view !== 'all') {
            return (
                <EmptyState
                    kind="nothing-matches"
                    title={__('Nobody here has this role')}
                    description={__('Try all roles, or another view.')}
                    action={clear('neutral')}
                />
            );
        }

        if (invited) {
            return (
                <EmptyState
                    kind="nothing-yet"
                    title={__('No pending invitations')}
                    description={__(
                        'People you invite get an email with a link that works for :days.',
                        { days: __n(':count day|:count days', invitationDays) },
                    )}
                    action={inviteButton}
                />
            );
        }

        if (view === 'suspended') {
            return (
                <EmptyState
                    kind="nothing-yet"
                    title={__('Nobody is suspended')}
                    description={__(
                        'Someone you suspend can’t sign in, and everything they wrote stays as it is.',
                    )}
                />
            );
        }

        return (
            <EmptyState
                kind="nothing-yet"
                title={__('Nobody has this role yet')}
                description={__('Invite someone and give them this role.')}
                action={inviteButton}
            />
        );
    })();

    const nameColumn: Column<UserRow> = {
        id: 'name',
        owner: 'core',
        header: __('Name'),
        minWidth: 280,
        cell: (user) => (
            <PersonCell
                user={user}
                isYou={isYou(user)}
                actions={lineActions(user)}
            />
        ),
    };
    const roleColumn: Column<UserRow> = {
        id: 'role',
        owner: 'core',
        header: __('Role'),
        cell: (user) => roleLabel(roles, user.role),
    };
    const moreColumn: Column<UserRow> = {
        id: 'more',
        owner: 'core',
        header: <span className="sr-only">{__('More actions')}</span>,
        label: __('More actions'),
        holds: 'actions',
        cell: (user) => {
            const items = moreActions(user);

            return items.length > 0 ? (
                <MoreActions user={user} items={items} />
            ) : null;
        },
    };

    const accountColumns: Column<UserRow>[] = [
        nameColumn,
        roleColumn,
        {
            id: 'status',
            owner: 'core',
            header: __('Status'),
            cell: (user) => (
                <div className="flex flex-wrap gap-1">
                    <AccountPills user={user} />
                </div>
            ),
        },
        {
            id: 'last-sign-in',
            owner: 'core',
            header: __('Last sign-in'),
            holds: 'date',
            cell: (user) => (
                <span className="text-ink-2">
                    {user.lastSignInAt
                        ? formatRecent(user.lastSignInAt, {
                              today: (time) => __('Today, :time', { time }),
                              yesterday: (time) =>
                                  __('Yesterday, :time', { time }),
                          })
                        : __('Never')}
                </span>
            ),
        },
        moreColumn,
    ];

    const invitationColumns: Column<UserRow>[] = [
        nameColumn,
        roleColumn,
        {
            id: 'invited',
            owner: 'core',
            header: __('Invited'),
            cell: (user) => (
                <span className="grid">
                    <span>
                        {user.invitedAt ? formatDate(user.invitedAt) : '—'}
                    </span>
                    {user.invitedBy && (
                        <span className="text-caption text-ink-2">
                            {__('by :name', { name: user.invitedBy })}
                        </span>
                    )}
                </span>
            ),
        },
        {
            id: 'link',
            owner: 'core',
            header: __('Link'),
            cell: (user) => (
                <div className="flex flex-wrap items-center gap-1">
                    <InvitationPills user={user} />
                </div>
            ),
        },
        moreColumn,
    ];

    // One page of people needs no pager.
    const pager = paging.last > 1 && (
        <NumberedPager pages={paging} href={(query) => at({}, query)} />
    );
    const caption = invited ? __('Pending invitations') : __('People');
    let list: ReactNode;

    if (view === 'writers') {
        list = <WritersList writers={writers} footer={pager} empty={empty} />;
    } else if (small) {
        list = (
            <>
                <PeopleCards
                    label={caption}
                    users={users}
                    currentUserId={currentUserId}
                    roleLabel={(user) => roleLabel(roles, user.role)}
                    pills={(user) =>
                        invited ? (
                            <InvitationPills user={user} />
                        ) : (
                            <AccountPills user={user} />
                        )
                    }
                    lineActions={lineActions}
                    moreActions={moreActions}
                    empty={empty}
                />
                {pager}
            </>
        );
    } else {
        list = (
            <DataTable
                columns={invited ? invitationColumns : accountColumns}
                rows={users}
                rowKey={(user) => user.id}
                caption={caption}
                footer={pager}
                empty={empty}
            />
        );
    }

    return (
        <>
            <Head title={__('People')} />

            <ListPage
                title={__('People')}
                description={
                    view === 'writers'
                        ? __(
                              'Everyone who can sign in to this site, and everyone its articles credit.',
                          )
                        : __(
                              'Everyone who can sign in to this site. People you invite choose their own password.',
                          )
                }
                actions={
                    <Button
                        type="button"
                        data-test="people-invite"
                        onClick={() => setInviting(true)}
                    >
                        {__('Invite someone')}
                    </Button>
                }
            >
                <div className="mb-4 flex flex-wrap items-center justify-between gap-x-4 gap-y-3">
                    <InPageNav
                        label={__('Views')}
                        className="mb-0"
                        items={tabs.map((tab) => ({
                            label: tab.label,
                            count: tab.count,
                            current: tab.key === view,
                            href: at({ view: tab.key }),
                        }))}
                    />
                    <div
                        role="search"
                        className="flex w-full flex-wrap gap-2 sm:w-auto"
                    >
                        {/* Someone with no account has no role to be found by, and no email address. */}
                        {view !== 'writers' && (
                            <SelectField
                                value={role}
                                onValueChange={(next) =>
                                    show({ role: next, search: words.trim() })
                                }
                                aria-label={__('Role')}
                                emptyLabel={__('All roles')}
                                options={roles.map((option) => ({
                                    value: option.value,
                                    label: __(':role (:count)', {
                                        role: option.label,
                                        count: roleCounts[option.value] ?? 0,
                                    }),
                                }))}
                                className="w-full sm:w-48"
                            />
                        )}
                        <SearchField
                            data-test="people-search"
                            value={words}
                            onChange={(event) => setWords(event.target.value)}
                            placeholder={
                                view === 'writers'
                                    ? __('Search by name')
                                    : __('Search by name or email')
                            }
                            aria-label={__('Search people')}
                            autoComplete="off"
                            className="w-full sm:w-70"
                        />
                    </div>
                </div>

                <p role="status" className="sr-only">
                    {(search !== '' || role !== '') &&
                        __n(
                            ':count person found|:count people found',
                            paging.total ?? 0,
                        )}
                </p>

                {list}

                {/* Each dialog draws in its own layer, so where it sits here changes nothing on the page. */}
                <InviteDialog
                    open={inviting}
                    onOpenChange={setInviting}
                    roles={roles}
                    days={invitationDays}
                />
                <RoleDialog
                    open={open && managing?.task === 'role'}
                    person={
                        managing?.task === 'role' ? managing.user : undefined
                    }
                    roles={roles}
                    onClose={close}
                />
                <DeleteDialog
                    open={open && managing?.task === 'delete'}
                    person={
                        managing?.task === 'delete' ? managing.user : undefined
                    }
                    reassignOptions={reassignOptions ?? []}
                    asked={reassignOptions === undefined}
                    onClose={close}
                />
            </ListPage>
        </>
    );
}
