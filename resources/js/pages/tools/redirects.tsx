import { Head, Link, router, setLayoutProps } from '@inertiajs/react';
import { Form } from '@/components/form';
import { ChevronDown, Download, Ellipsis, Plus, Upload } from 'lucide-react';
import { useEffect, useState } from 'react';
import RedirectController from '@/actions/App/Http/Admin/Tools/RedirectController';
import { ConfirmAction } from '@/components/confirm-action';
import { BulkBar } from '@/components/list/bulk-bar';
import { DataTable } from '@/components/list/data-table';
import type { Column } from '@/components/list/data-table';
import { EmptyState } from '@/components/list/empty-state';
import { LongText } from '@/components/list/long-text';
import InputError from '@/components/input-error';
import { NumberedPager } from '@/components/list/numbered-pager';
import { RowLinks } from '@/components/list/row-links';
import { ListPage } from '@/components/patterns/list-page';
import {
    ImportRedirects,
    ImportReportDialog,
} from '@/components/tools/import-redirects';
import { RedirectForm } from '@/components/tools/redirect-form';
import type { RedirectEditing } from '@/components/tools/redirect-form';
import {
    RedirectsHead,
    redirectsDescription,
} from '@/components/tools/redirects-head';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { SearchField } from '@/components/list/search-field';
import { SelectField } from '@/components/ui/select-field';
import { StatusPill } from '@/components/ui/status-pill';
import { QuietNote } from '@/components/tools/quiet-note';
import { __, __n } from '@/lib/i18n';
import { shownTitle } from '@/lib/titles';
import { formatInZone } from '@/lib/zoned-time';
import { edit } from '@/routes/content';
import { show as addresses } from '@/routes/settings/addresses';
import { index as toolsIndex } from '@/routes/tools';
import { download, index } from '@/routes/tools/redirects';
import type { AttachmentPagesRow, RedirectRow, RedirectsPage } from '@/types';

/** The question before deleting: one redirect named by its address, or how many. */
function deleteTitle(rows: RedirectRow[]): string {
    return rows.length === 1
        ? __('Delete the redirect from :from?', { from: rows[0].from })
        : __('Delete :count redirects?', {
              count: rows.length.toLocaleString(),
          });
}

function deleteText(count: number): string {
    return count === 1
        ? __(
              'Readers who follow an old link to it are no longer sent on, and the address appears in the 404 log if nothing else answers it. This can’t be undone.',
          )
        : __(
              'Readers who follow an old link to any of them are no longer sent on, and each address appears in the 404 log if nothing else answers it. This can’t be undone.',
          );
}

function deleteLabel(count: number): string {
    return count === 1
        ? __('Delete redirect')
        : __('Delete :count redirects', { count: count.toLocaleString() });
}

/** Where a redirect sends readers, in words (I-694). */
function RedirectTarget({ row }: { row: RedirectRow }) {
    const beneath = (address: string | null) =>
        address !== null && (
            <LongText className="text-ink-2 text-caption font-mono">
                {address}
            </LongText>
        );

    switch (row.to.kind) {
        case null:
            return (
                <span className="text-ink-2">
                    {__('Nowhere: it answers :status', { status: row.status })}
                </span>
            );
        case 'content':
            return row.to.title === null || row.to.contentId === null ? (
                <span className="text-ink-2">{__('A deleted item')}</span>
            ) : (
                <>
                    <Link
                        href={edit(row.to.contentId)}
                        className="hover:underline"
                    >
                        <LongText plain>{shownTitle(row.to.title)}</LongText>
                    </Link>
                    {beneath(row.to.address)}
                </>
            );
        case 'media':
            return row.to.title === null ? (
                <span className="text-ink-2">{__('A deleted file')}</span>
            ) : (
                <>
                    <LongText>
                        {__('The file :name', { name: row.to.title })}
                    </LongText>
                    {beneath(row.to.address)}
                </>
            );
        case 'outside':
            return (
                <>
                    <LongText className="font-mono">
                        {row.to.address ?? ''}
                    </LongText>
                    <span className="text-ink-2 text-caption block">
                        {__('Another site')}
                    </span>
                </>
            );
        default:
            return (
                <LongText className="font-mono">
                    {row.to.address ?? ''}
                </LongText>
            );
    }
}

/** A redirect's state as a pill: on, off, or waiting, with what it waits for under it. */
function RedirectState({ row }: { row: RedirectRow }) {
    if (row.state === 'on') {
        return <StatusPill tone="ok">{__('On')}</StatusPill>;
    }

    if (row.state === 'off') {
        return <StatusPill tone="neutral">{__('Off')}</StatusPill>;
    }

    const waiting = row.state.startsWith('waiting');
    const sentence = row.stateLabel.replace(/^[^:]*:\s*/, '');

    return (
        <div className="grid justify-items-start gap-1">
            <StatusPill tone={waiting ? 'info' : 'warn'}>
                {waiting ? __('Waiting') : row.stateLabel.split(':')[0]}
            </StatusPill>
            {waiting && sentence !== '' && (
                <span className="text-ink-2 text-caption">
                    {sentence.charAt(0).toUpperCase() + sentence.slice(1)}
                </span>
            )}
        </div>
    );
}

/** One line for an imported site's old attachment pages: how many, where they lead, and their switch (issue 1860). */
function AttachmentPages({ row }: { row: AttachmentPagesRow }) {
    return (
        <section
            data-test="attachment-pages"
            aria-label={__('Old attachment pages of :host', { host: row.host })}
            className="border-line bg-surface flex flex-wrap items-center gap-x-4 gap-y-2 rounded-md border px-4 py-3"
        >
            <div className="grid min-w-0 flex-1 basis-72 gap-0.5">
                <p className="font-semibold">
                    {__('Old attachment pages of :host', { host: row.host })}
                </p>
                <p className="text-ink-2 text-small">
                    {__n(
                        ':count address WordPress made for a picture or file.|:count addresses WordPress made for pictures and files.',
                        row.count,
                        { count: row.count.toLocaleString() },
                    )}{' '}
                    {!row.on
                        ? __('Each answers “not found”.')
                        : row.to === 'file'
                          ? __('Each leads to its file.')
                          : __(
                                'Each leads to the post its file was uploaded for, or to the file.',
                            )}{' '}
                    {__('A redirect of your own for one comes first.')}
                </p>
            </div>
            <StatusPill tone={row.on ? 'ok' : 'neutral'}>
                {row.on ? __('On') : __('Off')}
            </StatusPill>
            <Form
                {...RedirectController.attachmentPages.form(row.source)}
                options={{ preserveScroll: true }}
            >
                {({ processing }) => (
                    <>
                        <input
                            type="hidden"
                            name="on"
                            value={row.on ? '0' : '1'}
                        />
                        <Button
                            type="submit"
                            size="sm"
                            variant="outline"
                            disabled={processing}
                        >
                            {row.on ? __('Switch off') : __('Switch on')}
                        </Button>
                    </>
                )}
            </Form>
        </section>
    );
}

/**
 * Tools › Redirects (I-871, I-872): every redirect, a page at a time, newest
 * first, found by address or note, with where it sends readers and what it
 * does now.
 */
export default function Redirects(page: RedirectsPage) {
    const {
        rows,
        attachmentPages,
        paging,
        search,
        filters,
        statuses,
        counts,
        siteTimezone,
        canManageAddresses,
        prefill,
        imported,
    } = page;
    const [importing, setImporting] = useState(false);
    const [report, setReport] = useState(imported);
    const [editing, setEditing] = useState<RedirectEditing | null>(
        prefill === null ? null : { redirect: null, from: prefill.from },
    );
    setLayoutProps({
        breadcrumbs: [
            { title: __('Tools'), href: toolsIndex() },
            { title: __('Redirects'), href: index() },
        ],
    });

    const adding = () => setEditing({ redirect: null, from: '' });
    const [selected, setSelected] = useState<string[]>([]);

    // A new search or page starts with nothing selected.
    const pageKey = [
        search,
        filters.on ?? '',
        filters.status ?? '',
        filters.origin ?? '',
        paging.number ?? '',
        paging.older ?? '',
        paging.newer ?? '',
    ].join('|');
    const [seenKey, setSeenKey] = useState(pageKey);

    if (seenKey !== pageKey) {
        setSeenKey(pageKey);
        setSelected([]);
    }

    const chosen = rows.filter((row) => selected.includes(row.id));
    const chosenIds = chosen.map((row) => row.id);
    const cleared = { preserveScroll: true, onSuccess: () => setSelected([]) };
    const hiddenIds = chosenIds.map((id) => (
        <input key={id} type="hidden" name="ids[]" value={id} />
    ));
    const filtersOn =
        filters.on !== null ||
        filters.status !== null ||
        filters.origin !== null;
    const address = (next: {
        search?: string;
        state?: string | null;
        status?: string | null;
        origin?: string | null;
        /** The pager's own values: a page number, or a cursor past the cap. */
        paged?: Record<string, string>;
    }) => {
        const query: Record<string, string> = { ...next.paged };
        const wanted = {
            search: next.search ?? search,
            state: next.state === undefined ? filters.on : next.state,
            status:
                next.status === undefined
                    ? filters.status === null
                        ? null
                        : String(filters.status)
                    : next.status,
            origin: next.origin === undefined ? filters.origin : next.origin,
        };

        for (const [key, value] of Object.entries(wanted)) {
            if (value) {
                query[key] = value;
            }
        }

        return index({ query }).url;
    };

    // The search runs as it is typed, a moment after the last key, as Users' does.
    const [typed, setTyped] = useState(search);
    // The search the page last came with, and the one the field last asked for.
    const [came, setCame] = useState(search);
    const [asked, setAsked] = useState(search);

    if (came !== search) {
        setCame(search);
        setAsked(search);

        // Changed by something other than the field: what is typed stays as typed (issue 1716).
        if (search !== asked) {
            setTyped(search);
        }
    }

    useEffect(() => {
        const wanted = typed.trim();

        if (wanted === search) {
            return;
        }

        const timer = window.setTimeout(() => {
            setAsked(wanted);
            router.get(
                address({ search: wanted }),
                {},
                { preserveState: true, preserveScroll: true, replace: true },
            );
        }, 300);

        return () => window.clearTimeout(timer);
    });

    const columns: Column<RedirectRow>[] = [
        {
            id: 'select',
            owner: 'core',
            width: 48,
            className: 'pe-0',
            header: (
                <Checkbox
                    aria-label={
                        rows.length === 1
                            ? __('Select the 1 redirect shown')
                            : __('Select all :count redirects shown', {
                                  count: rows.length.toLocaleString(),
                              })
                    }
                    disabled={rows.length === 0}
                    checked={
                        rows.length > 0 &&
                        rows.every((row) => chosenIds.includes(row.id))
                    }
                    onCheckedChange={(checked) =>
                        setSelected(checked ? rows.map((row) => row.id) : [])
                    }
                />
            ),
            cell: (row) => (
                <Checkbox
                    aria-label={__('Select the redirect from :from', {
                        from: row.from,
                    })}
                    checked={chosenIds.includes(row.id)}
                    onCheckedChange={(checked) =>
                        setSelected(
                            checked
                                ? [...chosenIds, row.id]
                                : chosenIds.filter((id) => id !== row.id),
                        )
                    }
                />
            ),
        },
        {
            id: 'from',
            owner: 'core',
            header: __('From'),
            // The minimums together fit beside the sidebar at 1280px, so Hits and State stay in view (issue 1861).
            minWidth: 190,
            cell: (row) => (
                <>
                    <LongText className="font-mono font-semibold">
                        {row.from}
                    </LongText>
                    {row.pattern && (
                        <StatusPill tone="neutral">{__('Pattern')}</StatusPill>
                    )}
                    {row.note !== '' && (
                        <LongText className="text-ink-2 text-caption">
                            {row.note}
                        </LongText>
                    )}
                    <RowLinks
                        label={__('Actions for the redirect from :from', {
                            from: row.from,
                        })}
                        more={__('More actions for the redirect from :from', {
                            from: row.from,
                        })}
                        items={[
                            {
                                id: 'edit',
                                owner: 'core',
                                label: __('Edit'),
                                onSelect: () =>
                                    setEditing({
                                        redirect: row,
                                        from: row.from,
                                    }),
                            },
                            {
                                id: 'switch',
                                owner: 'core',
                                label: row.on
                                    ? __('Switch off')
                                    : __('Switch on'),
                                form: RedirectController.toggle.form(),
                                fields: {
                                    'ids[0]': row.id,
                                    on: row.on ? '0' : '1',
                                },
                            },
                        ]}
                    />
                </>
            ),
        },
        {
            id: 'to',
            owner: 'core',
            header: __('To'),
            minWidth: 170,
            cell: (row) => <RedirectTarget row={row} />,
        },
        {
            id: 'status',
            owner: 'core',
            header: __('Status'),
            holds: 'state',
            minWidth: 116,
            cell: (row) => (
                <>
                    <span className="font-mono">{row.status}</span>
                    <span className="text-ink-2 text-caption block whitespace-normal">
                        {row.statusLabel}
                    </span>
                </>
            ),
        },
        {
            id: 'origin',
            owner: 'core',
            header: __('Origin'),
            minWidth: 112,
            cell: (row) =>
                row.origin === 'import'
                    ? __('Imported')
                    : row.origin === 'plugin'
                      ? __('Added by :plugin', { plugin: row.addedBy ?? '' })
                      : __('Added here'),
        },
        {
            id: 'hits',
            owner: 'core',
            header: __('Hits'),
            holds: 'number',
            minWidth: 112,
            className: 'text-end',
            cell: (row) => (
                <div className="grid gap-0.5 sm:justify-items-end">
                    <span className="tabular-nums">
                        {row.hits.toLocaleString()}
                    </span>
                    <span className="text-ink-2 text-caption whitespace-normal">
                        {row.lastHitAt === null
                            ? __('Never')
                            : formatInZone(row.lastHitAt, siteTimezone)}
                    </span>
                </div>
            ),
        },
        {
            id: 'state',
            owner: 'core',
            header: __('State'),
            minWidth: 116,
            cell: (row) => <RedirectState row={row} />,
        },
        {
            id: 'more',
            owner: 'core',
            header: <span className="sr-only">{__('Actions')}</span>,
            width: 64,
            holds: 'actions',
            cell: (row) => (
                <>
                    <DropdownMenu>
                        <DropdownMenuTrigger asChild>
                            <Button
                                variant="ghost"
                                size="icon-sm"
                                aria-label={__(
                                    'More actions for the redirect from :from',
                                    { from: row.from },
                                )}
                                data-test="redirect-more"
                            >
                                <Ellipsis aria-hidden="true" />
                            </Button>
                        </DropdownMenuTrigger>
                        <DropdownMenuContent align="end">
                            <DropdownMenuItem
                                onSelect={() =>
                                    setEditing({
                                        redirect: row,
                                        from: row.from,
                                    })
                                }
                            >
                                {__('Edit')}
                            </DropdownMenuItem>
                            <DropdownMenuItem
                                onSelect={() =>
                                    document
                                        .getElementById(
                                            `redirect-switch-${row.id}`,
                                        )
                                        ?.click()
                                }
                            >
                                {row.on ? __('Switch off') : __('Switch on')}
                            </DropdownMenuItem>
                            <DropdownMenuItem
                                variant="destructive"
                                onSelect={() =>
                                    document
                                        .getElementById(
                                            `redirect-delete-${row.id}`,
                                        )
                                        ?.click()
                                }
                            >
                                {__('Delete')}
                            </DropdownMenuItem>
                        </DropdownMenuContent>
                    </DropdownMenu>
                    <Form
                        {...RedirectController.toggle.form()}
                        options={{ preserveScroll: true }}
                        hidden
                    >
                        <input type="hidden" name="ids[0]" value={row.id} />
                        <input
                            type="hidden"
                            name="on"
                            value={row.on ? '0' : '1'}
                        />
                        <Button
                            type="submit"
                            id={`redirect-switch-${row.id}`}
                            tabIndex={-1}
                            hidden
                        />
                    </Form>
                    <Form
                        {...RedirectController.destroy.form()}
                        options={{ preserveScroll: true }}
                        hidden
                    >
                        <input type="hidden" name="ids[0]" value={row.id} />
                        <ConfirmAction
                            title={deleteTitle([row])}
                            description={deleteText(1)}
                            confirmLabel={deleteLabel(1)}
                        >
                            <Button
                                type="submit"
                                id={`redirect-delete-${row.id}`}
                                tabIndex={-1}
                                hidden
                            />
                        </ConfirmAction>
                    </Form>
                </>
            ),
        },
    ];

    return (
        <>
            <Head title={__('Redirects')} />

            <ListPage
                title={__('Redirects')}
                description={redirectsDescription()}
                actions={
                    <>
                        <Button
                            variant="outline"
                            data-test="redirects-import"
                            onClick={() => setImporting(true)}
                        >
                            <Upload aria-hidden="true" />
                            {__('Import from CSV')}
                        </Button>
                        <DropdownMenu>
                            <DropdownMenuTrigger asChild>
                                <Button variant="outline">
                                    <Download aria-hidden="true" />
                                    {__('Export')}
                                    <ChevronDown aria-hidden="true" />
                                </Button>
                            </DropdownMenuTrigger>
                            <DropdownMenuContent
                                align="end"
                                aria-label={__('Export redirects')}
                            >
                                <DropdownMenuItem asChild>
                                    <a
                                        href={download({ format: 'csv' }).url}
                                        download
                                    >
                                        {__('Export as CSV')}
                                    </a>
                                </DropdownMenuItem>
                                <DropdownMenuItem asChild>
                                    <a
                                        href={download({ format: 'nginx' }).url}
                                        download
                                    >
                                        {__('Export for nginx')}
                                    </a>
                                </DropdownMenuItem>
                            </DropdownMenuContent>
                        </DropdownMenu>
                        <Button data-test="redirect-add" onClick={adding}>
                            <Plus aria-hidden="true" />
                            {__('Add a redirect')}
                        </Button>
                    </>
                }
            >
                <RedirectsHead tab="redirects" counts={counts} />

                <QuietNote testId="redirects-notice">
                    <p>
                        <strong className="text-ink font-semibold">
                            {__('Changed addresses need no redirect.')}
                        </strong>{' '}
                        {__(
                            'When a post or page gets a new address, in the editor or in',
                        )}{' '}
                        {canManageAddresses ? (
                            <Link href={addresses()} className="underline">
                                {__('Settings › Addresses')}
                            </Link>
                        ) : (
                            __('Settings › Addresses')
                        )}
                        {__(
                            ', its old address keeps sending readers to it by itself. Add a redirect for an address Teme never had, such as one from the old site.',
                        )}{' '}
                        {__(
                            'A redirect answers only where no page does, so it can never hide a live page.',
                        )}
                    </p>
                </QuietNote>

                <div
                    data-test="list-filters"
                    className="flex flex-wrap items-center gap-2"
                >
                    <SearchField
                        name="search"
                        value={typed}
                        onChange={(event) => setTyped(event.target.value)}
                        placeholder={__('Address or note')}
                        aria-label={__('Search redirects')}
                        className="w-72"
                    />
                    <SelectField
                        aria-label={__('State')}
                        emptyLabel={__('All states')}
                        className="w-40"
                        value={filters.on ?? ''}
                        options={[
                            { value: 'on', label: __('On') },
                            { value: 'off', label: __('Off') },
                        ]}
                        onValueChange={(next) =>
                            router.visit(address({ state: next || null }), {
                                preserveScroll: true,
                            })
                        }
                    />
                    <SelectField
                        aria-label={__('Status')}
                        emptyLabel={__('Any status')}
                        className="w-56"
                        value={
                            filters.status === null
                                ? ''
                                : String(filters.status)
                        }
                        options={statuses.map((status) => ({
                            value: String(status.value),
                            label: `${status.value} ${status.label}`,
                        }))}
                        onValueChange={(next) =>
                            router.visit(address({ status: next || null }), {
                                preserveScroll: true,
                            })
                        }
                    />
                    <SelectField
                        aria-label={__('Origin')}
                        emptyLabel={__('Any origin')}
                        className="w-44"
                        value={filters.origin ?? ''}
                        options={[
                            { value: 'manual', label: __('Added here') },
                            { value: 'import', label: __('Imported') },
                            { value: 'plugin', label: __('Added by a plugin') },
                        ]}
                        onValueChange={(next) =>
                            router.visit(address({ origin: next || null }), {
                                preserveScroll: true,
                            })
                        }
                    />
                    {filtersOn && (
                        <Button variant="ghost" asChild>
                            <Link
                                href={address({
                                    state: null,
                                    status: null,
                                    origin: null,
                                })}
                            >
                                {__('Clear filters')}
                            </Link>
                        </Button>
                    )}
                </div>

                {chosen.length > 0 && (
                    <BulkBar
                        count={chosen.length}
                        onClear={() => setSelected([])}
                    >
                        <Form
                            {...RedirectController.toggle.form()}
                            options={cleared}
                        >
                            {({ processing }) => (
                                <>
                                    {hiddenIds}
                                    <input type="hidden" name="on" value="1" />
                                    <Button
                                        type="submit"
                                        size="sm"
                                        variant="outline"
                                        disabled={processing}
                                    >
                                        {__('Switch on')}
                                    </Button>
                                </>
                            )}
                        </Form>
                        <Form
                            {...RedirectController.toggle.form()}
                            options={cleared}
                        >
                            {({ processing }) => (
                                <>
                                    {hiddenIds}
                                    <input type="hidden" name="on" value="0" />
                                    <Button
                                        type="submit"
                                        size="sm"
                                        variant="outline"
                                        disabled={processing}
                                    >
                                        {__('Switch off')}
                                    </Button>
                                </>
                            )}
                        </Form>
                        <Form
                            {...RedirectController.destroy.form()}
                            options={cleared}
                        >
                            {({ processing, errors }) => (
                                <>
                                    {hiddenIds}
                                    <ConfirmAction
                                        title={deleteTitle(chosen)}
                                        description={deleteText(chosen.length)}
                                        confirmLabel={deleteLabel(
                                            chosen.length,
                                        )}
                                    >
                                        <Button
                                            type="submit"
                                            size="sm"
                                            variant="destructive"
                                            disabled={processing}
                                        >
                                            {__('Delete')}
                                        </Button>
                                    </ConfirmAction>
                                    <InputError
                                        id="redirects-bulk-error"
                                        message={errors.redirects}
                                    />
                                </>
                            )}
                        </Form>
                    </BulkBar>
                )}

                {attachmentPages.map((row) => (
                    <AttachmentPages key={row.source} row={row} />
                ))}

                {rows.length > 0 && (
                    <p className="text-small text-ink-3">
                        {__(
                            'Newest first. Hits are counted every minute, so the newest take a moment to appear.',
                        )}
                    </p>
                )}

                <DataTable
                    columns={columns}
                    rows={rows}
                    rowKey={(row) => row.id}
                    caption={__('Redirects')}
                    footer={
                        <NumberedPager
                            pages={paging}
                            href={(paged) => address({ paged })}
                        />
                    }
                    empty={
                        search || filtersOn ? (
                            <EmptyState
                                kind="nothing-matches"
                                title={
                                    search
                                        ? __('No redirects match “:search”', {
                                              search,
                                          })
                                        : __('No redirects match')
                                }
                                clearHref={index().url}
                            />
                        ) : (
                            <EmptyState
                                kind="nothing-yet"
                                title={__('No redirects yet')}
                                description={__(
                                    'A redirect sends readers on from an address this site no longer has.',
                                )}
                                action={
                                    <Button onClick={adding}>
                                        <Plus aria-hidden="true" />
                                        {__('Add a redirect')}
                                    </Button>
                                }
                            />
                        )
                    }
                />

                <RedirectForm
                    editing={editing}
                    onClose={() => setEditing(null)}
                />
                <ImportRedirects open={importing} onOpenChange={setImporting} />
                <ImportReportDialog
                    report={report}
                    onClose={() => setReport(null)}
                />
            </ListPage>
        </>
    );
}
