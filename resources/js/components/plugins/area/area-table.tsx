import { Link, router } from '@inertiajs/react';
import { ChevronLeft, ChevronRight } from 'lucide-react';
import { useEffect, useState } from 'react';
import PluginAreaController from '@/actions/App/Http/Admin/PluginAreaController';
import { ConfirmAction } from '@/components/confirm-action';
import { BulkBar } from '@/components/list/bulk-bar';
import { ConfirmItems } from '@/components/list/confirm-items';
import { DataTable } from '@/components/list/data-table';
import type { Column } from '@/components/list/data-table';
import { pluginHolds } from '@/components/list/holds';
import { EmptyState } from '@/components/list/empty-state';
import { numbersFor } from '@/components/list/numbered-pager';
import { PluginCell } from '@/components/list/plugin-cell';
import type { RowAction } from '@/components/list/row-actions';
import { RowLine } from '@/components/list/row-line';
import { RowMenu } from '@/components/list/row-menu';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { SelectField } from '@/components/ui/select-field';
import { StatusPill } from '@/components/ui/status-pill';
import { Switch } from '@/components/ui/switch';
import { __ } from '@/lib/i18n';
import type {
    AreaCustomRowAction,
    AreaPluginRef,
    AreaRowsData,
    AreaTableAsk,
    AreaTableBlock,
} from '@/types/plugin-area';

/** Fills {name} (and any leftover {action}) in a plugin or core template. */
function fillWords(template: string, name: string): string {
    return template.replaceAll('{name}', name);
}

type Row = AreaRowsData['rows'][number];

/** The words of the built-in actions. */
function actionLabel(action: string): string {
    switch (action) {
        case 'edit':
            return __('Edit');
        case 'duplicate':
            return __('Duplicate');
        case 'enable':
            return __('Enable');
        case 'disable':
            return __('Disable');
        default:
            return __('Delete');
    }
}

/** Line actions stay under the title; the rest wait in the row's menu. */
function onLine(action: string): boolean {
    return action === 'edit' || action === 'duplicate';
}

/**
 * A table of a plugin's records (docs/plans/plugin-sockets-2.md, A9): its
 * search, filters, sortable columns and pages as core's lists draw them, a
 * tick box a row when the table has bulk actions, Edit and Duplicate under
 * the name, the rest in the row's menu. Add is never drawn here: the area's
 * page header holds the one primary Add. A delete asks first. Every cell is
 * plain text.
 */
export function AreaTable({
    plugin,
    page,
    block,
    data,
    ask,
    onAsk,
}: {
    plugin: AreaPluginRef;
    page: string;
    block: AreaTableBlock;
    data: AreaRowsData;
    ask: AreaTableAsk;
    onAsk: (next: AreaTableAsk) => void;
}) {
    const [selected, setSelected] = useState<Set<string>>(new Set());
    /** What each row ticked so far is called: it may be on a page no longer shown (issue 1702). */
    const [titles, setTitles] = useState<Record<string, string>>({});
    const [deleting, setDeleting] = useState<string[] | null>(null);
    const [confirming, setConfirming] = useState<{
        action: AreaCustomRowAction;
        row: Row;
        choice?: string;
    } | null>(null);
    const [busy, setBusy] = useState(false);
    const [search, setSearch] = useState(ask.search ?? '');
    /** Quiet "Check queued" pills after a custom action, by row id then action id. */
    const [queued, setQueued] = useState<Record<string, string[]>>({});
    const record = block.record;
    const customActions = block.customActions ?? [];
    const customById = Object.fromEntries(
        customActions.map((action) => [action.id, action]),
    ) as Record<string, AreaCustomRowAction>;
    const firstBadge = block.columns.find(
        (column) => column.kind === 'badge',
    )?.id;
    const hasStatus = firstBadge !== undefined;
    const titleColumn = block.columns[0]?.id ?? '';
    const titleOf = (row: Row): string => {
        const cell = row.cells[titleColumn];

        return cell === undefined ? row.id : String(cell.value);
    };
    const waitingFor = (row: Row): AreaCustomRowAction[] =>
        [...new Set([...(row.queued ?? []), ...(queued[row.id] ?? [])])]
            .map((id) => customById[id])
            .filter(
                (action): action is AreaCustomRowAction => action !== undefined,
            );

    // Once deferred rows reload, the server’s queued list is truth: drop
    // optimistic pills the server no longer lists (job finished).
    useEffect(() => {
        setQueued((current) => {
            let changed = false;
            const next: Record<string, string[]> = {};

            for (const [rowId, actions] of Object.entries(current)) {
                const row = data.rows.find((one) => one.id === rowId);

                if (row === undefined) {
                    next[rowId] = actions;

                    continue;
                }

                const server = new Set(row.queued ?? []);
                const kept = actions.filter((id) => server.has(id));

                if (kept.length !== actions.length) {
                    changed = true;
                }

                if (kept.length > 0) {
                    next[rowId] = kept;
                } else if (actions.length > 0) {
                    changed = true;
                }
            }

            return changed ? next : current;
        });
    }, [data.rows]);
    const editHref = (row: Row) =>
        PluginAreaController.edit.url({
            code: plugin.code,
            record: record.id,
            id: row.id,
        });

    const act = (action: string, ids: string[], confirmed = false) =>
        router.post(
            PluginAreaController.act.url({
                code: plugin.code,
                record: record.id,
            }),
            { action, ids, confirmed },
            {
                preserveScroll: true,
                onStart: () => setBusy(true),
                onFinish: () => setBusy(false),
                onSuccess: () => {
                    setSelected(new Set());
                    setDeleting(null);
                },
            },
        );

    const runCustom = (
        action: AreaCustomRowAction,
        row: Row,
        choice?: string,
    ) =>
        router.post(
            PluginAreaController.action.url({
                code: plugin.code,
                action: action.id,
            }),
            { record: row.id, kind: block.record.id, choice },
            {
                preserveScroll: true,
                onStart: () => setBusy(true),
                onFinish: () => setBusy(false),
                onSuccess: () => {
                    setConfirming(null);
                    // Optimistic until the deferred rows reload with server queued state.
                    setQueued((current) => ({
                        ...current,
                        [row.id]: [
                            ...(current[row.id] ?? []).filter(
                                (id) => id !== action.id,
                            ),
                            action.id,
                        ],
                    }));
                    router.reload({ only: [`block_${block.id}`] });
                },
            },
        );

    const asAction = (row: Row, action: string): RowAction => {
        if (action === 'edit') {
            return {
                id: action,
                owner: 'core',
                // A report opens to read (issue 1187).
                label: block.readOnly ? __('Open') : actionLabel(action),
                href: editHref(row),
            };
        }

        const custom = customById[action];

        if (custom !== undefined) {
            return {
                id: action,
                owner: plugin.name,
                label: custom.label,
                icon: custom.icon,
                onSelect: () =>
                    custom.confirm !== null
                        ? setConfirming({ action: custom, row })
                        : runCustom(custom, row),
            };
        }

        return {
            id: action,
            owner: 'core',
            label: actionLabel(action),
            destructive: action === 'delete',
            onSelect: () =>
                action === 'delete'
                    ? setDeleting([row.id])
                    : act(action, [row.id]),
        };
    };

    const hasSwitch = block.columns.some((column) => column.kind === 'switch');

    const lineOf = (row: Row): RowAction[] =>
        block.rowActions
            .filter(
                (action) => onLine(action) && !row.unavailable.includes(action),
            )
            .map((action) => asAction(row, action));

    const menuOf = (row: Row): RowAction[] =>
        block.rowActions
            .filter(
                (action) =>
                    !onLine(action) &&
                    !row.unavailable.includes(action) &&
                    // The switch in the row already does these two.
                    !(
                        hasSwitch &&
                        (action === 'enable' || action === 'disable')
                    ),
            )
            .flatMap((action) => {
                const choices = row.choices?.[action];
                const custom = customById[action];

                // An action with choices has a line for each, such as "Translate: Yoruba" (issue 1788).
                return choices === undefined || custom === undefined
                    ? [asAction(row, action)]
                    : choices.map((choice): RowAction => ({
                          id: `${action}:${choice.value}`,
                          owner: plugin.name,
                          label: __(':action: :choice', {
                              action: custom.label.replace(/…$/, ''),
                              choice: choice.label,
                          }),
                          icon: custom.icon,
                          onSelect: () =>
                              custom.confirm !== null
                                  ? setConfirming({
                                        action: custom,
                                        row,
                                        choice: choice.value,
                                    })
                                  : runCustom(custom, row, choice.value),
                      }));
            });

    /** Keeps what these rows are called, for the question asked once another page is shown. */
    const remember = (rows: Row[]) =>
        setTitles((current) => ({
            ...current,
            ...Object.fromEntries(rows.map((row) => [row.id, titleOf(row)])),
        }));

    const titleFor = (id: string): string => {
        const row = data.rows.find((one) => one.id === id);

        return row === undefined ? (titles[id] ?? id) : titleOf(row);
    };

    const toggle = (row: Row, on: boolean) => {
        remember([row]);
        setSelected((current) => {
            const next = new Set(current);

            if (on) {
                next.add(row.id);
            } else {
                next.delete(row.id);
            }

            return next;
        });
    };

    const columns: Column<Row>[] = [
        ...(block.bulkActions.length > 0
            ? [
                  {
                      id: 'select',
                      owner: 'core',
                      header: (
                          <Checkbox
                              aria-label={__('Select every :plural shown', {
                                  plural: record.plural.toLowerCase(),
                              })}
                              checked={
                                  data.rows.length > 0 &&
                                  data.rows.every((row) => selected.has(row.id))
                              }
                              onCheckedChange={(checked) => {
                                  remember(data.rows);
                                  setSelected(
                                      checked === true
                                          ? new Set(
                                                data.rows.map((row) => row.id),
                                            )
                                          : new Set(),
                                  );
                              }}
                          />
                      ),
                      label: __('Select'),
                      width: 48,
                      cell: (row: Row) => (
                          <Checkbox
                              aria-label={__('Select :title', {
                                  title: titleOf(row),
                              })}
                              checked={selected.has(row.id)}
                              onCheckedChange={(checked) =>
                                  toggle(row, checked === true)
                              }
                          />
                      ),
                  } satisfies Column<Row>,
              ]
            : []),
        ...block.columns.map((column, index): Column<Row> => ({
            id: column.id,
            owner: plugin.name,
            header: column.label,
            label: column.label,
            // The first names the row, with its actions under it, whatever its kind.
            holds: index === 0 ? 'text' : pluginHolds(column.kind),
            minWidth: index === 0 ? 220 : undefined,
            sort: column.sortable
                ? {
                      key: column.id,
                      direction:
                          ask.sort === column.id
                              ? (ask.direction ?? 'desc')
                              : null,
                  }
                : undefined,
            cell: (row: Row) => {
                const cell = (
                    <PluginCell
                        value={row.cells[column.id]}
                        emptyLabel={column.empty}
                        inLink={
                            index === 0 && block.rowActions.includes('edit')
                        }
                    />
                );
                const line = lineOf(row);
                const waiting = waitingFor(row);
                const pills =
                    waiting.length > 0 ? (
                        <span className="flex flex-wrap items-center gap-2">
                            {waiting.map((action) => (
                                <StatusPill key={action.id} tone="info">
                                    {action.queued}
                                </StatusPill>
                            ))}
                        </span>
                    ) : null;

                // Once per row, after the first badge column when the table has one.
                if (column.id === firstBadge && pills !== null) {
                    return (
                        <div className="flex flex-wrap items-center gap-2">
                            {cell}
                            {pills}
                        </div>
                    );
                }

                const held = row.cells[column.id];

                // Flipping it runs the row's own enable or disable.
                if (held?.kind === 'switch') {
                    const on = held.value === 1;

                    return (
                        <Switch
                            checked={on}
                            disabled={
                                busy ||
                                row.unavailable.includes(
                                    on ? 'disable' : 'enable',
                                )
                            }
                            aria-label={`${column.label}: ${titleOf(row)}`}
                            data-test="row-switch"
                            onCheckedChange={(next) =>
                                act(next ? 'enable' : 'disable', [row.id])
                            }
                        />
                    );
                }

                if (index !== 0) {
                    return cell;
                }

                // No status column: once after the title instead.
                return (
                    <div className="grid gap-1">
                        <div className="flex flex-wrap items-center gap-2">
                            {block.rowActions.includes('edit') ? (
                                <Link
                                    href={editHref(row)}
                                    className="text-ink text-body font-semibold underline-offset-2 hover:underline"
                                >
                                    {cell}
                                </Link>
                            ) : (
                                <span className="text-ink text-body font-semibold">
                                    {cell}
                                </span>
                            )}
                            {!hasStatus && pills}
                        </div>
                        {line.length > 0 && (
                            <RowLine title={titleOf(row)} items={line} />
                        )}
                    </div>
                );
            },
        })),
        {
            id: 'actions',
            owner: 'core',
            header: <span className="sr-only">{__('Actions')}</span>,
            label: __('Actions'),
            width: 64,
            holds: 'actions',
            cell: (row: Row) =>
                menuOf(row).length > 0 ? (
                    <RowMenu
                        items={menuOf(row)}
                        title={titleOf(row)}
                        pluginsFirst
                    />
                ) : null,
        },
    ];

    const pageNumber = Math.max(1, Number(ask.page ?? '1') || 1);
    const pages =
        data.total === null
            ? null
            : Math.max(1, Math.ceil(data.total / block.perPage));
    const hasNext =
        pages === null ? data.rows.length >= block.perPage : pageNumber < pages;
    const filtered =
        (ask.search ?? '') !== '' || Object.keys(ask.filters ?? {}).length > 0;
    const from =
        data.rows.length === 0 ? 0 : (pageNumber - 1) * block.perPage + 1;
    const to = from === 0 ? 0 : from + data.rows.length - 1;
    const pastTheLast = pages !== null && pageNumber > pages;

    // The last page's last row was deleted, so the page before it is shown (issue 1701).
    useEffect(() => {
        if (pastTheLast) {
            onAsk({ ...ask, page: pages === 1 ? undefined : String(pages) });
        }
        // Once for each reading: what it asks is the reading's own.
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [pastTheLast]);

    return (
        <section
            aria-label={record.plural}
            data-test="area-table"
            data-block={block.id}
            data-page={page}
            className="grid gap-3"
        >
            <div className="flex flex-wrap items-center gap-2">
                {block.search && (
                    <form
                        noValidate
                        role="search"
                        className="min-w-48 flex-1"
                        onSubmit={(event) => {
                            event.preventDefault();
                            onAsk({ ...ask, search, page: undefined });
                        }}
                    >
                        <Input
                            type="search"
                            value={search}
                            onChange={(event) => setSearch(event.target.value)}
                            aria-label={__('Search :plural', {
                                plural: record.plural.toLowerCase(),
                            })}
                            placeholder={__('Search :plural', {
                                plural: record.plural.toLowerCase(),
                            })}
                            data-test="area-table-search"
                        />
                    </form>
                )}
                {block.filters.map((filter) => (
                    <SelectField
                        key={filter.id}
                        aria-label={filter.label}
                        className="w-44"
                        emptyLabel={__(':label: all', {
                            label: filter.label,
                        })}
                        options={filter.options}
                        value={ask.filters?.[filter.id] ?? ''}
                        onValueChange={(value) => {
                            const filters = { ...ask.filters };

                            if (value === '') {
                                delete filters[filter.id];
                            } else {
                                filters[filter.id] = value;
                            }

                            onAsk({ ...ask, filters, page: undefined });
                        }}
                    />
                ))}
            </div>

            {selected.size > 0 && block.bulkActions.length > 0 && (
                <BulkBar
                    count={selected.size}
                    onClear={() => setSelected(new Set())}
                >
                    {block.bulkActions.map((action) => (
                        <Button
                            key={action}
                            type="button"
                            size="sm"
                            variant={action === 'delete' ? 'danger' : 'neutral'}
                            className={
                                action === 'delete' ? undefined : 'bg-surface'
                            }
                            disabled={busy}
                            data-test={`area-bulk-${action}`}
                            onClick={() =>
                                action === 'delete'
                                    ? setDeleting([...selected])
                                    : act(action, [...selected])
                            }
                        >
                            {actionLabel(action)}
                        </Button>
                    ))}
                </BulkBar>
            )}

            <DataTable
                columns={columns}
                rows={data.rows}
                rowKey={(row) => row.id}
                caption={record.plural}
                selectedKeys={selected}
                cards={{
                    titleColumn: block.columns[0]?.id ?? 'name',
                    select: block.bulkActions.length > 0 ? 'select' : undefined,
                    menu: 'actions',
                    body: block.columns.find((column) => column.kind === 'link')
                        ?.id,
                    facts: block.columns
                        .slice(1)
                        .filter((column) => column.kind !== 'link')
                        .map((column) => column.id),
                    selectLabel: __('Select every :plural shown', {
                        plural: record.plural.toLowerCase(),
                    }),
                    sort: (() => {
                        const options = block.columns
                            .filter((column) => column.sortable)
                            .map((column) => ({
                                key: column.id,
                                label: column.label,
                            }));

                        if (options.length === 0) {
                            return undefined;
                        }

                        return {
                            options,
                            current: ask.sort ?? options[0].key,
                            direction: ask.direction ?? 'desc',
                        };
                    })(),
                }}
                onSort={(key, direction) =>
                    onAsk({
                        ...ask,
                        sort: key,
                        direction: direction ?? 'desc',
                        page: undefined,
                    })
                }
                empty={
                    filtered ? (
                        <EmptyState
                            kind="nothing-matches"
                            title={__('No :plural match.', {
                                plural: record.plural.toLowerCase(),
                            })}
                            action={
                                <Button
                                    type="button"
                                    variant="neutral"
                                    onClick={() => {
                                        setSearch('');
                                        onAsk({});
                                    }}
                                >
                                    {__('Clear the search and filters')}
                                </Button>
                            }
                        />
                    ) : (
                        <EmptyState
                            kind="nothing-yet"
                            title={
                                pageNumber > 1
                                    ? __('No :plural on this page.', {
                                          plural: record.plural.toLowerCase(),
                                      })
                                    : __('No :plural yet.', {
                                          plural: record.plural.toLowerCase(),
                                      })
                            }
                        />
                    )
                }
                footer={
                    pageNumber > 1 ||
                    (data.rows.length > 0 &&
                        (hasNext || data.total !== null)) ? (
                        <div className="flex flex-wrap items-center justify-between gap-x-4 gap-y-2 px-5 py-4">
                            <p className="text-small text-ink-3 tabular-nums">
                                {data.total === null || from === 0
                                    ? __('Page :page', { page: pageNumber })
                                    : __(':from to :to of :total', {
                                          from,
                                          to,
                                          total: data.total,
                                      })}
                            </p>
                            {(pageNumber > 1 || hasNext) && (
                                <nav
                                    aria-label={__('Pages')}
                                    className="flex items-center gap-1"
                                >
                                    <Button
                                        type="button"
                                        variant="ghost"
                                        size="sm"
                                        disabled={pageNumber <= 1}
                                        aria-label={__('Previous page')}
                                        onClick={() =>
                                            onAsk({
                                                ...ask,
                                                page: String(pageNumber - 1),
                                            })
                                        }
                                    >
                                        <ChevronLeft aria-hidden="true" />
                                    </Button>
                                    {pages !== null &&
                                        numbersFor(pageNumber, pages).map(
                                            (number, at) =>
                                                number === null ? (
                                                    <span
                                                        key={`gap-${at}`}
                                                        className="text-ink-3 px-1 tabular-nums"
                                                        aria-hidden="true"
                                                    >
                                                        …
                                                    </span>
                                                ) : (
                                                    <Button
                                                        key={number}
                                                        type="button"
                                                        variant="ghost"
                                                        size="sm"
                                                        className="aria-[current=page]:bg-surface-3 aria-[current=page]:text-ink min-w-8 tabular-nums"
                                                        aria-current={
                                                            number ===
                                                            pageNumber
                                                                ? 'page'
                                                                : undefined
                                                        }
                                                        onClick={() =>
                                                            onAsk({
                                                                ...ask,
                                                                page: String(
                                                                    number,
                                                                ),
                                                            })
                                                        }
                                                    >
                                                        {number}
                                                    </Button>
                                                ),
                                        )}
                                    <Button
                                        type="button"
                                        variant="ghost"
                                        size="sm"
                                        disabled={!hasNext}
                                        aria-label={__('Next page')}
                                        onClick={() =>
                                            onAsk({
                                                ...ask,
                                                page: String(pageNumber + 1),
                                            })
                                        }
                                    >
                                        <ChevronRight aria-hidden="true" />
                                    </Button>
                                </nav>
                            )}
                        </div>
                    ) : undefined
                }
            />

            <ConfirmItems
                open={deleting !== null}
                onOpenChange={(open) => !open && setDeleting(null)}
                title={
                    (deleting?.length ?? 0) === 1
                        ? __('Delete :title?', {
                              title: titleFor(deleting?.[0] ?? ''),
                          })
                        : __('Delete :count :plural?', {
                              count: deleting?.length ?? 0,
                              plural: record.plural.toLowerCase(),
                          })
                }
                description={__('This can’t be undone.')}
                items={(deleting ?? []).map(titleFor)}
                listLabel={__(':plural to delete', { plural: record.plural })}
                confirmLabel={__('Delete')}
                processing={busy}
                onConfirm={() =>
                    deleting !== null && act('delete', deleting, true)
                }
            />

            {confirming !== null && confirming.action.confirm !== null && (
                <ConfirmAction
                    open
                    onOpenChange={(open) => !open && setConfirming(null)}
                    title={fillWords(
                        confirming.action.confirm.title,
                        titleOf(confirming.row),
                    )}
                    description={confirming.action.confirm.text}
                    confirmLabel={confirming.action.confirm.button}
                    cancelLabel={confirming.action.confirm.cancel}
                    onConfirm={() =>
                        !busy &&
                        runCustom(
                            confirming.action,
                            confirming.row,
                            confirming.choice,
                        )
                    }
                />
            )}
        </section>
    );
}

/** The primary Add for a table block, for the area page header. */
export function areaTableAdd(plugin: AreaPluginRef, block: AreaTableBlock) {
    return {
        href: PluginAreaController.create.url({
            code: plugin.code,
            record: block.record.id,
        }),
        label: __('Add :item', {
            item: block.record.label.toLowerCase(),
        }),
    };
}
